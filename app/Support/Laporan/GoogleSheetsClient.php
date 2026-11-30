<?php

namespace App\Support\Laporan;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien kecil Google Sheets API v4 dengan service account.
 *
 * Sengaja tanpa google/apiclient: yang dipakai hanya tiga panggilan (token,
 * daftar tab, tulis nilai), dan paket itu menarik ratusan berkas. Otentikasi
 * memakai alur JWT service account: kunci privat menandatangani klaim, Google
 * menukarnya dengan access token satu jam.
 *
 * Konfigurasi (config/services.php, dari .env):
 *   GOOGLE_SHEETS_CREDENTIALS     path berkas JSON kunci service account
 *   GOOGLE_SHEETS_SPREADSHEET_ID  ID spreadsheet tujuan (dari URL-nya)
 *
 * Spreadsheet tujuan harus DIBAGIKAN ke email service account sebagai Editor.
 * Berkas kunci tidak pernah masuk repo.
 */
class GoogleSheetsClient
{
    private const LINGKUP = 'https://www.googleapis.com/auth/spreadsheets';

    private const API = 'https://sheets.googleapis.com/v4/spreadsheets/';

    public function __construct(
        private readonly ?string $pathKredensial = null,
        private readonly ?string $spreadsheetId = null,
    ) {}

    public static function dariKonfigurasi(): self
    {
        return new self(
            config('services.google_sheets.credentials'),
            config('services.google_sheets.spreadsheet_id'),
        );
    }

    /** Apakah kredensial dan spreadsheet sudah disetel. Tidak memanggil Google. */
    public function siap(): bool
    {
        return filled($this->pathKredensial) && filled($this->spreadsheetId) && is_readable((string) $this->pathKredensial);
    }

    public function urlSpreadsheet(): ?string
    {
        return filled($this->spreadsheetId) ? 'https://docs.google.com/spreadsheets/d/'.$this->spreadsheetId : null;
    }

    /**
     * Tulis seluruh isi satu tab. Tab dibuat bila belum ada; bila sudah ada,
     * isinya dikosongkan dulu, jadi mengirim ulang selalu menimpa, tidak
     * pernah menumpuk baris ganda.
     *
     * @param  list<list<string|int|float|null>>  $baris
     * @return int ID tab (sheetId) untuk tautan langsung
     */
    public function tulisTab(string $judul, array $baris): int
    {
        if (! $this->siap()) {
            throw new RuntimeException('Google Sheets belum disetel: isi GOOGLE_SHEETS_CREDENTIALS dan GOOGLE_SHEETS_SPREADSHEET_ID.');
        }

        $token = $this->token();
        $id = rawurlencode((string) $this->spreadsheetId);

        $meta = $this->periksa(Http::withToken($token)->timeout(15)
            ->get(self::API.$id, ['fields' => 'sheets.properties(sheetId,title)']));

        $sheetId = collect($meta['sheets'] ?? [])
            ->first(fn ($s) => ($s['properties']['title'] ?? null) === $judul)['properties']['sheetId'] ?? null;

        if ($sheetId === null) {
            $balas = $this->periksa(Http::withToken($token)->timeout(15)->post(self::API.$id.':batchUpdate', [
                'requests' => [['addSheet' => ['properties' => ['title' => $judul]]]],
            ]));
            $sheetId = $balas['replies'][0]['addSheet']['properties']['sheetId'];
        } else {
            $this->periksa(Http::withToken($token)->timeout(15)
                ->post(self::API.$id.'/values/'.rawurlencode($this->rentang($judul)).':clear', []));
        }

        $this->periksa(Http::withToken($token)->timeout(15)
            ->withQueryParameters(['valueInputOption' => 'RAW'])
            ->put(self::API.$id.'/values/'.rawurlencode($this->rentang($judul).'!A1'), [
                'range' => $this->rentang($judul).'!A1',
                'majorDimension' => 'ROWS',
                'values' => $baris,
            ]));

        return (int) $sheetId;
    }

    /** Nama tab dalam notasi A1: dikutip tunggal, kutip di dalamnya digandakan. */
    private function rentang(string $judul): string
    {
        return "'".str_replace("'", "''", $judul)."'";
    }

    /**
     * Access token, disimpan di cache sampai lima menit sebelum kedaluwarsa.
     */
    private function token(): string
    {
        $kunci = json_decode((string) file_get_contents((string) $this->pathKredensial), true);

        if (! is_array($kunci) || empty($kunci['client_email']) || empty($kunci['private_key'])) {
            throw new RuntimeException('Berkas kredensial Google bukan kunci service account yang sah.');
        }

        return Cache::remember('google-sheets-token:'.md5($kunci['client_email']), 3300, function () use ($kunci): string {
            $sekarang = time();
            $kepala = $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $klaim = $this->b64(json_encode([
                'iss' => $kunci['client_email'],
                'scope' => self::LINGKUP,
                'aud' => $kunci['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $sekarang,
                'exp' => $sekarang + 3600,
            ]));

            $tanda = '';
            if (! openssl_sign($kepala.'.'.$klaim, $tanda, $kunci['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Gagal menandatangani token Google: kunci privat tidak bisa dibaca.');
            }

            $balas = $this->periksa(Http::asForm()->timeout(15)->post($kunci['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $kepala.'.'.$klaim.'.'.$this->b64($tanda),
            ]));

            return $balas['access_token'] ?? throw new RuntimeException('Google tidak mengembalikan access token.');
        });
    }

    private function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Galat Google dijadikan satu kalimat yang bisa dibaca pelatih, tanpa
     * memuat token atau isi permintaan.
     *
     * @return array<string, mixed>
     */
    private function periksa(\Illuminate\Http\Client\Response $r): array
    {
        if ($r->successful()) {
            return $r->json() ?? [];
        }

        $pesan = $r->json('error.message') ?? $r->json('error_description') ?? $r->json('error') ?? 'tanpa keterangan';
        $saran = match ($r->status()) {
            403 => ' Pastikan spreadsheet sudah dibagikan ke email service account sebagai Editor.',
            404 => ' Periksa GOOGLE_SHEETS_SPREADSHEET_ID.',
            default => '',
        };

        throw new RuntimeException('Google Sheets menolak ('.$r->status().'): '.(is_string($pesan) ? $pesan : json_encode($pesan)).'.'.$saran);
    }
}
