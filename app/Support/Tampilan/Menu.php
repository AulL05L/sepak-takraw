<?php

namespace App\Support\Tampilan;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\TrainingPhase;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Cabor\Cabor;

/**
 * Menu samping dan tab layar, per peran.
 *
 * Pemakainya pelatih dan atlet yang terbiasa dengan Excel, bukan dengan
 * website (permintaan Aulia, 26 Desember 2026). Karena itu pelatih hanya
 * mendapat enam butir harian; layar yang menjawab pertanyaan yang sama
 * digabung di satu butir dan dipilih lewat tab. Layar riset dan pengaturan
 * masuk grup tertutup yang hanya dilihat pemegang pengaturan.
 *
 * Hak akses tetap dari Policy; yang diatur di sini hanya susunan dan nama.
 *
 * @phpstan-type Butir array{href: string, label: string, ikon: string, aktif: bool}
 */
final class Menu
{
    /**
     * @return list<array{judul: string|null, lipat: bool, butir: list<Butir>}>
     */
    public static function untuk(User $u): array
    {
        $kelompok = $u->role->isAtlet() ? self::atlet($u) : self::staf($u);

        return array_values(array_filter($kelompok, fn (array $k) => $k['butir'] !== []));
    }

    /**
     * Tab layar yang sedang dibuka, atau null bila layar ini berdiri sendiri.
     *
     * @return array{nama: string, butir: list<Butir>}|null
     */
    public static function tab(User $u): ?array
    {
        if ($u->role->isAtlet()) {
            return null;
        }

        foreach (['Hari ini' => self::layarHariIni($u), 'Tes fisik' => self::layarTes($u)] as $nama => $butir) {
            if (count($butir) > 1 && in_array(true, array_column($butir, 'aktif'), true)) {
                return ['nama' => $nama, 'butir' => $butir];
            }
        }

        return null;
    }

    /** @return list<array{judul: string|null, lipat: bool, butir: list<Butir>}> */
    private static function atlet(User $u): array
    {
        $id = $u->athlete_id;

        return [
            self::kelompok('Hari ini', [
                $id ? self::butir('/saya', 'Beranda', 'beranda', 'saya') : null,
            ]),
            self::kelompok('Isi data', [
                $u->can('create', ReadinessEntry::class) ? self::butir('/readiness', 'Kesiapan harian', 'kesiapan-harian', 'readiness*') : null,
                $u->can('viewAny', TrainingSession::class) ? self::butir('/latihan', 'Latihan & RPE', 'latihan', 'latihan*') : null,
            ]),
            self::kelompok('Data saya', [
                $id ? self::butir("/atlet/$id/detail", 'Profil & grafik', 'profil-grafik', 'atlet/*/detail') : null,
                $u->can('viewAny', TestSession::class) ? self::butir('/tes', 'Hasil tes', 'tes', 'tes*') : null,
                $id ? self::butir("/atlet/$id/laporan", 'Laporan saya', 'laporan', 'atlet/*/laporan*') : null,
            ]),
        ];
    }

    /** @return list<array{judul: string|null, lipat: bool, butir: list<Butir>}> */
    private static function staf(User $u): array
    {
        $hariIni = self::layarHariIni($u);
        $tes = self::layarTes($u);
        // Manajemen tidak boleh membaca data per atlet; layarnya satu ringkasan skuad.
        $hanyaAgregat = $hariIni === [] && $u->can('viewSummary', ReadinessEntry::class);

        return [
            self::kelompok(null, [
                $hanyaAgregat ? self::butir('/ringkasan', 'Ringkasan', 'ringkasan', 'ringkasan') : null,
                $hariIni !== [] ? self::butir($hariIni[0]['href'], 'Hari ini', 'hari-ini', 'dasbor', 'dasbor/pemulihan') : null,
                $u->can('viewAny', Athlete::class) ? self::butir('/atlet', 'Atlet', 'atlet', 'atlet*', 'readiness/atlet/*') : null,
                $u->can('viewAny', TrainingSession::class)
                    ? self::butir('/latihan', $u->role->managesAthletes() ? 'Catat latihan' : 'Latihan', 'latihan', 'latihan*') : null,
                $tes !== [] ? self::butir($tes[0]['href'], 'Tes fisik', 'tes', 'tes*', 'dasbor/ringkasan-tim', 'dasbor/biomotor', 'dasbor/kekuatan') : null,
                $u->can('viewAny', TrainingPhase::class) ? self::butir('/periodisasi', 'Jadwal latihan', 'periodisasi', 'periodisasi*') : null,
                $u->can('viewAny', Athlete::class) ? self::butir('/laporan', 'Laporan', 'laporan', 'laporan*') : null,
            ]),
            self::kelompok('Riset & pengaturan', ! $u->bolehAturSistem() ? [] : [
                $u->can('viewAny', ReadinessQuestionnaire::class) ? self::butir('/kuesioner', 'Kuesioner', 'kuesioner', 'kuesioner*') : null,
                self::butir('/dasar-ilmiah', 'Dasar ilmiah', 'dasar-ilmiah', 'dasar-ilmiah'),
                self::butir('/pengaturan/ambang', 'Batas warna', 'ambang', 'pengaturan/ambang'),
                self::butir('/efektivitas', 'Uji efektivitas', 'uji-efektivitas', 'efektivitas'),
            ], lipat: true),
        ];
    }

    /** @return list<Butir> */
    private static function layarHariIni(User $u): array
    {
        return ! $u->can('viewTeam', ReadinessEntry::class) ? [] : [
            self::butir('/dasbor', 'Kesiapan', 'hari-ini', 'dasbor'),
            self::butir('/dasbor/pemulihan', 'Pemulihan', 'pemulihan', 'dasbor/pemulihan'),
        ];
    }

    /** @return list<Butir> */
    private static function layarTes(User $u): array
    {
        $tim = $u->can('viewTeam', TestResult::class);

        return array_values(array_filter([
            $u->can('viewAny', TestSession::class) ? self::butir('/tes', 'Sesi tes', 'tes', 'tes') : null,
            $tim ? self::butir('/dasbor/ringkasan-tim', 'Nilai per atlet', 'ringkasan', 'dasbor/ringkasan-tim') : null,
            $tim ? self::butir('/dasbor/biomotor', 'Perkembangan tim', 'biomotor', 'dasbor/biomotor') : null,
            $tim && TestItem::adaSatuRm(Cabor::aktif()) ? self::butir('/dasbor/kekuatan', 'Kekuatan (1RM)', 'kekuatan', 'dasbor/kekuatan') : null,
        ]));
    }

    /** @return Butir */
    private static function butir(string $href, string $label, string $ikon, string ...$jalur): array
    {
        return ['href' => $href, 'label' => $label, 'ikon' => $ikon, 'aktif' => request()->is(...$jalur)];
    }

    /**
     * @param  list<Butir|null>  $butir
     * @return array{judul: string|null, lipat: bool, butir: list<Butir>}
     */
    private static function kelompok(?string $judul, array $butir, bool $lipat = false): array
    {
        return ['judul' => $judul, 'lipat' => $lipat, 'butir' => array_values(array_filter($butir))];
    }
}
