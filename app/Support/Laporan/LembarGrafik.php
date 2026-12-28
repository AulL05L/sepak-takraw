<?php

namespace App\Support\Laporan;

use App\Models\Athlete;
use App\Models\TestSession;
use App\Support\Cabor\Cabor;
use App\Support\Laporan\ExcelBiomotor as Audit;
use Illuminate\Support\Collection;

/**
 * Lembar "Grafik Tim" dan satu lembar per atlet di Excel Biomotor.
 *
 * Tidak ada angka baru di sini: setiap sel adalah rumus yang mengambil dari
 * lembar "BMI & Biomotor" dan "1 RM", jadi lembar audit tetap satu-satunya
 * sumber dan grafiknya ikut berubah saat angka di sana diubah.
 *
 * Rata-rata komponen dan rata-rata semua item memakai aturan layar aplikasi:
 * kanan dan kiri dirata-rata dulu menjadi satu item (lihat DasborHasilTes).
 */
final class LembarGrafik
{
    /** Urutan tes memakai satu warna dari muda ke tua, supaya urutannya terbaca; Test terakhir paling tua. */
    private const WARNA_TES = ['F2A25C', 'E8791A', 'B9510B', '753104'];

    private const WARNA_UTAMA = 'E8791A';

    private const KEPALA = ['tebal' => true, 'rata' => 'center', 'bungkus' => true, 'garis' => true, 'isi' => 'FFF5EFE9'];

    private const KEPALA_KIRI = ['tebal' => true, 'rata' => 'left', 'bungkus' => true, 'garis' => true, 'isi' => 'FFF5EFE9'];

    private const TEKS = ['garis' => true];

    private const SEL = ['rata' => 'center', 'garis' => true];

    private const PERSEN = ['rata' => 'center', 'garis' => true, 'format' => '0%'];

    private const CATATAN = ['ukuran' => 9, 'warnaHuruf' => 'FF595959'];

    /**
     * Baris tabel hasil tes: [judul, satuan, komponen, pasangan, kolom hasil Test 1,
     * langkah, kolom target, langkah, kolom persen Test 1, langkah, format angka].
     * Kolom menunjuk lembar "BMI & Biomotor"; langkah = jarak ke kolom Test berikutnya.
     */
    private const HASIL = [
        ['Sit and reach', 'cm', 'Flexibility', null, 'T', 1, 'X', 0, 'Y', 1, null],
        ['1 Leg Balance, kanan', 'detik', 'Balance', 'balance', 'AC', 2, 'AK', 0, 'AL', 2, null],
        ['1 Leg Balance, kiri', 'detik', 'Balance', 'balance', 'AD', 2, 'AK', 0, 'AM', 2, null],
        ['Vertical jump', 'cm', 'Leg Power', null, 'AT', 1, 'AX', 0, 'AY', 1, null],
        ['Sprint 20 m', 'detik', 'Speed', null, 'BC', 1, 'BG', 0, 'BH', 1, '0.00'],
        ['T Test', 'detik', 'Agility', null, 'BL', 1, 'BP', 0, 'BQ', 1, '0.00'],
        ['Push up 1 menit', 'repetisi', 'Muscle Endurance', null, 'BU', 1, 'BY', 0, 'BZ', 1, null],
        ['Sit up 2 menit', 'repetisi', 'Muscle Endurance', null, 'CD', 1, 'CH', 0, 'CI', 1, null],
        ['1 Leg Squat 1 menit, kanan', 'repetisi', 'Muscle Endurance', 'squat', 'CM', 2, 'CU', 0, 'CV', 2, null],
        ['1 Leg Squat 1 menit, kiri', 'repetisi', 'Muscle Endurance', 'squat', 'CN', 2, 'CU', 0, 'CW', 2, null],
        ['RAST 6 × 35 m', 'watt', 'Anaerobic Endurance', null, 'DR', 18, 'DT', 18, 'DU', 18, '0'],
        ['Bleep test (VO2max)', 'ml/kg/menit', 'Aerobic Endurance', null, 'FZ', 3, 'GJ', 0, 'GK', 1, '0.0'],
    ];

    /** Gerakan 1RM => kolom di lembar "1 RM". */
    private const GERAKAN = [
        'Squat' => 'J', 'Deadlift' => 'K', 'Hip Thrust' => 'L', 'Leg Extension, kanan' => 'M',
        'Leg Extension, kiri' => 'N', 'Leg Curl' => 'O', 'Bench Press' => 'P', 'Lat Pull Down' => 'Q',
    ];

    /** Baris-baris tetap di lembar atlet, dipakai juga oleh rumus di Grafik Tim. */
    private const BARIS_HASIL = 12;

    private const BARIS_KOMPONEN = 27;

    private const BARIS_RATA = 37;

    private const BARIS_JUMLAH = 39;

    /** @var array<int, string> id atlet => nama lembarnya */
    private array $nama = [];

    /**
     * @param  Collection<int, Athlete>  $atlet  urut seperti baris di lembar audit
     * @param  list<TestSession>  $sesi
     * @param  array<int, array{baris: int, tes: ?int}>  $satuRm  id atlet => baris 1RM di lembar "1 RM" dan Test berapa
     */
    public function __construct(private XlsxBuku $buku, private Collection $atlet, private array $sesi, private array $satuRm)
    {
        foreach ($atlet as $a) {
            $this->nama[$a->id] = XlsxBuku::namaLembar(filled($a->name) ? $a->code.' '.$a->name : $a->code);
        }
    }

    /** @return list<string> */
    private static function komponen(): array
    {
        return array_values(array_unique(array_column(self::HASIL, 2)));
    }

    // ------------------------------------------------------------------
    // Satu lembar per atlet
    // ------------------------------------------------------------------

    public function perAtlet(): void
    {
        foreach ($this->atlet->values() as $n => $a) {
            $this->lembarAtlet($this->buku->lembar($this->nama[$a->id]), $a, Audit::BARIS_AWAL + $n);
        }
    }

    private function lembarAtlet(XlsxLembar $l, Athlete $a, int $r): void
    {
        foreach (['A' => 27, 'B' => 12, 'G' => 8, 'L' => 2] as $k => $w) {
            $l->lebar($k, $w);
        }
        foreach (['C', 'D', 'E', 'F', 'H', 'I', 'J', 'K'] as $k) {
            $l->lebar($k, 9);
        }

        $usia = $a->ageOn(today());
        $l->isi('A1', $a->label, ['tebal' => true, 'ukuran' => 16])->tinggi(1, 24);
        $l->isi('A2', implode('  ·  ', array_filter([
            $a->code,
            ['L' => 'Putra', 'P' => 'Putri'][$a->gender] ?? 'Jenis kelamin belum diisi',
            $usia === null ? null : $usia.' tahun',
            $a->position ? ucfirst($a->position) : null,
            $a->height_cm ? $a->height_cm.' cm' : null,
        ])));
        $l->isi('A3', implode('   ', array_map(fn (int $t, TestSession $s) => 'Test '.($t + 1).' = '.$s->label.'.', array_keys($this->sesi), $this->sesi)), self::CATATAN);
        if ($a->gender === null) {
            $l->isi('A4', 'Jenis kelamin belum diisi, jadi persen baru dihitung untuk item yang target putra dan putrinya sama.', self::CATATAN);
        }

        // Berat dan IMT.
        $l->gabung('A5:B5', 'Berat dan IMT', self::KEPALA_KIRI);
        foreach ([['Berat badan', 'kg', 'H', '0.0'], ['IMT', 'kg/m²', 'L', '0.0'], ['Kategori IMT', '', 'P', null]] as $i => [$judul, $satuan, $kolom, $format]) {
            $b = 6 + $i;
            $l->isi('A'.$b, $judul, self::TEKS)->isi('B'.$b, $satuan, self::SEL);
            for ($t = 0; $t < Audit::TES; $t++) {
                $this->ambil($l, self::geser('C', $t).$b, Audit::LEMBAR, self::geser($kolom, $t).$r, self::SEL + ($format === null ? [] : ['format' => $format]));
            }
        }

        // Hasil tiap item tes.
        $l->gabung('A10:A11', 'Item tes', self::KEPALA_KIRI)->gabung('B10:B11', 'Satuan', self::KEPALA);
        $l->gabung('C10:F10', 'Hasil', self::KEPALA)->gabung('G10:G11', 'Target', self::KEPALA)->gabung('H10:K10', 'Persen dari target', self::KEPALA);
        for ($t = 0; $t < Audit::TES; $t++) {
            $l->isi(self::geser('C', $t).'5', 'Test '.($t + 1), self::KEPALA);
            $l->isi(self::geser('C', $t).'11', 'Test '.($t + 1), self::KEPALA);
            $l->isi(self::geser('H', $t).'11', 'Test '.($t + 1), self::KEPALA);
            $l->isi(self::geser('H', $t).(self::BARIS_KOMPONEN - 1), 'Test '.($t + 1), self::KEPALA);
        }
        $anggota = [];
        foreach (self::HASIL as $i => [$judul, $satuan, $komponen, $pasangan, $hasil, $lh, $target, , $persen, $lp, $format]) {
            $b = self::BARIS_HASIL + $i;
            $anggota[$komponen][$pasangan ?? 'satu'][] = $b;
            $l->isi('A'.$b, $judul, self::TEKS)->isi('B'.$b, $satuan, self::SEL);
            $this->ambil($l, 'G'.$b, Audit::LEMBAR, $target.$r, self::SEL);
            for ($t = 0; $t < Audit::TES; $t++) {
                $this->ambil($l, self::geser('C', $t).$b, Audit::LEMBAR, self::geser($hasil, $t * $lh).$r, self::SEL + ($format === null ? [] : ['format' => $format]));
                $this->ambil($l, self::geser('H', $t).$b, Audit::LEMBAR, self::geser($persen, $t * $lp).$r, self::PERSEN);
            }
        }

        // Rata-rata per komponen fisik, lalu semua item.
        $l->gabung('A'.(self::BARIS_KOMPONEN - 1).':F'.(self::BARIS_KOMPONEN - 1), 'Rata-rata per komponen fisik', self::KEPALA_KIRI);
        $l->isi('G'.(self::BARIS_KOMPONEN - 1), 'Target', self::KEPALA);
        foreach (self::komponen() as $i => $komponen) {
            $b = self::BARIS_KOMPONEN + $i;
            $l->gabung("A{$b}:F{$b}", $komponen, self::TEKS)->isi('G'.$b, 1, self::PERSEN);
            for ($t = 0; $t < Audit::TES; $t++) {
                $k = self::geser('H', $t);
                Rerata::tulis($l, $k.$b, array_map(fn ($x) => $k.$x, $anggota[$komponen]['satu'] ?? []),
                    array_values(array_map(fn ($p) => array_map(fn ($x) => $k.$x, $p), array_diff_key($anggota[$komponen], ['satu' => 0]))), self::PERSEN);
            }
        }
        // Rata-rata dari 1 item tidak sebanding dengan rata-rata dari 10 item, jadi jumlahnya ikut di judul kolom dan grafik.
        [$judul, $rata, $sasaran, $jumlah, $peringkat] = [self::BARIS_RATA - 1, self::BARIS_RATA, self::BARIS_RATA + 1, self::BARIS_JUMLAH, self::BARIS_JUMLAH + 1];
        $l->gabung("A{$judul}:G{$judul}", 'Semua item', self::KEPALA_KIRI)->tinggi($judul, 30);
        $l->gabung("A{$rata}:G{$rata}", 'Rata-rata', self::TEKS + ['tebal' => true]);
        $l->gabung("A{$sasaran}:G{$sasaran}", 'Target', self::TEKS);
        $l->gabung("A{$jumlah}:G{$jumlah}", 'Jumlah item yang dihitung', self::TEKS);
        $l->gabung("A{$peringkat}:G{$peringkat}", 'Peringkat di tim', self::TEKS);
        $tunggal = array_merge(...array_values(array_map(fn ($x) => $x['satu'] ?? [], $anggota)));
        $pasangan = array_merge(...array_values(array_map(fn ($x) => array_values(array_diff_key($x, ['satu' => 0])), $anggota)));
        for ($t = 0; $t < Audit::TES; $t++) {
            $k = self::geser('H', $t);
            $this->ambil($l, $k.$rata, Audit::LEMBAR, self::geser('GO', $t).$r, self::PERSEN + ['tebal' => true]);
            $l->isi($k.$sasaran, 1, self::PERSEN);
            Rerata::jumlahItem($l, $k.$jumlah, array_map(fn ($x) => $k.$x, $tunggal), array_map(fn ($p) => array_map(fn ($x) => $k.$x, $p), $pasangan), self::SEL);
            $l->rumus($k.$judul, '="Test '.($t + 1).'"&CHAR(10)&'.$k.$jumlah.'&" item"', self::KEPALA, 'Test '.($t + 1)."\n".$l->nilai($k.$jumlah).' item');
            $this->ambil($l, $k.$peringkat, Audit::LEMBAR, self::geser('GT', $t).$r, self::SEL);
        }
        $l->skalaWarna('H'.self::BARIS_HASIL.':K'.$rata, titik: Audit::TITIK_PERSEN);

        // 1RM: satu tes, yang terakhir punya hasil 1RM.
        $satuRm = $this->satuRm[$a->id];
        $awal = $peringkat + 3;
        $l->gabung('A'.($awal - 1).':B'.($awal - 1), '1RM (perkiraan)', self::KEPALA_KIRI);
        $l->isi('C'.($awal - 1), 'kg', self::KEPALA);
        foreach (array_keys(self::GERAKAN) as $i => $gerakan) {
            $l->gabung('A'.($awal + $i).':B'.($awal + $i), $gerakan, self::TEKS);
            $this->ambil($l, 'C'.($awal + $i), '1 RM', self::GERAKAN[$gerakan].$satuRm['baris'], self::SEL + ['format' => '0.0']);
        }
        $akhir = $awal + count(self::GERAKAN) - 1;

        $this->grafikAtlet($l, $satuRm['tes'], $awal, $akhir);
        $l->cetakSatuHalaman(mendatar: true);
    }

    private function grafikAtlet(XlsxLembar $l, ?int $tesSatuRm, int $awalRm, int $akhirRm): void
    {
        $adaPersen = array_filter(range(0, Audit::TES - 1), fn ($t) => $l->nilai(self::geser('H', $t).self::BARIS_RATA) !== '');
        if ($adaPersen === []) {
            $l->isi('M5', 'Belum ada hasil tes yang bisa dibandingkan dengan target.', self::CATATAN);
        } else {
            $akhir = self::BARIS_KOMPONEN + count(self::komponen()) - 1;
            $seri = [];
            foreach (array_keys($this->sesi) as $t) {
                $k = self::geser('H', $t);
                $seri[] = ['nama' => $k.(self::BARIS_KOMPONEN - 1), 'nilai' => $k.self::BARIS_KOMPONEN.':'.$k.$akhir, 'warna' => self::WARNA_TES[$t]];
            }
            $l->grafik('M5:W21', 'kolom', 'Persen dari target per komponen', 'A'.self::BARIS_KOMPONEN.':A'.$akhir, $seri,
                ['format' => '0%', 'acuan' => ['nama' => 'G'.(self::BARIS_KOMPONEN - 1), 'nilai' => 'G'.self::BARIS_KOMPONEN.':G'.$akhir]]);

            $ujung = self::geser('H', count($this->sesi) - 1);
            $l->grafik('M23:W'.($awalRm - 4), 'kolom', 'Rata-rata semua item, persen dari target', 'H'.(self::BARIS_RATA - 1).':'.$ujung.(self::BARIS_RATA - 1),
                [['nama' => 'A'.self::BARIS_RATA, 'nilai' => 'H'.self::BARIS_RATA.':'.$ujung.self::BARIS_RATA, 'warna' => self::WARNA_UTAMA]],
                ['format' => '0%', 'label' => true, 'acuan' => ['nama' => 'A'.(self::BARIS_RATA + 1), 'nilai' => 'H'.(self::BARIS_RATA + 1).':'.$ujung.(self::BARIS_RATA + 1)]]);
        }

        if ($tesSatuRm !== null) {
            $l->grafik('E'.($awalRm - 1).':W'.($akhirRm + 5), 'batang', 'Perkiraan 1RM (kg), Test '.($tesSatuRm + 1), "A{$awalRm}:A{$akhirRm}",
                [['nama' => 'C'.($awalRm - 1), 'nilai' => "C{$awalRm}:C{$akhirRm}", 'warna' => self::WARNA_UTAMA]], ['format' => '0.0', 'sumbu' => '0', 'label' => true]);
        }
    }

    // ------------------------------------------------------------------
    // Lembar Grafik Tim: tes terakhir, semua atlet
    // ------------------------------------------------------------------

    public function tim(XlsxLembar $l): void
    {
        $audit = $this->buku->lembar(Audit::LEMBAR);
        $rata = fn (int $n, int $t) => $audit->nilai(self::geser('GO', $t).(Audit::BARIS_AWAL + $n));
        $banyak = $this->atlet->count();

        // Test terakhir yang punya hasil, sama dengan pilihan bawaan laporan tim.
        $tes = null;
        for ($t = count($this->sesi) - 1; $t >= 0 && $tes === null; $t--) {
            for ($n = 0; $n < $banyak && $tes === null; $n++) {
                $tes = $rata($n, $t) === '' ? null : $t;
            }
        }

        $l->lebar('A', 5)->lebar('B', max(32, 14 + (int) $this->atlet->max(fn (Athlete $a) => mb_strlen($a->label))))->lebar('C', 11);
        foreach (range('D', 'K') as $k) {
            $l->lebar($k, 12);
        }
        $l->isi('A1', 'Grafik tim · '.Cabor::nama(Cabor::aktif()), ['tebal' => true, 'ukuran' => 16])->tinggi(1, 24);
        if ($tes === null) {
            $l->isi('A2', 'Belum ada hasil tes yang bisa dibandingkan dengan target.');

            return;
        }
        $l->isi('A2', 'Test '.($tes + 1).' = '.$this->sesi[$tes]->label.'. Angkanya persen dari target; 100% berarti tepat di target.');

        $urut = $this->atlet->values()->map(fn (Athlete $a, int $n) => ['atlet' => $a, 'rata' => $rata($n, $tes)])
            ->sort(fn ($x, $y) => [$y['rata'] !== '', $y['rata']] <=> [$x['rata'] !== '', $x['rata']] ?: strcmp($x['atlet']->code, $y['atlet']->code))->values();
        $terisi = $urut->filter(fn ($u) => $u['rata'] !== '')->count();
        if ($urut->contains(fn ($u) => $u['atlet']->gender === null)) {
            $l->isi('A3', '* Jenis kelamin belum diisi: persennya baru dari item yang target putra dan putrinya sama, jadi belum sebanding dengan atlet lain.', self::CATATAN);
        }

        $bawahGrafik = 5 + max(18, (int) ceil($terisi * 1.15) + 4);
        $kepala = $bawahGrafik + 2;
        $awal = $kepala + 1;
        $akhir = $kepala + $banyak;
        $kolomKomponen = array_combine(self::komponen(), array_slice(range('D', 'K'), 0, count(self::komponen())));

        $l->isi('A'.$kepala, 'No', self::KEPALA)->isi('B'.$kepala, 'Atlet (jumlah item yang dihitung)', self::KEPALA_KIRI)->isi('C'.$kepala, 'Rata-rata semua item', self::KEPALA)->tinggi($kepala, 45);
        foreach ($kolomKomponen as $komponen => $k) {
            $l->isi($k.$kepala, $komponen, self::KEPALA);
        }
        $kolomTes = self::geser('H', $tes);
        foreach ($urut as $i => ['atlet' => $a]) {
            $b = $awal + $i;
            $nama = $a->label.($a->gender === null ? ' *' : '');
            $jumlah = $kolomTes.self::BARIS_JUMLAH;
            $l->isi('A'.$b, $i + 1, self::SEL);
            $l->rumus('B'.$b, '="'.str_replace('"', '""', $nama).' ("&'.XlsxBuku::rujuk($this->nama[$a->id], $jumlah).'&" item)"', self::TEKS,
                $nama.' ('.$this->buku->lembar($this->nama[$a->id])->nilai($jumlah).' item)');
            $this->ambil($l, 'C'.$b, $this->nama[$a->id], $kolomTes.self::BARIS_RATA, self::PERSEN + ['tebal' => true]);
            foreach (array_values($kolomKomponen) as $j => $k) {
                $this->ambil($l, $k.$b, $this->nama[$a->id], $kolomTes.(self::BARIS_KOMPONEN + $j), self::PERSEN);
            }
        }
        $l->isi('A'.($akhir + 1), null, self::SEL)->isi('B'.($akhir + 1), 'Rata-rata tim', self::TEKS + ['tebal' => true]);
        $l->isi('A'.($akhir + 2), null, self::SEL)->isi('B'.($akhir + 2), 'Target', self::TEKS);
        $l->isi('A'.($akhir + 3), null, self::SEL)->isi('B'.($akhir + 3), 'Atlet yang punya hasil', self::TEKS);
        foreach (['C', ...array_values($kolomKomponen)] as $k) {
            $isi = array_filter(array_map(fn ($b) => $l->nilai($k.$b), range($awal, $akhir)), 'is_numeric');
            $l->rumus($k.($akhir + 1), "=IF(COUNT({$k}{$awal}:{$k}{$akhir})=0,\"\",AVERAGE({$k}{$awal}:{$k}{$akhir}))", self::PERSEN + ['tebal' => true],
                $isi === [] ? '' : array_sum($isi) / count($isi));
            $l->isi($k.($akhir + 2), 1, self::PERSEN);
            $l->rumus($k.($akhir + 3), "=COUNT({$k}{$awal}:{$k}{$akhir})", self::SEL, count($isi));
        }
        $l->skalaWarna("C{$awal}:K".($akhir + 1), titik: Audit::TITIK_PERSEN);

        $l->grafik('A5:D'.$bawahGrafik, 'batang', 'Rata-rata semua item per atlet, Test '.($tes + 1), 'B'.$awal.':B'.($awal + $terisi - 1),
            [['nama' => 'C'.$kepala, 'nilai' => 'C'.$awal.':C'.($awal + $terisi - 1), 'warna' => self::WARNA_UTAMA]], ['format' => '0%', 'label' => true]);
        $l->grafik('E5:K'.$bawahGrafik, 'kolom', 'Rata-rata tim per komponen, Test '.($tes + 1), "D{$kepala}:K{$kepala}",
            [['nama' => 'B'.($akhir + 1), 'nilai' => 'D'.($akhir + 1).':K'.($akhir + 1), 'warna' => self::WARNA_UTAMA]],
            ['format' => '0%', 'label' => true, 'acuan' => ['nama' => 'B'.($akhir + 2), 'nilai' => 'D'.($akhir + 2).':K'.($akhir + 2)]]);
        $l->cetakSatuHalaman();
    }

    /** Ambil satu sel dari lembar lain; sel kosong tetap kosong, bukan 0. */
    private function ambil(XlsxLembar $l, string $ref, string $lembar, string $sumber, array $gaya): void
    {
        $alamat = XlsxBuku::rujuk($lembar, $sumber);
        $l->rumus($ref, "=IF({$alamat}=\"\",\"\",{$alamat})", $gaya, $this->buku->lembar($lembar)->nilai($sumber) ?? '');
    }

    private static function geser(string $kolom, int $n): string
    {
        return XlsxBuku::kolom(XlsxBuku::indeksKolom($kolom) + $n);
    }
}
