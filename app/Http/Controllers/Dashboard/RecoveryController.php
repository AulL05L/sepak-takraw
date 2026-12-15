<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\RecoveryDecision;
use App\Support\Cabor\Cabor;
use App\Support\Pemulihan\ArahPemulihan;
use App\Support\Pemulihan\EvaluasiKeputusan;
use App\Support\Pemulihan\SinyalPemulihan;
use Illuminate\View\View;

/**
 * Rekap pemulihan tim: sebaran arah pemulihan hari ini dan 14 hari terakhir,
 * tema saran yang paling sering muncul, saran tingkat tim, dan daftar atlet
 * yang perlu ditindaklanjuti. Mengikuti cabor aktif.
 *
 * Arah dihitung PERSIS seperti layar Hari ini: SinyalPemulihan yang sama,
 * pembanding beban tim tujuh hari yang sama, dan aturan keluhan D-1 yang sama
 * (pembaca tanpa hak keluhan menerima arah tanpa keluhan, juga di tren).
 * Jumlah query tetap, berapa pun jumlah atlet dan harinya.
 */
class RecoveryController extends Controller
{
    public const JENDELA_HARI = 14;

    /** Bagian skuad yang perlu dikurangi atau dipulihkan sebelum ada saran tingkat tim. */
    public const AMBANG_TIM = 0.3;

    public const URUTAN_ARAH = ['pulihkan', 'kurangi', 'lanjut', 'belum', 'belum_isi'];

    public function __invoke(): View
    {
        $this->authorize('viewTeam', ReadinessEntry::class);

        $pengguna = request()->user();
        $hariIni = RecordReadinessEntry::hariIni();
        $awal = $hariIni->copy()->subDays(self::JENDELA_HARI - 1);

        $atlet = Cabor::terapkan(Athlete::query())->where('is_active', true)->orderBy('code')->get();
        $id = $atlet->modelKeys();

        $sinyal = new SinyalPemulihan($id, $awal, $hariIni);
        $bolehKeluhan = $atlet->mapWithKeys(
            fn (Athlete $a): array => [$a->id => $pengguna->can('viewComplaints', [ReadinessEntry::class, $a])],
        );

        $tren = [];
        $hariIniArah = [];
        $arahPer = [];
        for ($t = $awal->copy(); $t->lte($hariIni); $t->addDay()) {
            $tanggal = $t->toDateString();
            $hitung = array_fill_keys(self::URUTAN_ARAH, 0);
            foreach ($atlet as $a) {
                $arah = $sinyal->arah($a->id, $t, $bolehKeluhan[$a->id]);
                $hitung[$arah['arah'] ?? 'belum_isi']++;
                $arahPer[$a->id][$tanggal] = $arah['arah'] ?? null;
                if ($tanggal === $hariIni->toDateString()) {
                    $hariIniArah[$a->id] = $arah;
                }
            }
            $tren[] = ['tanggal' => $t->copy(), 'hitung' => $hitung];
        }

        $hitungHariIni = end($tren)['hitung'];
        $terisi = count($atlet) - $hitungHariIni['belum_isi'];

        // Tema saran hari ini: berapa atlet yang mendapat saran bertema itu.
        $tema = array_fill_keys(array_keys(ArahPemulihan::TEMA), 0);
        foreach ($hariIniArah as $arah) {
            foreach (array_unique(array_column($arah['saran'] ?? [], 'tema')) as $k) {
                $tema[$k]++;
            }
        }
        arsort($tema);
        $tema = array_filter($tema);

        $tindakLanjut = $atlet
            ->filter(fn (Athlete $a) => in_array($hariIniArah[$a->id]['arah'] ?? null, ['pulihkan', 'kurangi'], true))
            ->sortBy(fn (Athlete $a) => [array_search($hariIniArah[$a->id]['arah'], self::URUTAN_ARAH, true), $a->code])
            ->map(fn (Athlete $a) => ['atlet' => $a, 'arah' => $hariIniArah[$a->id]])
            ->values();

        // Keputusan pelatih 14 hari dan hasilnya keesokan harinya (langkah evaluasi).
        $keputusan = RecoveryDecision::query()->with('user:id,name')->whereIn('athlete_id', $id)
            ->whereDate('decided_for', '>=', $awal->toDateString())->get();

        return view('dasbor.pemulihan', [
            'keputusanHariIni' => $keputusan->filter(fn ($d) => $d->decided_for->isSameDay($hariIni))->keyBy('athlete_id'),
            'rekapKeputusan' => EvaluasiKeputusan::rekap($keputusan->reject(fn ($d) => $d->decided_for->isSameDay($hariIni)), $arahPer),
            'hariIni' => $hariIni,
            'jumlahAtlet' => count($atlet),
            'terisi' => $terisi,
            'hitung' => $hitungHariIni,
            'tren' => $tren,
            'tema' => $tema,
            'tindakLanjut' => $tindakLanjut,
            'saranTim' => self::saranTim($hitungHariIni, $terisi, $tema),
        ]);
    }

    /**
     * Saran tingkat tim dari sebaran arah hari ini. Ini bahan keputusan pelatih,
     * bukan keputusan: sistem tidak mengubah program latihan sendiri.
     *
     * @param  array<string, int>  $hitung
     * @param  array<string, int>  $tema
     * @return list<array{angka: string, siapa: string, aksi: string}>
     */
    public static function saranTim(array $hitung, int $terisi, array $tema): array
    {
        if ($terisi === 0) {
            return [];
        }

        // Tiap saran: angka yang menjadi alasannya, lalu tindakan dalam satu kalimat.
        $saran = [];
        $berat = $hitung['pulihkan'] + $hitung['kurangi'];
        if ($berat / $terisi >= self::AMBANG_TIM) {
            $saran[] = [
                'angka' => $berat.' dari '.$terisi,
                'siapa' => 'perlu beban dikurangi atau dipulihkan',
                'aksi' => 'Turunkan volume sesi tim, atau pisahkan kelompok ringan.',
            ];
        }
        if ($hitung['pulihkan'] > 0) {
            $saran[] = [
                'angka' => $hitung['pulihkan'].' atlet',
                'siapa' => 'perlu dipulihkan dulu',
                'aksi' => 'Ganti latihan utama dengan sesi pemulihan. Bicarakan sebelum sesi dimulai.',
            ];
        }
        $teratas = array_key_first($tema);
        if ($teratas !== null && $tema[$teratas] / $terisi >= self::AMBANG_TIM) {
            $saran[] = [
                'angka' => $tema[$teratas].' atlet',
                'siapa' => 'sama-sama bermasalah di '.mb_strtolower(ArahPemulihan::TEMA[$teratas]),
                'aksi' => 'Banyak atlet sekaligus biasanya berarti program atau jadwal, bukan individu. Periksa itu dulu.',
            ];
        }

        return $saran;
    }
}
