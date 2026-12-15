<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\ReadinessStatus;
use App\Http\Controllers\Controller;
use App\Models\ReadinessEntry;
use App\Models\Setting;
use App\Support\Biomotor\Sparkline;
use App\Support\Cabor\Cabor;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan manajemen: hitungan status, rerata per posisi, dan tren readiness
 * tingkat skuad. Tidak ada data per individu (CB-4).
 *
 * Aturan yang membentuk layar ini:
 *
 * - Ambang kelompok kecil. Rerata atas satu orang adalah nilai orang itu, atas
 *   dua orang nyaris sama. Setiap angka per kelompok (posisi, hari, seluruh
 *   skuad) hanya tampil bila dihitung dari sedikitnya AMBANG_KELOMPOK atlet.
 *   Di bawah itu nilainya null dan layar menulis penjelasannya. Kelompok kecil
 *   tidak digabung ke kelompok lain: itu diam-diam mengubah angka.
 * - D-1: hanya status_tanpa_keluhan yang dibaca. Kolom complaint, complaint_note,
 *   dan status lengkap tidak pernah di-select, jadi tak ada turunan keluhan
 *   (hitungan, laju, catatan) yang mungkin sampai ke respons.
 * - Anti-pengurangan. Tren hanya memuat hari yang sudah selesai (berakhir
 *   kemarin). Rerata skuad hari ini tidak pernah diterbitkan: bila terbit
 *   bersama rerata per posisi hari ini, satu posisi yang tertutup dapat
 *   dipulihkan dengan rerata_skuad x n - jumlah(rerata_posisi x n_posisi).
 *   Gerbang hitungan status memakai jumlah yang mengisi, bukan yang terdaftar.
 *   Dan bila satu posisi saja tertutup, SELURUH rerata posisi hari itu ditahan,
 *   supaya jumlah(rerata posisi) tidak diketahui dan rerata skuad yang terbit
 *   besok di tren tidak bisa dipecah. Lihat posisi().
 * - Tidak ada kode, nama, id, atau tautan atlet: query hanya mengambil posisi,
 *   tanggal, skor, dan status. Data atlet tidak pernah dimuat sebagai model.
 * - Hanya atlet aktif. Tiap entri punya skor, dan hari atau posisi tanpa cukup
 *   entri bernilai null, bukan nol.
 *
 * Dua query data (atlet aktif per posisi, entri 14 hari), berapa pun jumlah atlet.
 */
class ManagementController extends Controller
{
    /** Jumlah atlet terkecil agar suatu rerata atau hitungan boleh tampil. */
    public const AMBANG_KELOMPOK = 3;

    private const JENDELA_HARI = 14;

    private const BELUM_ISI = 'belum_isi';

    public function __invoke(): View
    {
        // Otorisasi sebelum satu baris pun dimuat.
        $this->authorize('viewSummary', ReadinessEntry::class);

        $hariIni = RecordReadinessEntry::hariIni();
        // Tren berakhir kemarin: rerata hari ini yang masih diisi tidak diterbitkan (lihat docblock).
        $awal = $hariIni->copy()->subDays(self::JENDELA_HARI);

        // Hanya posisi: tidak ada kolom yang mengenali satu atlet. Atlet tanpa posisi (null) menjadi kunci ''.
        $perPosisiAktif = [];
        $baris = Cabor::terapkan(DB::table('athletes'))
            ->where('is_active', true)
            ->selectRaw('position, count(*) as jumlah')
            ->groupBy('position')
            ->get();
        foreach ($baris as $b) {
            $perPosisiAktif[$b->position ?? ''] = (int) $b->jumlah;
        }
        $aktif = array_sum($perPosisiAktif);

        $entri = DB::table('readiness_entries as e')
            ->join('athletes as a', 'a.id', '=', 'e.athlete_id')
            ->where('a.is_active', true)
            ->when(Cabor::aktif() !== null, fn ($q) => $q->where('a.sport', Cabor::aktif()))
            ->whereDate('e.entry_date', '>=', $awal->toDateString())
            ->whereDate('e.entry_date', '<=', $hariIni->toDateString())
            ->get(['e.entry_date', 'e.score', 'e.status_tanpa_keluhan', 'a.position'])
            ->map(fn ($e) => [
                'tanggal' => substr((string) $e->entry_date, 0, 10),
                'skor' => (float) $e->score,
                'status' => $e->status_tanpa_keluhan,
                'posisi' => $e->position ?? '',
            ])
            ->all();

        $entriHariIni = array_values(array_filter($entri, fn (array $e) => $e['tanggal'] === $hariIni->toDateString()));
        $cukup = $aktif >= self::AMBANG_KELOMPOK;
        // Hitungan status dijaga oleh jumlah yang MENGISI: satu pengisi dari 24 terdaftar tetap distribusi satu orang.
        $cukupMengisi = count($entriHariIni) >= self::AMBANG_KELOMPOK;
        $posisi = $this->posisi($perPosisiAktif, $entriHariIni);

        return view('dasbor.manajemen', [
            'tanggal' => $hariIni,
            'ambang' => self::AMBANG_KELOMPOK,
            'aktif' => $aktif,
            'total' => $cukupMengisi ? $this->hitungan($aktif, $entriHariIni) : null,
            'posisi' => $posisi['baris'],
            'posisiDitahan' => $posisi['ditahan'],
            'tren' => $cukup ? $this->tren($entri, $awal) : null,
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

    /**
     * Empat status ditambah "belum isi", masing-masing keadaan sendiri:
     * belum_ada_baseline bukan hijau, dan yang belum mengisi bukan salah satunya.
     *
     * @param  list<array<string, mixed>>  $entriHariIni
     * @return array<string, int>
     */
    private function hitungan(int $aktif, array $entriHariIni): array
    {
        $total = [
            ReadinessStatus::Merah->value => 0,
            ReadinessStatus::Kuning->value => 0,
            ReadinessStatus::Hijau->value => 0,
            ReadinessStatus::BelumAdaBaseline->value => 0,
            self::BELUM_ISI => $aktif - count($entriHariIni),
        ];

        foreach ($entriHariIni as $e) {
            $total[$e['status']]++;
        }
        $total['semua'] = $aktif;

        return $total;
    }

    /**
     * Rerata skor hari ini per posisi, dari atlet yang mengisi. Ambang dihitung
     * dari jumlah yang MENYUMBANG nilai, bukan yang terdaftar: tiga atlet
     * terdaftar yang hanya dua mengisi menghasilkan rerata dua orang.
     *
     * PENUTUPAN SALING MELENGKAPI. Bila SATU posisi saja jatuh di bawah ambang,
     * SELURUH rerata posisi hari itu ditahan. Alasannya pengurangan lintas hari:
     * layar ini menerbitkan rerata per posisi hari ini, dan besok tren
     * menerbitkan rerata skuad hari ini beserta n-nya. Pengamat yang mencatat
     * halaman hari ini lalu kembali besok menghitung
     * jumlah(skuad) - jumlah(posisi yang tampil) = total kelompok yang tertutup;
     * dengan satu pengisi, itu persis skor satu anak. Menghapus n dari tren
     * tidak cukup (n hari itu adalah jumlah pengisi per posisi yang tercetak
     * hari ini), dan menyembunyikan hitungan kelompok kecil juga tidak (ia
     * adalah n skuad dikurangi pengisi posisi lain). Yang harus hilang adalah
     * jumlah(posisi), jadi rerata-nya yang ditahan. Hitungan tetap tampil:
     * tanpa satu pun rerata, hitungan saja tidak mengungkap skor.
     *
     * Posisi tanpa satu pun pengisi bukan kelompok kecil: ia tidak menyumbang
     * apa pun ke jumlah, jadi kehadirannya tidak membuat selisih bisa dipecah.
     *
     * @param  array<string, int>  $perPosisiAktif
     * @param  list<array<string, mixed>>  $entriHariIni
     * @return array{baris: list<array<string, mixed>>, ditahan: bool}
     */
    private function posisi(array $perPosisiAktif, array $entriHariIni): array
    {
        $kunci = Cabor::posisiAktif();
        if (isset($perPosisiAktif[''])) {
            $kunci[] = '';
        }

        $hasil = [];
        $ditahan = false;
        foreach ($kunci as $k) {
            $skor = array_column(array_filter($entriHariIni, fn (array $e) => $e['posisi'] === $k), 'skor');
            $mengisi = count($skor);
            $ditahan = $ditahan || ($mengisi > 0 && $mengisi < self::AMBANG_KELOMPOK);

            $hasil[] = [
                'posisi' => $k,
                'label' => $k === '' ? 'Tanpa posisi' : ucfirst($k),
                'aktif' => $perPosisiAktif[$k] ?? 0,
                'mengisi' => $mengisi,
                'rerata' => $mengisi >= self::AMBANG_KELOMPOK ? array_sum($skor) / $mengisi : null,
            ];
        }

        if ($ditahan) {
            foreach ($hasil as $i => $_) {
                $hasil[$i]['rerata'] = null;
            }
        }

        return ['baris' => $hasil, 'ditahan' => $ditahan];
    }

    /**
     * Rerata skor skuad per hari selama 14 hari WIB. Hari dengan kurang dari
     * ambang entri, termasuk hari tanpa entri, adalah celah (rerata null): garis
     * tidak menyambung lewatnya. Sumbu y memakai rentang hari yang tampil.
     *
     * @param  list<array<string, mixed>>  $entri
     * @return array{hari: list<array<string, mixed>>, ruas: list<string>}
     */
    private function tren(array $entri, CarbonInterface $awal): array
    {
        $perHari = [];
        foreach ($entri as $e) {
            $perHari[$e['tanggal']][] = $e['skor'];
        }

        $hari = [];
        // $awal adalah hari pertama; hari terakhir adalah kemarin, hari ini sengaja tidak ikut.
        for ($i = 0; $i < self::JENDELA_HARI; $i++) {
            $tanggal = $awal->copy()->addDays($i);
            $skor = $perHari[$tanggal->toDateString()] ?? [];
            $n = count($skor);

            $hari[] = [
                'tanggal' => $tanggal->toDateString(),
                'label' => $tanggal->translatedFormat('j M'),
                'n' => $n,
                'rerata' => $n >= self::AMBANG_KELOMPOK ? array_sum($skor) / $n : null,
            ];
        }

        $nilai = array_filter(array_column($hari, 'rerata'), fn ($v) => $v !== null);
        $min = $nilai === [] ? 0.0 : min($nilai);
        $maks = $nilai === [] ? 0.0 : max($nilai);

        foreach ($hari as $i => $h) {
            $hari[$i]['x'] = Sparkline::x($i, self::JENDELA_HARI);
            $hari[$i]['y'] = $h['rerata'] === null ? null : Sparkline::y(Sparkline::baik($h['rerata'], $min, $maks, true));
        }

        return ['hari' => $hari, 'ruas' => Sparkline::ruas($hari)];
    }
}
