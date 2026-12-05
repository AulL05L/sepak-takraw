<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\ReadinessStatus;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\Setting;
use App\Support\Load\LoadCalculator;
use App\Support\Pemulihan\SinyalPemulihan;
use Illuminate\Contracts\View\View;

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

    public function __invoke(): View
    {
        // Otorisasi sebelum satu baris pun dimuat.
        $this->authorize('viewTeam', ReadinessEntry::class);

        $hariIni = RecordReadinessEntry::hariIni();
        $pengguna = request()->user();

        // Hanya atlet aktif: yang nonaktif tidak muncul dan tidak ikut hitungan apa pun.
        $atlet = Athlete::query()->where('is_active', true)->orderBy('code')->get();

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
        // Pembanding beban tim sama dengan bar beban di layar ini.
        $totalBeban = array_map('array_sum', $beban);
        $rataTim = $totalBeban === [] ? 0 : array_sum($totalBeban) / count($totalBeban);
        $pemulihan = new SinyalPemulihan($entri->keys()->all(), $hariIni, $hariIni);

        $baris = $atlet->map(function (Athlete $a) use ($entri, $beban, $pengguna, $skorKemarin, $pemulihan, $rataTim, $hariIni): array {
            $entriAtlet = $entri->get($a->id);
            $bolehKeluhan = $pengguna->can('viewComplaints', [ReadinessEntry::class, $a]);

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
            ];

            // Arah pemulihan dihitung tanpa keluhan bagi pembaca yang tidak berhak (D-1).
            if ($entriAtlet !== null) {
                $baris['arah'] = $pemulihan->arah(
                    $a->id,
                    $hariIni,
                    $bolehKeluhan,
                    $rataTim > 0 ? (array_sum($beban[$a->id]) - $rataTim) / $rataTim * 100 : null,
                );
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
        $skalaBeban = max(500, (int) ceil(max([0, ...$semuaBeban]) * 1.05 / 500) * 500);

        $terakhir = $entri->max('created_at');

        return view('dasbor.hari-ini', [
            'tanggal' => $hariIni,
            'diperbarui' => $terakhir?->copy()->setTimezone(config('app.timezone')),
            'baris' => $baris,
            'total' => $total,
            'rataBeban' => $rataBeban,
            'skalaBeban' => $skalaBeban,
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

}
