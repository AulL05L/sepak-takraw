<?php

namespace App\Support\Load;

use App\Models\Athlete;
use App\Models\SessionParticipation;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Penghitung beban latihan: beban sesi (session-RPE Foster), beban harian,
 * monotony, strain, dan ACWR. Semua angka dikembalikan tanpa pembulatan;
 * pembulatan dan tulisan "tidak terdefinisi" untuk null adalah urusan tampilan.
 *
 * Semua batas jendela adalah hari kalender WIB (zona waktu aplikasi), inklusif
 * di kedua ujung.
 */
class LoadCalculator
{
    /** Panjang jendela akut dan kronis ACWR, dalam hari. */
    private const HARI_AKUT = 7;

    private const HARI_KRONIS = 28;

    /**
     * Beban satu sesi = RPE x durasi menit. 90 menit pada RPE 7 = 630.
     */
    public static function sessionLoad(int $durationMin, int $rpe): int
    {
        return $rpe * $durationMin;
    }

    /**
     * Beban harian atlet pada [$from, $to], inklusif di kedua ujung, satu nilai
     * per hari kalender WIB. Kunci array adalah tanggal 'Y-m-d' dalam urutan naik.
     * Hari tanpa sesi tetap muncul dengan nilai 0, bukan hilang dari deret.
     *
     * Yang dihitung hanya baris dengan Attendance::countsAsPresent() true (Hadir).
     * Sakit, izin, dan alfa bernilai 0 walau barisnya membawa RPE, sebab database
     * tidak melarang kombinasi itu. Filter sengaja pada kehadiran, bukan pada
     * "rpe tidak null".
     *
     * Baris Hadir dengan rpe null (database mengizinkannya) dihitung 0: RPE
     * belum tercatat berarti beban tidak diketahui, dan tidak dikarang. Ia
     * tidak pernah menjadi null x durasi. Beberapa sesi pada tanggal yang sama
     * dijumlahkan, karena tanggal sesi tidak unik.
     *
     * @return array<string, int>
     *
     * @throws InvalidArgumentException jika $from jatuh setelah $to.
     */
    public static function dailyLoads(Athlete $athlete, CarbonInterface $from, CarbonInterface $to): array
    {
        return self::dailyLoadsForMany([$athlete->id], $from, $to)[$athlete->id];
    }

    /**
     * Sama dengan dailyLoads() untuk banyak atlet sekaligus, dengan jumlah query
     * tetap (dua) berapa pun jumlah atlet: dasbor tim memanggilnya sekali, bukan
     * sekali per atlet. Aturan hitungnya satu dan sama; dailyLoads() hanya
     * membungkus method ini untuk satu atlet.
     *
     * @param  array<int, int>  $athleteIds
     * @return array<int, array<string, int>> id atlet => beban harian (deret penuh, nol ikut)
     *
     * @throws InvalidArgumentException jika $from jatuh setelah $to.
     */
    public static function dailyLoadsForMany(array $athleteIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $awal = self::hariWib($from);
        $akhir = self::hariWib($to);

        if ($awal->gt($akhir)) {
            throw new InvalidArgumentException('Jendela beban terbalik: tanggal awal setelah tanggal akhir.');
        }

        $kosong = [];
        for ($hari = $awal->copy(); $hari->lte($akhir); $hari->addDay()) {
            $kosong[$hari->toDateString()] = 0;
        }

        $beban = [];
        foreach ($athleteIds as $id) {
            $beban[$id] = $kosong;
        }

        if ($athleteIds === []) {
            return $beban;
        }

        $baris = SessionParticipation::query()
            ->whereIn('athlete_id', $athleteIds)
            ->whereHas('session', function ($query) use ($awal, $akhir): void {
                $query->whereDate('session_date', '>=', $awal->toDateString())
                    ->whereDate('session_date', '<=', $akhir->toDateString());
            })
            ->with('session')
            ->get();

        foreach ($baris as $partisipasi) {
            if (! $partisipasi->attendance->countsAsPresent() || $partisipasi->rpe === null) {
                continue;
            }

            $tanggal = $partisipasi->session->session_date->toDateString();
            $beban[$partisipasi->athlete_id][$tanggal] += self::sessionLoad($partisipasi->session->duration_minutes, $partisipasi->rpe);
        }

        return $beban;
    }

    /**
     * Monotony = rerata beban harian / simpangan baku beban harian pada jendela.
     * Simpangan baku memakai rumus populasi (pembagi n, bukan n-1).
     *
     * Mengembalikan null, tidak pernah INF atau NAN, bila deret kosong atau
     * simpangan baku nol (beban identik tiap hari, termasuk tujuh hari libur
     * total): monotony tidak terdefinisi. Berbeda dari readiness, tidak ada
     * lantai sd di sini. Nol dideteksi dengan aritmetika bilangan bulat
     * (n * sum(x^2) - sum(x)^2 = 0), jadi tidak bergantung pada galat float.
     *
     * @param  array<array-key, int>  $dailyLoads
     */
    public static function monotony(array $dailyLoads): ?float
    {
        $beban = array_values($dailyLoads);
        $n = count($beban);

        if ($n === 0) {
            return null;
        }

        $jumlah = array_sum($beban);
        $jumlahKuadrat = array_sum(array_map(fn (int $x): int => $x * $x, $beban));
        $pembilangVarians = $n * $jumlahKuadrat - $jumlah ** 2;

        if ($pembilangVarians === 0) {
            return null;
        }

        $rerata = $jumlah / $n;
        $simpanganBaku = sqrt($pembilangVarians) / $n;

        return $rerata / $simpanganBaku;
    }

    /**
     * Strain = total beban pada jendela x monotony (monotony tanpa pembulatan).
     * Null bila monotony null.
     *
     * @param  array<array-key, int>  $dailyLoads
     */
    public static function strain(array $dailyLoads): ?float
    {
        $monotony = self::monotony($dailyLoads);

        if ($monotony === null) {
            return null;
        }

        return array_sum($dailyLoads) * $monotony;
    }

    /**
     * ACWR pada hari $date = rerata beban harian 7 hari terakhir (akut) dibagi
     * rerata beban harian 28 hari terakhir (kronis). Keduanya rerata harian,
     * sehingga rasionya tak berdimensi.
     *
     * Jendela: akut [D-6, D], kronis [D-27, D], inklusif dan MEMASUKKAN hari D.
     * Berbeda dari baseline readiness ([D-28, D-1]) yang membuang D agar skor yang
     * dinilai tidak membandingkan dirinya sendiri; beban hari D sudah terjadi dan
     * diinput sesudah sesi, dan konvensi ACWR memasukkan hari itu.
     *
     * Null bila:
     * - riwayat atlet kurang dari 28 hari: baris keikutsertaan tertua (status
     *   apa pun) jatuh setelah D-27, sehingga hari sebelum itu bukan libur
     *   melainkan belum tercatat;
     * - rerata kronis nol (sebulan penuh tanpa beban): rasio tak terdefinisi,
     *   alasannya sama dengan monotony. Akut nol dengan kronis positif sah: 0.0.
     */
    public static function acwr(Athlete $athlete, CarbonInterface $date): ?float
    {
        $hari = self::hariWib($date);
        $awalKronis = $hari->copy()->subDays(self::HARI_KRONIS - 1);

        $tertua = SessionParticipation::query()
            ->where('athlete_id', $athlete->id)
            ->join('training_sessions', 'training_sessions.id', '=', 'session_participations.training_session_id')
            ->min('training_sessions.session_date');

        if ($tertua === null || self::hariWib(Carbon::parse($tertua, config('app.timezone')))->gt($awalKronis)) {
            return null;
        }

        return self::acwrDariDeret(array_values(self::dailyLoads($athlete, $awalKronis, $hari)));
    }

    /**
     * Bagian hitung ACWR dari deret beban harian 28 hari [D-27, D] yang sudah
     * dimuat, untuk pemanggil yang memuat beban banyak atlet sekaligus. Pemeriksaan
     * riwayat 28 hari tetap tugas pemanggil (lihat acwr()).
     *
     * @param  list<int>  $kronis  tepat 28 nilai, hari tertua lebih dulu
     */
    public static function acwrDariDeret(array $kronis): ?float
    {
        $totalKronis = array_sum($kronis);

        if ($totalKronis === 0 || count($kronis) !== self::HARI_KRONIS) {
            return null;
        }

        $rerataKronis = $totalKronis / self::HARI_KRONIS;
        $akut = array_slice($kronis, -self::HARI_AKUT);
        $rerataAkut = array_sum($akut) / self::HARI_AKUT;

        return $rerataAkut / $rerataKronis;
    }

    /**
     * Hari kalender WIB pada awal hari, dari instan mana pun.
     */
    private static function hariWib(CarbonInterface $tanggal): CarbonInterface
    {
        return $tanggal->copy()->setTimezone(config('app.timezone'))->startOfDay();
    }
}
