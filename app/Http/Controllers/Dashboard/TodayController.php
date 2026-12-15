<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\ReadinessStatus;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\Setting;
use App\Support\Cabor\Cabor;
use App\Support\Load\LoadCalculator;
use App\Support\Pemulihan\SinyalPemulihan;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

/**
 * Dasbor Hari Ini: kesiapan seluruh skuad pada hari WIB ini.
 *
 * Urutan baris: merah, kuning, belum isi, belum ada baseline, hijau. Yang belum
 * mengisi adalah ketidaktahuan, dan ketidaktahuan layak mendapat perhatian lebih
 * dulu daripada yang sudah diketahui aman. Dalam satu kelompok urutannya menurut
 * kode atlet, supaya daftar tidak berganti susunan antar muat ulang.
 *
 * D-1: kolom status yang dipakai ditentukan Policy (viewComplaints), bukan
 * peran. Pembaca tanpa hak itu menerima status_tanpa_keluhan untuk warna,
 * hitungan, DAN urutan; selisihnya dengan status penuh akan membocorkan siapa
 * yang melapor keluhan. Catatan keluhan tidak pernah dimasukkan ke data baris
 * mereka.
 */
class TodayController extends Controller
{
    /** Atlet yang belum punya entri hari ini. Bukan nilai ReadinessStatus. */
    private const BELUM_ISI = 'belum_isi';

    /** Urutan kelompok, terkecil tampil paling atas. */
    private const URUTAN = [
        ReadinessStatus::Merah->value => 0,
        ReadinessStatus::Kuning->value => 1,
        self::BELUM_ISI => 2,
        ReadinessStatus::BelumAdaBaseline->value => 3,
        ReadinessStatus::Hijau->value => 4,
    ];

    private const JENDELA_BEBAN_HARI = 7;

    /** Lebar strip tren kesiapan, sama dengan jendela 14 hari di layar lain. */
    private const JENDELA_TREN_HARI = 14;

    public function __invoke(): View
    {
        // Otorisasi sebelum satu baris pun dimuat.
        $this->authorize('viewTeam', ReadinessEntry::class);

        $hariIni = RecordReadinessEntry::hariIni();
        $pengguna = request()->user();

        // Hanya atlet aktif: yang nonaktif tidak muncul dan tidak ikut hitungan apa pun.
        $atlet = Cabor::terapkan(Athlete::query())->where('is_active', true)->orderBy('code')->get();

        $entri = ReadinessEntry::query()
            ->whereIn('athlete_id', $atlet->modelKeys())
            ->whereDate('entry_date', $hariIni->toDateString())
            ->get()
            ->keyBy('athlete_id');

        // Skor kemarin untuk kalimat "skor turun N dari kemarin" di kartu perhatian.
        // Satu kueri untuk seluruh skuad, bukan per atlet.
        $skorKemarin = ReadinessEntry::query()
            ->whereIn('athlete_id', $atlet->modelKeys())
            ->whereDate('entry_date', $hariIni->copy()->subDay()->toDateString())
            ->pluck('score', 'athlete_id');

        $beban = LoadCalculator::dailyLoadsForMany(
            $atlet->modelKeys(),
            $hariIni->copy()->subDays(self::JENDELA_BEBAN_HARI - 1),
            $hariIni,
        );

        // Arah pemulihan untuk atlet yang sudah mengisi: query tetap, berapa pun jumlahnya.
        $pemulihan = new SinyalPemulihan($entri->keys()->all(), $hariIni, $hariIni);

        /*
         * D-1: hak melihat keluhan diputuskan sekali per atlet, lalu dipakai
         * baris hari ini DAN tren 14 hari. Keduanya harus memilih kolom status
         * yang sama; kalau tren memakai status penuh sementara baris memakai
         * status_tanpa_keluhan, selisih hitungannya membocorkan siapa yang
         * melapor keluhan.
         */
        $bolehKeluhanPer = $atlet->mapWithKeys(
            fn (Athlete $a): array => [$a->id => $pengguna->can('viewComplaints', [ReadinessEntry::class, $a])],
        );

        $baris = $atlet->map(function (Athlete $a) use ($entri, $beban, $bolehKeluhanPer, $skorKemarin, $pemulihan, $hariIni): array {
            $entriAtlet = $entri->get($a->id);
            $bolehKeluhan = $bolehKeluhanPer[$a->id];

            $status = match (true) {
                $entriAtlet === null => null,
                $bolehKeluhan => $entriAtlet->status,
                default => $entriAtlet->status_tanpa_keluhan,
            };

            $kunci = $status?->value ?? self::BELUM_ISI;

            $baris = [
                'id' => $a->id,
                'kode' => $a->code,
                'nama' => $a->label,
                'status' => $kunci,
                'label' => $status?->label() ?? 'Belum mengisi',
                'skor' => $entriAtlet?->score,
                'skor_kemarin' => $skorKemarin->get($a->id),
                'beban' => array_sum($beban[$a->id]),
                'cabor' => $a->sport,
            ];

            // Arah pemulihan dihitung tanpa keluhan bagi pembaca yang tidak berhak (D-1).
            if ($entriAtlet !== null) {
                // Pembanding beban tim dihitung SinyalPemulihan terhadap rekan satu cabor.
                $baris['arah'] = $pemulihan->arah($a->id, $hariIni, $bolehKeluhan);
            }

            // Kunci keluhan hanya ada bila pembaca berhak; bagi yang lain ia tidak ada sama sekali.
            if ($bolehKeluhan && $entriAtlet?->complaint) {
                $baris['keluhan'] = $entriAtlet->complaint_note ?: 'Melapor keluhan fisik';
            }

            return $baris;
        })
            ->sortBy([
                fn (array $a, array $b) => self::URUTAN[$a['status']] <=> self::URUTAN[$b['status']],
                fn (array $a, array $b) => strcmp($a['kode'], $b['kode']),
            ])
            ->values()
            ->all();

        $total = array_fill_keys(array_keys(self::URUTAN), 0);
        foreach ($baris as $b) {
            $total[$b['status']]++;
        }
        $total['semua'] = count($baris);
        $total['terisi'] = $total['semua'] - $total[self::BELUM_ISI];

        // Rata-rata beban tim menjadi garis pembanding di setiap bar beban.
        // Skala bar dibulatkan ke atas per 500 AU supaya garis rata-rata tidak
        // bergeser-geser hanya karena satu atlet naik sedikit.
        $semuaBeban = array_column($baris, 'beban');
        $rataBeban = $semuaBeban === [] ? 0 : array_sum($semuaBeban) / count($semuaBeban);

        // Pembanding tiap atlet adalah rekan satu cabornya, juga saat "Semua cabor".
        $rataCabor = collect($baris)->groupBy('cabor')->map(fn ($g) => $g->avg('beban'));
        $baris = array_map(fn (array $b): array => $b + ['rata' => (float) $rataCabor[$b['cabor']]], $baris);
        $skalaBeban = max(500, (int) ceil(max([0, ...$semuaBeban]) * 1.05 / 500) * 500);

        $terakhir = $entri->max('created_at');

        return view('dasbor.hari-ini', [
            'tren' => $this->tren($atlet, $bolehKeluhanPer, $hariIni),
            'tanggal' => $hariIni,
            'diperbarui' => $terakhir?->copy()->setTimezone(config('app.timezone')),
            'baris' => $baris,
            'total' => $total,
            'rataBeban' => $rataBeban,
            'skalaBeban' => $skalaBeban,
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

    /**
     * Tren kesiapan skuad 14 hari: berapa atlet merah, kuning, hijau, belum
     * ada baseline, dan belum mengisi pada tiap hari WIB. Satu query untuk
     * seluruh jendela, berapa pun jumlah atlet atau harinya.
     *
     * Hari ini ikut ditampilkan, berbeda dengan tren di Ringkasan manajemen
     * yang menahannya. Alasannya: layar ini tidak menerbitkan agregat kepada
     * pembaca yang tidak boleh melihat data per atlet — pelatih sudah melihat
     * skor tiap atlet satu per satu di halaman yang sama, jadi tidak ada yang
     * bisa disimpulkan dari rerata yang belum bisa ia baca langsung.
     *
     * Penyebut tiap hari adalah atlet yang aktif SEKARANG, bukan yang aktif
     * pada hari itu. Atlet yang baru dinonaktifkan hilang dari hari-hari lampau,
     * sama seperti di seluruh layar ini.
     *
     * @param  Collection<int, Athlete>  $atlet
     * @param  Collection<int, bool>  $bolehKeluhanPer
     * @return list<array<string, mixed>>
     */
    private function tren($atlet, $bolehKeluhanPer, CarbonInterface $hariIni): array
    {
        $awal = $hariIni->copy()->subDays(self::JENDELA_TREN_HARI - 1);

        $entri = ReadinessEntry::query()
            ->whereIn('athlete_id', $atlet->modelKeys())
            ->whereDate('entry_date', '>=', $awal->toDateString())
            ->whereDate('entry_date', '<=', $hariIni->toDateString())
            ->get(['athlete_id', 'entry_date', 'status', 'status_tanpa_keluhan']);

        $perHari = [];
        foreach ($entri as $e) {
            $status = $bolehKeluhanPer[$e->athlete_id] ? $e->status : $e->status_tanpa_keluhan;
            $tanggal = $e->entry_date->toDateString();
            $perHari[$tanggal][$status->value] = ($perHari[$tanggal][$status->value] ?? 0) + 1;
        }

        $aktif = $atlet->count();
        $hari = [];

        for ($i = 0; $i < self::JENDELA_TREN_HARI; $i++) {
            $tanggal = $awal->copy()->addDays($i);
            $hitung = $perHari[$tanggal->toDateString()] ?? [];
            $terisi = array_sum($hitung);

            $hari[] = [
                'tanggal' => $tanggal,
                'hari_ini' => $tanggal->isSameDay($hariIni),
                'aktif' => $aktif,
                'terisi' => $terisi,
                'merah' => $hitung[ReadinessStatus::Merah->value] ?? 0,
                'kuning' => $hitung[ReadinessStatus::Kuning->value] ?? 0,
                'hijau' => $hitung[ReadinessStatus::Hijau->value] ?? 0,
                'belum_ada_baseline' => $hitung[ReadinessStatus::BelumAdaBaseline->value] ?? 0,
                'belum_isi' => max(0, $aktif - $terisi),
            ];
        }

        return $hari;
    }
}
