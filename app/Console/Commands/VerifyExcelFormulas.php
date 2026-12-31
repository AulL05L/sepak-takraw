<?php

namespace App\Console\Commands;

use App\Enums\CalcType;
use App\Models\TestItem;
use App\Support\Cabor\Cabor;
use App\Support\Tests\Bmi;
use App\Support\Tests\CalculatorFactory;
use App\Support\Tests\Calculators\Masukan;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Menghitung ulang nilai turunan dari CSV hasil ekspor Excel klien dengan
 * kalkulator sistem, lalu mencetak berapa yang sama dengan angka di Excel.
 * Ini bukti untuk klaim "sistem mereproduksi angka klien" dan alat untuk
 * menemukan salah rumus: di pihak kita atau di pihak Excel (lihat
 * docs/temuan-excel-klien.md untuk empat kesalahan Excel yang sudah diketahui).
 *
 * HANYA MENCETAK. Tidak ada tulisan ke tabel mana pun.
 *
 * Format CSV (format panjang, satu pengukuran per baris, baris pertama header,
 * pemisah koma atau titik koma; koma desimal dibaca bila pemisahnya titik koma):
 *
 *   kode_atlet   kode karangan atlet (A01, A02, ...), BUKAN nama. Hanya ditampilkan
 *                bila berpola huruf plus 1-3 angka; selain itu dicetak "?".
 *   sesi         nomor sesi tes (angka). Selain angka dicetak "?".
 *   item         nama item persis seperti master test_items (huruf besar/kecil
 *                bebas), termasuk Y-Shaped Test yang nonaktif, atau "BMI".
 *   berat_kg     berat badan sesi itu (kg). Dipakai RAST dan BMI.
 *   m1..m6       masukan mentah, artinya bergantung pada item:
 *                  tunggal/bilateral : m1 = nilai
 *                  RAST              : m1..m6 = enam waktu sprint (detik)
 *                  Bleep test        : m1 = level, m2 = shuttle
 *                  1RM (Epley)       : m1 = beban (kg), m2 = repetisi
 *                  BMI               : m1 = tinggi (cm)
 *   nilai_excel  nilai turunan yang dicatat Excel (RAST: rerata daya).
 *
 * Kolom wajib: kode_atlet, sesi, item, m1, nilai_excel. Kolom lain yang ada di
 * berkas (misalnya nama) TIDAK PERNAH dibaca. Item bilateral memakai satu baris
 * per sisi; nomor baris membedakan keduanya.
 *
 * 1 Leg Balance: Excel menyimpan MENIT, sistem menyimpan DETIK. Perintah ini
 * mengalikan 60 pada m1 dan nilai_excel untuk item itu; berkas diisi apa adanya
 * dari Excel, jangan dikali 60 sebelumnya.
 *
 * Toleransi: selisih mutlak (default 0,01, --toleransi). Excel mengekspor angka
 * sesuai format tampilan sel, umumnya dua desimal, jadi selisih sampai setengah
 * satuan desimal terakhir adalah pembulatan, bukan salah rumus. Longgarkan
 * (mis. 0.05) bila kolom diekspor satu desimal. Epley memakai 0,0333 seperti
 * workbook klien, bukan r/30; itu sudah diputuskan dan tidak dikoreksi di sini.
 *
 * BMI: tinggi badan disimpan sistem sebagai sentimeter BULAT. Baris yang
 * tingginya berdesimal (170,5) dilaporkan "tidak dihitung" dengan alasan
 * tinggi_berdesimal, bukan "beda": membulatkannya dulu akan membuat perintah ini
 * melaporkan salah rumus yang sebenarnya pembulatannya sendiri.
 *
 * Empat hasil per baris: cocok, beda, tidak dihitung (kalkulator menolak,
 * value null dengan alasan; bukan lulus dan bukan gagal), dan dilewati (nilai
 * Excel kosong atau bukan angka, jadi tak ada yang dibandingkan). Baris yang
 * ditolak (kolom kurang, item tidak dikenal) membuat kode keluar 1.
 *
 * Tidak mencakup beban latihan (LoadCalculator) dan skor readiness
 * (ReadinessScorer): keduanya butuh baris basis data, bukan masukan polos.
 * Juga tidak: kategori BMI, extra RAST (max, min, fatigue index), dan bukti konstanta
 * Epley. Baris Single/Bilateral dilaporkan sebagai "identitas" (hanya pembacaan kolom).
 * Gagal (kode 1) bila tak ada perbandingan atau dilewati lebih dari separuh baris sah.
 * Berkas harus CSV UTF-8.
 *
 * Tidak ada nama yang dicetak: baris dirujuk dengan nomor baris dan kode.
 * Isi sel yang tidak dikenal tidak pernah ikut dicetak di pesan galat.
 */
class VerifyExcelFormulas extends Command
{
    private const KOLOM_WAJIB = ['kode_atlet', 'sesi', 'item', 'm1', 'nilai_excel'];

    private const ITEM_BMI = 'BMI';

    /** Item balance dikenali dari kelompok biomotor master (bukan nama) plus sifat bilateral. */
    private const BIOMOTOR_BALANCE = 'Balance';

    /** Bila dilewati lebih dari pecahan ini dari baris sah, verifikasi dianggap gagal. */
    private const BATAS_DILEWATI = 0.5;

    private const MENIT_KE_DETIK = 60;

    private const EPSILON = 1e-9;

    protected $signature = 'tes:verifikasi-excel
        {path : Berkas CSV hasil ekspor Excel (ekspor dulu dari .xlsx; tanpa pustaka spreadsheet)}
        {--toleransi=0.01 : Selisih mutlak yang masih dianggap cocok (Excel membulatkan)}';

    protected $description = 'Hitung ulang nilai turunan dari CSV Excel klien dengan kalkulator sistem dan laporkan yang cocok (hanya mencetak)';

    protected $help = <<<'TEXT'
Membaca CSV format panjang (satu pengukuran per baris) hasil ekspor sheet Excel,
menghitung ulang tiap nilai dengan kalkulator sistem, dan mencetak berapa yang cocok.
HANYA MENCETAK; tidak menulis ke basis data. Ekspor .xlsx ke CSV dulu.

Kolom (baris pertama header; koma atau titik koma):
  kode_atlet   kode karangan (A01), bukan nama
  sesi         nomor sesi tes
  item         nama persis seperti master item tes (termasuk Y-Shaped Test), atau BMI
  berat_kg     berat badan sesi itu; dipakai RAST dan BMI
  m1..m6       masukan mentah: tunggal/bilateral m1=nilai; RAST m1..m6=enam waktu;
               Bleep m1=level m2=shuttle; 1RM m1=beban m2=repetisi; BMI m1=tinggi cm
  nilai_excel  nilai turunan yang dicatat Excel (RAST: rerata daya)
Kolom lain (mis. nama) diabaikan dan tidak pernah dicetak.

1 Leg Balance: isi apa adanya dari Excel (menit); perintah mengalikan 60 sendiri.
Toleransi default 0,01 (mutlak); atur dengan --toleransi.
Tidak mencakup: beban latihan, skor readiness (butuh data basis data), kategori BMI, extra RAST
(max, min, fatigue index). Bukan bukti konstanta Epley (selisih 0,0333 vs r/30 di bawah toleransi).
Baris Single/Bilateral dilaporkan terpisah sebagai identitas (hanya pembacaan kolom, bukan rumus).
Berkas harus CSV UTF-8 (cp1252 merusak karakter × pada nama RAST). Gagal (kode 1) bila tak ada
perbandingan atau lebih dari separuh baris dilewati.
TEXT;

    /** @var array<string, array{dibandingkan: int, cocok: int, beda: int, tidak_dihitung: int, dilewati: int}> */
    private array $statistik = [];

    /** @var list<string> */
    private array $barisBeda = [];

    /** @var list<string> */
    private array $barisTidakDihitung = [];

    /** @var list<string> */
    private array $barisDitolak = [];

    /** @var array<string, list<float>> rasio Excel/kita per item, untuk membaca pola selisih */
    private array $rasio = [];

    private string $pemisah = ',';

    /** @var array<string, true> item yang kalkulatornya identitas (Single/Bilateral) */
    private array $itemIdentitas = [];

    private bool $adaBalance = false;

    private int $barisSah = 0;

    public function handle(): int
    {
        // Objek perintah bisa dipakai ulang dalam satu proses; mulai dari nol.
        $this->itemIdentitas = [];
        $this->adaBalance = false;
        $this->barisSah = 0;
        $this->statistik = [];
        $this->barisBeda = [];
        $this->barisTidakDihitung = [];
        $this->barisDitolak = [];
        $this->rasio = [];

        $toleransi = Masukan::angka($this->option('toleransi'));
        if ($toleransi === null || $toleransi < 0) {
            $this->error('Opsi --toleransi harus berupa angka nol atau lebih, misalnya 0.01.');

            return self::FAILURE;
        }

        $jalur = (string) $this->argument('path');
        if (! is_file($jalur) || ! is_readable($jalur)) {
            $this->error('Berkas tidak ditemukan atau tidak bisa dibaca. Periksa path-nya.');

            return self::FAILURE;
        }

        $buka = @fopen($jalur, 'rb');
        if ($buka === false) {
            $this->error('Berkas tidak bisa dibuka.');

            return self::FAILURE;
        }

        try {
            return $this->proses($buka, $toleransi);
        } finally {
            fclose($buka);
        }
    }

    /** @param  resource  $buka */
    private function proses($buka, float $toleransi): int
    {
        $barisHeader = fgets($buka);
        if ($barisHeader === false || trim($barisHeader, "\xEF\xBB\xBF \t\r\n") === '') {
            $this->error('Berkas kosong: tidak ada header.');

            return self::FAILURE;
        }

        $barisHeader = preg_replace('/^\xEF\xBB\xBF/', '', $barisHeader);
        $this->pemisah = substr_count($barisHeader, ';') > substr_count($barisHeader, ',') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv($barisHeader, $this->pemisah, '"', ''));
        $peta = array_flip($header);

        $hilang = array_values(array_filter(self::KOLOM_WAJIB, fn ($k) => ! isset($peta[$k])));
        if ($hilang !== []) {
            $this->error('Kolom wajib tidak ada: '.implode(', ', $hilang).'. Kolom yang diperlukan: '.implode(', ', self::KOLOM_WAJIB).' (plus berat_kg dan m2..m6 sesuai item).');

            return self::FAILURE;
        }

        $master = TestItem::query()->untukCabor(Cabor::BAWAAN)->get()->keyBy(fn (TestItem $i) => mb_strtolower($i->name));
        $nomor = 1;
        $adaData = false;

        while (($rekaman = fgetcsv($buka, 0, $this->pemisah, '"', '')) !== false) {
            $nomor++;
            if ($rekaman === [null]) {
                continue;
            }
            $adaData = true;
            $this->olahBaris($nomor, $rekaman, $peta, $master, $toleransi);
        }

        if (! $adaData) {
            $this->error('Berkas hanya berisi header, tidak ada baris data.');

            return self::FAILURE;
        }

        $gagalCakupan = $this->laporkan($toleransi);

        return $this->barisDitolak === [] && ! $gagalCakupan ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  list<string|null>  $rekaman
     * @param  array<string, int>  $peta
     * @param  Collection<string, TestItem>  $master
     */
    private function olahBaris(int $nomor, array $rekaman, array $peta, $master, float $toleransi): void
    {
        if (count($rekaman) < count($peta)) {
            $this->barisDitolak[] = "baris {$nomor}: jumlah kolom kurang dari header";

            return;
        }

        $sel = fn (string $kolom): string => isset($peta[$kolom]) ? trim((string) ($rekaman[$peta[$kolom]] ?? '')) : '';
        $namaItem = $sel('item');
        $kunci = mb_strtolower($namaItem);

        if ($this->pemisah === ',') {
            foreach (['berat_kg', 'm1', 'm2', 'm3', 'm4', 'm5', 'm6', 'nilai_excel'] as $kolom) {
                if (preg_match('/^-?\d+,\d+$/', $sel($kolom)) === 1) {
                    $this->barisDitolak[] = "baris {$nomor}: kolom {$kolom} berdesimal koma pada berkas berpemisah koma. Kemungkinan format angka regional Excel; ekspor ulang dengan titik desimal atau pemisah titik koma (isinya tidak dicetak)";

                    return;
                }
            }
        }

        if (! mb_check_encoding($namaItem, 'UTF-8')) {
            $this->barisDitolak[] = "baris {$nomor}: nama item bukan UTF-8 (biasanya ekspor cp1252, mis. karakter × pada RAST). Ekspor ulang sebagai CSV UTF-8 (isinya tidak dicetak)";

            return;
        }

        $adalahBmi = $kunci === mb_strtolower(self::ITEM_BMI);
        $item = $master->get($kunci);
        if (! $adalahBmi && $item === null) {
            $this->barisDitolak[] = "baris {$nomor}: nama item tidak ada di daftar master (isinya tidak dicetak; pastikan CSV UTF-8 bila nama memuat karakter khusus). Item yang dikenal: ".$master->pluck('name')->push(self::ITEM_BMI)->implode(', ');

            return;
        }

        $this->barisSah++;

        $label = $adalahBmi ? self::ITEM_BMI : $item->name;
        $m = [];
        for ($i = 1; $i <= 6; $i++) {
            $m[$i] = $this->angkaMentah($sel("m{$i}"));
        }
        $berat = Masukan::angka($this->angkaMentah($sel('berat_kg')));
        $excel = Masukan::angka($this->angkaMentah($sel('nilai_excel')));

        if (! $adalahBmi && in_array($item->calc_type, [CalcType::Single, CalcType::Bilateral], true)) {
            $this->itemIdentitas[$label] = true;
        }

        $menit = ! $adalahBmi && $item->biomotor === self::BIOMOTOR_BALANCE && $item->isBilateral();
        if ($menit) {
            $this->adaBalance = true;
            $m[1] = Masukan::angka($m[1]) === null ? $m[1] : Masukan::angka($m[1]) * self::MENIT_KE_DETIK;
            $excel = $excel === null ? null : $excel * self::MENIT_KE_DETIK;
        }

        $hasil = $adalahBmi ? $this->hitungBmi($berat, $m[1]) : $this->hitungKalkulator($item, $m, $berat);
        $this->statistik[$label] ??= ['dibandingkan' => 0, 'cocok' => 0, 'beda' => 0, 'tidak_dihitung' => 0, 'dilewati' => 0];
        $siapa = $this->identitas($nomor, $label, $sel('kode_atlet'), $sel('sesi'));

        if ($hasil['value'] === null) {
            $this->statistik[$label]['tidak_dihitung']++;
            $excelTeks = $excel === null ? 'kosong' : $this->angka($excel);
            $this->barisTidakDihitung[] = "{$siapa} | alasan {$hasil['alasan']} | Excel {$excelTeks}";

            return;
        }

        if ($excel === null) {
            $this->statistik[$label]['dilewati']++;

            return;
        }

        $this->statistik[$label]['dibandingkan']++;
        $selisih = $excel - $hasil['value'];

        if (abs($selisih) <= $toleransi + self::EPSILON) {
            $this->statistik[$label]['cocok']++;

            return;
        }

        $this->statistik[$label]['beda']++;
        if (abs($hasil['value']) > self::EPSILON) {
            $this->rasio[$label][] = $excel / $hasil['value'];
        }
        $this->barisBeda[] = "{$siapa} | kita {$this->angka($hasil['value'])} | Excel {$this->angka($excel)} | selisih {$this->angka($selisih)}";
    }

    /**
     * @param  array<int, string>  $m
     * @return array{value: float|null, alasan: string|null}
     */
    private function hitungKalkulator(TestItem $item, array $m, ?float $berat): array
    {
        $masukan = match ($item->calc_type->value) {
            'rast' => ['times' => [$m[1], $m[2], $m[3], $m[4], $m[5], $m[6]]],
            'bleep' => ['level' => $m[1], 'shuttle' => $m[2]],
            'epley' => ['load' => $m[1], 'reps' => $m[2]],
            default => ['value' => $m[1]],
        };

        $hasil = CalculatorFactory::for($item->calc_type)->compute($masukan, $berat);

        return ['value' => $hasil['value'], 'alasan' => $hasil['extra']['alasan'] ?? null];
    }

    /** @return array{value: float|null, alasan: string|null} */
    private function hitungBmi(?float $berat, string $tinggi): array
    {
        $tinggiCm = Masukan::angka($tinggi);
        if ($berat === null || $tinggiCm === null) {
            return ['value' => null, 'alasan' => 'masukan_tidak_lengkap'];
        }
        if ($berat <= 0 || $tinggiCm < 1) {
            return ['value' => null, 'alasan' => 'masukan_tidak_sah'];
        }

        // Tinggi berdesimal (mis. 170,5 cm) TIDAK dibulatkan lalu dibandingkan.
        // Sistem menyimpan tinggi badan sebagai sentimeter bulat, jadi tidak ada
        // angka sistem yang sebanding dengan BMI dari 170,5 cm; membulatkan ke
        // 171 lalu melaporkan selisihnya sebagai "beda" akan menuduh rumus klien
        // salah padahal yang berbeda adalah presisi masukan. Baris seperti ini
        // masuk kategori "tidak dihitung" beralasan, bukan "beda": perintah ini
        // dipakai sebagai bukti tesis, dan alarm palsu menghabiskan nilainya.
        if (abs($tinggiCm - round($tinggiCm)) > self::EPSILON) {
            return ['value' => null, 'alasan' => 'tinggi_berdesimal_sistem_menyimpan_cm_bulat'];
        }

        return ['value' => Bmi::value($berat, (int) round($tinggiCm)), 'alasan' => null];
    }

    /** Teks sel jadi teks angka: koma desimal diganti titik bila pemisah kolom titik koma. */
    private function angkaMentah(string $teks): string
    {
        return $this->pemisah === ';' ? str_replace(',', '.', $teks) : $teks;
    }

    /**
     * Rujukan baris tanpa nama: nomor baris, item (dari master), kode dan sesi
     * hanya bila berpola aman. Isi sel lain tidak pernah dicetak.
     */
    private function identitas(int $nomor, string $item, string $kode, string $sesi): string
    {
        $kodeAman = preg_match('/^[A-Za-z]\d{1,3}$/', $kode) === 1 ? strtoupper($kode) : '?';
        $sesiAman = preg_match('/^\d{1,3}$/', $sesi) === 1 ? $sesi : '?';

        return "baris {$nomor} | {$item} | {$kodeAman} | sesi {$sesiAman}";
    }

    private function angka(float $nilai): string
    {
        $teks = rtrim(rtrim(number_format($nilai, 4, '.', ''), '0'), '.');

        return $teks === '' || $teks === '-0' ? '0' : $teks;
    }

    /** @return bool true bila verifikasi dianggap gagal (tak ada perbandingan, atau dilewati mendominasi) */
    private function laporkan(float $toleransi): bool
    {
        $this->info('Hasil verifikasi (toleransi mutlak '.$this->angka($toleransi).')');

        $kosong = ['dibandingkan' => 0, 'cocok' => 0, 'beda' => 0, 'tidak_dihitung' => 0, 'dilewati' => 0];
        $total = $kosong;
        $rumus = $kosong;
        $identitas = $kosong;

        foreach ($this->statistik as $nama => $s) {
            $adalahIdentitas = isset($this->itemIdentitas[$nama]);
            $this->line("{$nama}: dibandingkan {$s['dibandingkan']}, cocok {$s['cocok']}, beda {$s['beda']}, tidak dihitung {$s['tidak_dihitung']}, dilewati {$s['dilewati']}".($adalahIdentitas ? ' (identitas)' : ''));
            foreach ($kosong as $k => $_) {
                $total[$k] += $s[$k];
                if ($adalahIdentitas) {
                    $identitas[$k] += $s[$k];
                } else {
                    $rumus[$k] += $s[$k];
                }
            }
        }

        $this->line("Total: dibandingkan {$total['dibandingkan']}, cocok {$total['cocok']}, beda {$total['beda']}, tidak dihitung {$total['tidak_dihitung']}, dilewati {$total['dilewati']}");
        $this->line("  Rumus nyata (RAST, Bleep, Epley, BMI): dibandingkan {$rumus['dibandingkan']}, cocok {$rumus['cocok']}, beda {$rumus['beda']}");
        $this->line("  Identitas (Single/Bilateral): dibandingkan {$identitas['dibandingkan']}, cocok {$identitas['cocok']}, beda {$identitas['beda']}");
        $this->line('  Baris identitas hanya memastikan pembacaan kolom, bukan rumus: kalkulatornya mengembalikan masukan apa adanya.');
        $this->line('  Hanya baris "rumus nyata" yang menjadi bukti kesesuaian rumus; jangan kutip Total gabungan tanpa pecahan ini.');

        if ($this->barisBeda !== []) {
            $this->newLine();
            $this->warn('Beda (kita vs Excel):');
            foreach ($this->barisBeda as $baris) {
                $this->line('  '.$baris);
            }
            foreach ($this->rasio as $nama => $daftar) {
                $this->line("  Rasio Excel/kita untuk {$nama}: ".$this->angka(min($daftar)).' sampai '.$this->angka(max($daftar)));
            }
            $this->line('  Cara membaca: rasio yang hampir sama di semua baris satu item menunjuk ke rumus, konstanta, atau satuan');
            $this->line('  (periksa pihak kita); beda yang tersebar di beberapa baris saja menunjuk ke sel Excel yang salah');
            $this->line('  (cocokkan dengan docs/temuan-excel-klien.md); selisih kecil dan merata biasanya pembulatan (longgarkan --toleransi).');
        }

        if ($this->barisTidakDihitung !== []) {
            $this->newLine();
            $this->warn('Tidak dihitung (kalkulator menolak masukan; bukan cocok dan bukan beda):');
            foreach ($this->barisTidakDihitung as $baris) {
                $this->line('  '.$baris);
            }
        }

        if ($this->barisDitolak !== []) {
            $this->newLine();
            $this->error('Baris ditolak:');
            foreach ($this->barisDitolak as $baris) {
                $this->line('  '.$baris);
            }
        }

        $gagal = false;
        if ($total['dibandingkan'] === 0) {
            $this->newLine();
            $this->error('GAGAL: tidak ada satu pun nilai yang dibandingkan. Verifikasi yang tidak membandingkan apa pun bukan keberhasilan; periksa format angka dan kolom nilai_excel.');
            $gagal = true;
        } elseif ($this->barisSah > 0 && $total['dilewati'] / $this->barisSah > self::BATAS_DILEWATI) {
            $this->newLine();
            $this->error("GAGAL: lebih dari separuh baris sah dilewati ({$total['dilewati']} dari {$this->barisSah}) karena nilai Excel kosong atau bukan angka; hasil tidak bisa dipercaya.");
            $gagal = true;
        }

        /*
         * Item yang punya baris tetapi nol perbandingan tidak terverifikasi sama
         * sekali, sementara ringkasan di atas tetap terbaca "lulus". Itu jenis
         * kegagalan termahal di alat ini: laporan yang meyakinkan tentang item
         * yang justru tidak pernah diperiksa. Satu kolom tinggi berdesimal saja
         * sudah cukup membuat BMI jatuh ke keadaan ini.
         */
        foreach ($this->statistik as $label => $s) {
            $barisItem = $s['dibandingkan'] + $s['tidak_dihitung'] + $s['dilewati'];
            if ($s['dibandingkan'] === 0 && $barisItem > 0) {
                $this->newLine();
                $this->error("GAGAL: item \"{$label}\" punya {$barisItem} baris tetapi nol perbandingan, jadi item itu tidak terverifikasi sama sekali (tidak dihitung {$s['tidak_dihitung']}, dilewati {$s['dilewati']}). Perbaiki penyebabnya atau jangan laporkan item ini sebagai terverifikasi.");
                $gagal = true;
            }
        }

        $this->newLine();
        if ($this->adaBalance) {
            $this->line('Catatan: item balance dibaca sebagai menit dan dikali '.self::MENIT_KE_DETIK.' ke detik. Karena masukan dan nilai Excel sama-sama dikali '.self::MENIT_KE_DETIK.', perintah ini tidak memverifikasi satuan sistem; faktor yang salah pun tidak muncul sebagai beda.');
        }
        $this->line('Tidak diverifikasi: beban latihan (LoadCalculator) dan skor readiness (ReadinessScorer) butuh data basis data, bukan masukan polos;');
        $this->line('kategori BMI dan extra RAST (max, min, fatigue index) juga tidak dibandingkan, hanya nilai BMI dan rerata daya RAST.');
        $this->line('Perintah ini bukan bukti soal konstanta Epley: selisih 0,0333 dan r/30 hanya sekitar 0,0027 pada 80 kg x 1 repetisi, di bawah toleransi, jadi keduanya selalu dilaporkan cocok.');

        return $gagal;
    }
}
