# Benchmark, Heatmap Tim, Profil Atlet, dan Halaman Kekuatan — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Benchmark dari Excel klien dipakai untuk mewarnai tiga layar baru — heatmap ringkasan tim, radar dan asimetri di profil atlet, dan halaman kekuatan dengan pemilih %1RM serta peringkat.

**Architecture:** Empat kelas hitung murni tanpa Eloquent di `app/Support/Benchmark/` (`Persentase`, `Asimetri`, `Perubahan`, `Radar`), sejajar dengan `app/Support/Biomotor/Sparkline.php` yang sudah ada. Dua controller baru di `Dashboard/` memuat data dalam jumlah query tetap dan menyerahkan array siap-tampil ke Blade; satu kelas konteks (`KonteksSesi`) memegang sesi terpilih, filter, dan daftar atlet yang sudah disaring Policy, dipakai bersama kedua halaman. Profil atlet menumpang `AthleteDetailController` yang sudah ada.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, SQLite (test) / MySQL (lokal), Pest/PHPUnit, SVG tangan tanpa pustaka grafik.

**Spec:** `docs/superpowers/specs/2026-11-27-benchmark-heatmap-kekuatan-design.md`

## Global Constraints

- Gaya atribut Laravel 13: `#[Fillable([...])]`, `casts()` sebagai method. **Dilarang** `$fillable`, `$guarded = []`, `$request->all()`.
- CSP `script-src 'self'`: **dilarang atribut `on*=` di Blade.** Pendengar didelegasikan di `resources/js/app.js`. Dijaga `NoInlineHandlersTest`.
- Otorisasi ganda: Policy **dan** `authorize()`, supaya peran tanpa hak menerima **403, bukan 422**. Test 403 wajib mengirim badan permintaan yang **tidak sah**, supaya kebocoran muncul sebagai 422 dan terlihat.
- **Tanpa pustaka baru.** Tidak ada `composer require`, tidak ada `npm install`.
- PHP: `C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe`. PHP di PATH adalah 8.2 dan gagal.
- `npm run build` butuh Node 22 dari `/c/laragon/bin/nodejs/node-v22.22.2-win-x64`.
- Palet yang sudah ada: hijau `#4ADE9B`, merah `#FF6B6B`, aksen `#FF6B00`, teks `#F6EFE7`, redup `#A29485`, kartu `#0D0D0D`, latar `#000000`.
- Lantai layar 360 px tanpa geser ke samping; sasaran sentuh ≥ 44 px; masukan teks ≥ 16 px.
- **Warna selalu disertai kata atau angka** (anti-goal 5). Tidak ada sel yang hanya warna.
- Ambang **90%** dan **75%** (warna), **10%** (asimetri), **5%** (catatan) wajib ditandai di layar sebagai belum berujukan.
- Pembulatan **hanya saat tampil**; perhitungan tanpa pembulatan. Koma sebagai pemisah desimal lewat `number_format($v, $d, ',', '.')`.
- Nilai yang tidak ada **bukan nol**: selnya kosong dan ditandai (D-31).
- 492 test yang sudah ada harus tetap hijau. Test yang gagal karena perubahan ini **diperbaiki dengan memperkuat assertion-nya**, bukan dengan melonggarkannya.

## Review Focus

Lima hal yang disiratkan spec tapi tidak dilatih oleh test tugas mana pun kalau tidak ditambahkan. Tiap baris punya test di tugas yang memiliki kodenya.

1. **Benchmark nol atau negatif di basis data** (operator salah isi) → `%Perf` tidak dihitung, sel "belum ada acuan", bukan pembagian nol atau persen negatif. → Task 1.
2. **Nilai nol pada item "makin kecil makin baik"** (waktu 0 detik) → `benchmark / 0` → tidak dihitung. → Task 1.
3. **`?sesi=` berisi id yang tidak ada, string, atau negatif** → kembali ke sesi terakhir, bukan 500 atau layar kosong. → Task 2.
4. **Tidak ada satu atlet pun yang punya nilai di sesi terpilih** → kartu rerata tim menulis "belum ada data", bukan 0,0% atau pembagian nol. → Task 2.
5. **`?persen=` di luar daftar 50–95** (999, 0, `"abc"`) → kembali ke 70%, bukan beban karangan. → Task 5.

---

## File Structure

**Baru:**

| Berkas | Tanggung jawab |
| --- | --- |
| `app/Support/Benchmark/Persentase.php` | %Perf satu nilai, warna, ambang |
| `app/Support/Benchmark/Asimetri.php` | selisih kanan-kiri dan penandanya |
| `app/Support/Benchmark/Perubahan.php` | persen perubahan antar sesi dan katanya |
| `app/Support/Benchmark/Radar.php` | geometri radar (sudut, titik, skala) |
| `app/Support/Benchmark/KonteksSesi.php` | sesi terpilih, filter posisi/gender, daftar atlet tersaring Policy |
| `database/seeders/TestItemBenchmarkSeeder.php` | mengisi `target_l`/`target_p` yang masih null |
| `app/Http/Controllers/Dashboard/TeamSummaryController.php` | heatmap dan tiga kartu |
| `app/Http/Controllers/Dashboard/StrengthController.php` | beban %1RM dan peringkat |
| `resources/views/dasbor/ringkasan-tim.blade.php` | layar ringkasan tim |
| `resources/views/dasbor/kekuatan.blade.php` | layar kekuatan |
| `resources/views/dasbor/_penyaring.blade.php` | tiga penyaring, dipakai dua layar |
| `resources/views/atlet/_radar.blade.php` | radar di profil |
| `resources/views/atlet/_asimetri.blade.php` | batang kanan-kiri |
| `resources/views/atlet/_catatan.blade.php` | catatan otomatis |

**Diubah:** `routes/web.php`, `resources/views/layouts/app.blade.php`, `resources/css/app.css`, `app/Http/Controllers/AthleteDetailController.php`, `resources/views/atlet/detail.blade.php`, `database/seeders/DatabaseSeeder.php`, `database/seeders/TestItemSeeder.php`, `app/Models/TestItem.php` (docblock K-5 basi), `docs/desain-rilis-sempro.md` (catat K-5 dibalik).

---

## Task 1: Benchmark tersimpan dan %Performance bisa dihitung

**Files:**
- Create: `app/Support/Benchmark/Persentase.php`
- Create: `database/seeders/TestItemBenchmarkSeeder.php`
- Modify: `database/seeders/TestItemSeeder.php` (tanda tangan `int|null` → `float|null`)
- Modify: `database/seeders/DatabaseSeeder.php:48` (panggil seeder baru setelah `TestItemSeeder`)
- Modify: `app/Models/TestItem.php` (docblock `target_l`/`target_p` masih menulis "tidak ditampilkan (K-5)")
- Modify: `docs/desain-rilis-sempro.md:41` dan baris K-5 (catat dibalik oleh K-25, 27 Nov 2026)
- Test: `tests/Unit/Support/Benchmark/PersentaseTest.php`
- Test: `tests/Feature/Tests/TestItemBenchmarkSeederTest.php`

**Interfaces:**
- Consumes: `App\Models\TestItem` (`higher_is_better`, `target_l`, `target_p`, `name`).
- Produces:
  ```php
  final class Persentase {
      public const AMBANG_HIJAU = 90.0;
      public const AMBANG_KUNING = 75.0;
      public const SETARA = 100.0;

      /** Persen, 100 = tepat benchmark. null bila tidak bisa dihitung. */
      public static function banding(?float $nilai, ?float $benchmark, bool $tinggiBaik): ?float;

      /** @return 'hijau'|'kuning'|'merah' */
      public static function warna(float $persen): string;

      /** Benchmark untuk gender ini; null bila gender null dan L != P (D-36). */
      public static function benchmark(TestItem $item, ?string $gender): ?float;
  }
  ```

- [ ] **Step 1: Write the failing unit test** — `tests/Unit/Support/Benchmark/PersentaseTest.php`

```php
// Arah: persen besar SELALU berarti lebih baik (9.1).
test('tinggi baik memakai nilai dibagi benchmark', function () {
    expect(Persentase::banding(63.0, 70.0, true))->toBe(90.0);
});

test('rendah baik memakai benchmark dibagi nilai', function () {
    // Sprint 20 m: benchmark 2,8; 3,5 detik lebih lambat, jadi DI BAWAH 100%.
    expect(Persentase::banding(3.5, 2.8, false))->toBe(80.0);
});

test('atlet lebih lambat tidak pernah dapat persen lebih tinggi', function () {
    $cepat = Persentase::banding(2.99, 2.8, false);
    $lambat = Persentase::banding(3.87, 2.8, false);
    expect($cepat)->toBeGreaterThan($lambat);
});

// Review Focus 1 dan 2.
test('benchmark null nol atau negatif tidak dihitung', function (?float $b) {
    expect(Persentase::banding(50.0, $b, true))->toBeNull();
})->with([null, 0.0, -5.0]);

test('nilai nol pada item rendah baik tidak dihitung', function () {
    expect(Persentase::banding(0.0, 2.8, false))->toBeNull();
});

test('nilai null tidak dihitung', function () {
    expect(Persentase::banding(null, 70.0, true))->toBeNull();
});

test('warna memotong di sembilan puluh dan tujuh puluh lima', function (float $persen, string $warna) {
    expect(Persentase::warna($persen))->toBe($warna);
})->with([[90.0, 'hijau'], [89.99, 'kuning'], [75.0, 'kuning'], [74.99, 'merah'], [120.0, 'hijau']]);

// D-36.
test('benchmark memakai target gender yang sesuai', function () {
    $item = TestItem::factory()->make(['target_l' => 10, 'target_p' => 11]);
    expect(Persentase::benchmark($item, 'L'))->toBe(10.0);
    expect(Persentase::benchmark($item, 'P'))->toBe(11.0);
});

test('gender null tanpa acuan bila target putra dan putri berbeda', function () {
    $item = TestItem::factory()->make(['target_l' => 10, 'target_p' => 11]);
    expect(Persentase::benchmark($item, null))->toBeNull();
});

test('gender null memakai angka itu bila target putra dan putri sama', function () {
    $item = TestItem::factory()->make(['target_l' => 70, 'target_p' => 70]);
    expect(Persentase::benchmark($item, null))->toBe(70.0);
});
```

- [ ] **Step 2: Run it and confirm it fails**

Run: `C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe artisan test --filter=PersentaseTest`
Expected: FAIL, `Class "App\Support\Benchmark\Persentase" not found`.

- [ ] **Step 3: Implement `Persentase`** dengan tanda tangan di blok Interfaces.

`banding()` mengembalikan null bila `$nilai` atau `$benchmark` null, `$benchmark <= 0`, atau (`! $tinggiBaik` dan `$nilai <= 0`). Tanpa pembulatan — pembulatan hanya di Blade.

- [ ] **Step 4: Run it and confirm it passes**

- [ ] **Step 5: Write the failing seeder test** — `tests/Feature/Tests/TestItemBenchmarkSeederTest.php`

```php
// 8.1. Nilai persis dari docs/temuan-excel-klien.md.
test('mengisi benchmark sepuluh item dengan nilai dari excel', function () {
    $this->seed(TestItemSeeder::class);
    $this->seed(TestItemBenchmarkSeeder::class);

    $harapan = [
        'Sit and reach' => 28.0, '1 Leg Balance' => 60.0, 'Vertical jump' => 70.0,
        'Sprint 20 m' => 2.8, 'Push up 1 menit' => 60.0, 'Sit up 2 menit' => 105.0,
        '1 Leg Squat 1 menit' => 30.0, 'RAST 6 × 35 m' => 700.0,
        'Bleep test' => 55.0, 'Y-Shaped Test' => 2.0,
    ];

    foreach ($harapan as $nama => $nilai) {
        $item = TestItem::query()->where('name', $nama)->sole();
        expect((float) $item->target_l)->toBe($nilai)
            ->and((float) $item->target_p)->toBe($nilai);
    }
});

// 1 Leg Balance: Excel menulis 1 (menit), sistem menyimpan detik.
test('satu leg balance enam puluh bukan satu', function () {
    $this->seed(TestItemSeeder::class);
    $this->seed(TestItemBenchmarkSeeder::class);
    expect((float) TestItem::query()->where('name', '1 Leg Balance')->sole()->target_l)->toBe(60.0);
});

// D-26.
test('tujuh item satu rm tetap tanpa acuan', function () {
    $this->seed(TestItemSeeder::class);
    $this->seed(TestItemBenchmarkSeeder::class);
    expect(TestItem::query()->where('calc_type', 'epley')->whereNotNull('target_l')->count())->toBe(0);
});

// K-3: T Test sudah 10 dan 11, tidak boleh dijadikan sama.
test('t test tetap sepuluh dan sebelas', function () {
    $this->seed(TestItemSeeder::class);
    $this->seed(TestItemBenchmarkSeeder::class);
    $t = TestItem::query()->where('name', 'T Test')->sole();
    expect((float) $t->target_l)->toBe(10.0)->and((float) $t->target_p)->toBe(11.0);
});

// D-32.
test('tidak menimpa nilai yang sudah ada', function () {
    $this->seed(TestItemSeeder::class);
    TestItem::query()->where('name', 'Vertical jump')->update(['target_l' => 65, 'target_p' => 58]);
    $this->seed(TestItemBenchmarkSeeder::class);
    $v = TestItem::query()->where('name', 'Vertical jump')->sole();
    expect((float) $v->target_l)->toBe(65.0)->and((float) $v->target_p)->toBe(58.0);
});

test('idempoten', function () {
    $this->seed(TestItemSeeder::class);
    $this->seed(TestItemBenchmarkSeeder::class);
    $this->seed(TestItemBenchmarkSeeder::class);
    expect(TestItem::query()->where('name', 'Sit and reach')->count())->toBe(1);
});

// K-21 TIDAK dibalik. Y-Shaped diisi hanya untuk impor P7; sparkline tetap
// diskalakan terhadap rentang item itu sendiri, bukan terhadap benchmark.
test('mengisi benchmark tidak mengubah sparkline biomotor', function () {
    // Render /dasbor/biomotor sebelum dan sesudah seeder benchmark;
    // atribut points pada polyline harus identik.
});

test('mengisi satu kolom saja tetap melengkapi kolom pasangannya', function () {
    $this->seed(TestItemSeeder::class);
    TestItem::query()->where('name', 'Sit and reach')->update(['target_l' => 26, 'target_p' => null]);
    $this->seed(TestItemBenchmarkSeeder::class);
    $s = TestItem::query()->where('name', 'Sit and reach')->sole();
    expect((float) $s->target_l)->toBe(26.0)->and((float) $s->target_p)->toBe(28.0);
});
```

- [ ] **Step 6: Run it and confirm it fails**

- [ ] **Step 7: Implement `TestItemBenchmarkSeeder`**, lebarkan tanda tangan `TestItemSeeder::items()` ke `float|null`, panggil seeder baru dari `DatabaseSeeder` setelah `TestItemSeeder`, dan perbarui docblock `TestItem` serta `docs/desain-rilis-sempro.md`.

Seeder mencari baris berdasarkan `name` dan **hanya menulis kolom yang masih null**, per kolom — bukan per baris: satu baris yang `target_l`-nya terisi tapi `target_p`-nya null tetap dilengkapi.

- [ ] **Step 8: Run the whole suite**

Run: `C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe artisan test`
Expected: seluruh test hijau, termasuk 492 yang sudah ada.

- [ ] **Step 9: Commit**

```bash
git add app/Support/Benchmark database/seeders docs/desain-rilis-sempro.md app/Models/TestItem.php tests/Unit/Support/Benchmark tests/Feature/Tests/TestItemBenchmarkSeederTest.php
git commit -m "feat(benchmark): simpan benchmark Excel dan hitung %Performance"
```

---

## Task 2: Halaman ringkasan tim

**Files:**
- Create: `app/Support/Benchmark/KonteksSesi.php`
- Create: `app/Http/Controllers/Dashboard/TeamSummaryController.php`
- Create: `resources/views/dasbor/ringkasan-tim.blade.php`
- Create: `resources/views/dasbor/_penyaring.blade.php`
- Modify: `routes/web.php` (setelah rute `dasbor.biomotor`)
- Modify: `resources/views/layouts/app.blade.php:47-50` (butir nav baru, pola `@can` yang sama)
- Modify: `resources/css/app.css`
- Test: `tests/Feature/Dashboard/TeamSummaryTest.php`

**Interfaces:**
- Consumes: `Persentase::banding()`, `Persentase::warna()`, `Persentase::benchmark()` dari Task 1; `App\Support\Tests\Bmi::category()` dan `PresisiNilai::desimal()` yang sudah ada.
- Produces:
  ```php
  final class KonteksSesi {
      /** @param list<array{id:int,label:string,nomor:int}> $sesiTersedia
       *  @param list<Athlete> $atlet */
      public function __construct(
          public readonly ?int $sesiId,
          public readonly array $sesiTersedia,
          public readonly array $atlet,
          public readonly ?string $posisi,
          public readonly ?string $gender,
      ) {}

      /** Sesi terakhir bila ?sesi= tidak sah; atlet sudah tersaring Policy view. */
      public static function dariPermintaan(Request $request, User $pengguna): self;
  }
  ```
  Rute bernama `dasbor.ringkasan-tim` di `/dasbor/ringkasan-tim`.

- [ ] **Step 1: Write the failing feature test** — `tests/Feature/Dashboard/TeamSummaryTest.php`

Hak akses lebih dulu (§11, D-37):

```php
test('pelatih fisik dan pelatih teknik boleh membuka', function (Role $peran) {
    $this->actingAs(User::factory()->create(['role' => $peran]))
        ->get(route('dasbor.ringkasan-tim'))->assertOk();
})->with([Role::PelatihFisik, Role::PelatihTeknik]);

// CB-4. Badan tidak sah supaya kebocoran muncul sebagai 422.
test('manajemen dan atlet menerima 403', function (Role $peran) {
    $this->actingAs(User::factory()->create(['role' => $peran]))
        ->get(route('dasbor.ringkasan-tim', ['sesi' => 'bukan-angka', 'posisi' => 'x']))
        ->assertForbidden();
})->with([Role::Manajemen, Role::Atlet]);
```

Isi layar:

```php
// D-33: 13 kolom, 12 nilai dari 10 item plus BMI.
test('heatmap punya tiga belas kolom', function () { /* assertSee header Kanan dan Kiri untuk 1 Leg Balance dan 1 Leg Squat */ });

test('kartu rerata menyebut dua belas nilai dari sepuluh item', function () {
    // ... assertSee('12 nilai dari 10 item')
});

// D-35.
test('atlet yang tidak ikut sesi tetap punya baris bertanda belum diuji', function () { /* ... */ });

test('penyebut kartu hanya atlet yang punya nilai dan berbeda dari jumlah baris', function () { /* ... */ });

// D-34. Preseden K-11: warna atlet = sel terburuknya.
test('atlet dengan satu sel merah terhitung merah meski reratanya aman', function () { /* ... */ });

test('bmi tidak masuk ketiga kartu', function () { /* ... */ });

// D-41. Angka yang paling mudah salah.
test('bmi 23 85 hijau sama seperti layar antropometri', function () {
    // Bmi::category(23.85) === 'NORMAL'; heatmap harus hijau, bukan merah.
});

// D-33: tidak dirata-rata.
test('item bilateral tidak dirata-rata jadi satu sel', function () { /* kanan 90% dan kiri 60% tampil terpisah */ });

// Review Focus 3.
test('sesi tidak sah kembali ke sesi terakhir', function (string $sesi) {
    // ?sesi=999999, ?sesi=abc, ?sesi=-1 → 200, label sesi terakhir tampil
})->with(['999999', 'abc', '-1']);

// Review Focus 4.
test('tanpa satu nilai pun kartu menulis belum ada data', function () { /* assertSee('belum ada data'), assertDontSee('0,0%') */ });

// Filter mengubah kartu, bukan tabel saja (D-35).
test('filter posisi mengubah angka kartu', function () { /* ... */ });

test('atlet yang tidak boleh dilihat tidak pernah masuk html', function () { /* ... */ });

// §12.
test('jumlah query tetap berapa pun data', function () { /* assertSame($dasar, $hitung($besar)) */ });

// Anti-goal 5.
test('tiap sel punya teks bukan hanya warna', function () { /* ... */ });

// D-30.
test('menandai ambang belum berujukan', function () { /* assertSee('belum berujukan') */ });

// D-26.
test('menyebut tujuh item 1RM belum ada acuan', function () { /* ... */ });

// D-28.
test('menandai bahwa acuan tidak dipisah putra dan putri', function () { /* ... */ });

// D-36 di layar, bukan hanya di kelas hitungnya.
test('atlet tanpa gender dapat belum ada acuan di kolom t test', function () {
    // gender null; kolom T Test abu-abu dan tidak masuk rerata atlet itu
});
```

- [ ] **Step 2: Run it and confirm it fails** (rute belum ada → 404)

- [ ] **Step 3: Implement `KonteksSesi`** dengan tanda tangan di blok Interfaces.

`?sesi=` divalidasi terhadap daftar id yang ada; apa pun yang tidak cocok jatuh ke sesi terakhir menurut `test_date` lalu `id`. `?posisi=` dan `?gender=` divalidasi terhadap `Athlete::POSITIONS` dan `['L','P']`; nilai lain diabaikan (dianggap "semua"). Daftar atlet disaring **di query** dengan hak dari `AthletePolicy::view`, bukan di Blade.

- [ ] **Step 4: Implement `TeamSummaryController`** sebagai controller satu aksi (`__invoke(Request $request): View`), `authorize('viewTeam', TestResult::class)` sebagai baris pertama sebelum satu baris data pun dimuat.

Jumlah query tetap: item (1), sesi (1), atlet (1), hasil tes sesi itu (1), antropometri sesi itu (1).

- [ ] **Step 5: Implement `ringkasan-tim.blade.php` dan `_penyaring.blade.php`**, tata letak di spec §10.1. Penyaring adalah `<form method="get">` dengan `<select>` dan satu tombol kirim — **tanpa JavaScript**, supaya CSP aman dan pilihan bisa ditautkan.

- [ ] **Step 6: Add CSS and the nav item**; di bawah 768 px tabel jadi satu kartu per atlet dengan 13 titik warna bernama.

- [ ] **Step 7: Run the whole suite**

- [ ] **Step 8: Build assets and check the real screen at 1440 px and 360 px**

Run: `PATH="/c/laragon/bin/nodejs/node-v22.22.2-win-x64:$PATH" npm run build`
Expected: build sukses; layar tidak punya gulungan mendatar di 360 px.

- [ ] **Step 9: Commit**

```bash
git add app/Support/Benchmark/KonteksSesi.php app/Http/Controllers/Dashboard/TeamSummaryController.php resources routes/web.php tests/Feature/Dashboard/TeamSummaryTest.php
git commit -m "feat(dasbor): halaman ringkasan tim dengan heatmap benchmark"
```

---

## Task 3: Radar di profil atlet

**Files:**
- Create: `app/Support/Benchmark/Radar.php`
- Create: `resources/views/atlet/_radar.blade.php`
- Modify: `app/Http/Controllers/AthleteDetailController.php` (method `radar()`, dipanggil dari `__invoke`)
- Modify: `resources/views/atlet/detail.blade.php:182` (sebelum bagian "Hasil tes")
- Modify: `resources/css/app.css`
- Test: `tests/Unit/Support/Benchmark/RadarTest.php`
- Test: `tests/Feature/Dashboard/AthleteDetailTest.php` (tambah, jangan ubah yang ada)

**Interfaces:**
- Consumes: `Persentase` dari Task 1.
- Produces:
  ```php
  final class Radar {
      public const LEBAR = 320;
      public const TINGGI = 320;
      public const SKALA_MAKS = 120.0;

      /** Titik pada sumbu ke-$indeks dari $jumlah; persen 100 = cincin benchmark. */
      public static function titik(int $indeks, int $jumlah, float $persen): array; // ['x'=>float,'y'=>float]

      /** Sudut sumbu dalam radian, sumbu pertama lurus ke atas. */
      public static function sudut(int $indeks, int $jumlah): float;

      /** @param list<float|null> $persen null memutus poligon (D-31)
       *  @return list<string> tiap ruas "x,y x,y ..." */
      public static function ruas(array $persen): array;
  }
  ```
  `AthleteDetailController::radar()` mengembalikan `['sumbu' => list<array{nama:string,satuan:string,persen:?float,persenTim:?float}>, 'sesi' => ?string, 'bolehTim' => bool]`.

- [ ] **Step 1: Write the failing unit test** — `tests/Unit/Support/Benchmark/RadarTest.php`

```php
test('sumbu pertama lurus ke atas', function () {
    $t = Radar::titik(0, 12, 100.0);
    expect($t['x'])->toBe(Radar::LEBAR / 2.0)
        ->and($t['y'])->toBeLessThan(Radar::TINGGI / 2.0);
});

test('persen nol jatuh di pusat', function () {
    $t = Radar::titik(3, 12, 0.0);
    expect(round($t['x'], 1))->toBe(round(Radar::LEBAR / 2.0, 1))
        ->and(round($t['y'], 1))->toBe(round(Radar::TINGGI / 2.0, 1));
});

test('persen di atas benchmark lebih jauh dari pusat daripada tepat benchmark', function () { /* 110% vs 100% */ });

test('persen di atas skala maksimum dijepit', function () {
    expect(Radar::titik(0, 12, 500.0))->toEqual(Radar::titik(0, 12, Radar::SKALA_MAKS));
});

// D-31.
test('sumbu tanpa nilai memutus poligon', function () {
    expect(Radar::ruas([90.0, null, 80.0]))->toHaveCount(0);
    expect(Radar::ruas([90.0, 85.0, null, 80.0, 75.0]))->toHaveCount(2);
});
```

- [ ] **Step 2: Run it and confirm it fails**

- [ ] **Step 3: Implement `Radar`** dengan tanda tangan di blok Interfaces.

- [ ] **Step 4: Run it and confirm it passes**

- [ ] **Step 5: Write the failing feature test** — tambahan di `AthleteDetailTest.php`

```php
// D-33: dua belas sumbu, tanpa BMI.
test('radar punya dua belas sumbu dan tidak memuat bmi', function () { /* ... */ });

// D-38, yang paling penting di tugas ini.
test('pelatih melihat tiga garis termasuk rerata tim', function () { /* ... */ });

test('atlet di profilnya sendiri tidak melihat rerata tim', function () {
    // assertDontSee('rerata tim') DAN tidak ada polyline data-garis="tim"
});

test('teks pembaca layar hanya menyebut garis yang digambar', function () {
    // Pada layar atlet, <title> tidak boleh menyebut rerata tim.
});

// D-40.
test('radar memakai sesi terakhir yang atlet itu punya nilainya dan menyebut namanya', function () { /* ... */ });

test('atlet tanpa hasil tes sama sekali tidak menampilkan radar', function () { /* assertDontSee, bukan radar kosong */ });

// §12: pagar yang sudah ada tidak boleh longgar.
test('jumlah query tetap setelah radar', function () { /* naikkan plafon dengan komentar penyebabnya; JANGAN ubah assertSame konstansi */ });
```

- [ ] **Step 6: Run it and confirm it fails**

- [ ] **Step 7: Implement `AthleteDetailController::radar()` dan `_radar.blade.php`**

`bolehTim` = `! $pengguna->role->isAtlet()`. Rerata tim per sumbu dihitung dari seluruh atlet aktif yang punya nilai di sesi itu, jumlahnya ditulis di layar. `<title>` SVG dibangun dari garis yang benar-benar digambar.

- [ ] **Step 8: Run the whole suite**

- [ ] **Step 9: Commit**

```bash
git add app/Support/Benchmark/Radar.php app/Http/Controllers/AthleteDetailController.php resources tests
git commit -m "feat(atlet): radar profil terhadap benchmark dan rerata tim"
```

---

## Task 4: Asimetri kanan-kiri dan catatan otomatis

**Files:**
- Create: `app/Support/Benchmark/Asimetri.php`
- Create: `app/Support/Benchmark/Perubahan.php`
- Create: `resources/views/atlet/_asimetri.blade.php`
- Create: `resources/views/atlet/_catatan.blade.php`
- Modify: `app/Http/Controllers/AthleteDetailController.php` (method `asimetri()` dan `catatan()`)
- Modify: `resources/views/atlet/detail.blade.php`
- Modify: `resources/css/app.css`
- Test: `tests/Unit/Support/Benchmark/AsimetriTest.php`
- Test: `tests/Unit/Support/Benchmark/PerubahanTest.php`
- Test: `tests/Feature/Dashboard/AthleteDetailTest.php`

**Interfaces:**
- Produces:
  ```php
  final class Asimetri {
      public const AMBANG = 10.0;
      /** |kanan − kiri| ÷ maks(kanan,kiri) × 100. null bila satu sisi hilang. */
      public static function persen(?float $kanan, ?float $kiri): ?float;
      public static function ditandai(?float $persen): bool;
  }

  final class Perubahan {
      public const AMBANG = 5.0;
      public const MAKS_CATATAN = 5;
      /** (baru − lama) ÷ lama × 100. null bila lama nol atau salah satu null. */
      public static function persen(?float $lama, ?float $baru): ?float;
      /** Untuk mengurutkan dan mewarnai. @return 'membaik'|'memburuk' */
      public static function arah(float $persen, bool $tinggiBaik): string;

      /**
       * Kalimat catatan. Dua kosakata, karena dua pekerjaan berbeda:
       * - item "makin tinggi makin baik" memakai gerak angkanya — "turun"/"naik",
       *   karena di sana arah angka dan arah mutu sama;
       * - item "makin kecil makin baik" memakai mutunya — "membaik"/"memburuk",
       *   karena "naik 12%" pada Sprint akan terbaca sebagai kabar baik padahal
       *   atletnya melambat.
       * Persen selalu ditulis sebagai nilai mutlak; katanya yang membawa arah.
       */
      public static function teks(string $item, float $persen, bool $tinggiBaik, string $sesiLama): string;
  }
  ```

- [ ] **Step 1: Write the failing unit tests**

```php
// AsimetriTest
test('pembagi adalah sisi yang lebih besar', function () {
    expect(Asimetri::persen(100.0, 90.0))->toBe(10.0)
        ->and(Asimetri::persen(90.0, 100.0))->toBe(10.0); // simetris
});

test('satu sisi hilang tidak dihitung', function () {
    expect(Asimetri::persen(100.0, null))->toBeNull();
});

test('ditandai pada sepuluh persen tepat', function () {
    expect(Asimetri::ditandai(10.0))->toBeTrue()
        ->and(Asimetri::ditandai(9.99))->toBeFalse()
        ->and(Asimetri::ditandai(null))->toBeFalse();
});

test('kedua sisi nol tidak dihitung', function () {
    expect(Asimetri::persen(0.0, 0.0))->toBeNull();
});

// PerubahanTest
test('arah ikut item bukan tanda angka', function () {
    // Sprint: waktu MENGECIL berarti MEMBAIK.
    expect(Perubahan::arah(-8.0, false))->toBe('membaik')
        ->and(Perubahan::arah(-8.0, true))->toBe('memburuk');
});

test('nilai lama nol tidak menghasilkan catatan', function () {
    expect(Perubahan::persen(0.0, 50.0))->toBeNull();
});

test('teks item tinggi baik memakai gerak angkanya', function () {
    expect(Perubahan::teks('Vertical jump', -12.0, true, 'Tes 2'))
        ->toBe('Vertical jump turun 12% dari Tes 2');
    expect(Perubahan::teks('Vertical jump', 9.0, true, 'Tes 2'))
        ->toBe('Vertical jump naik 9% dari Tes 2');
});

test('teks item rendah baik memakai mutunya bukan gerak angkanya', function () {
    // Waktu mengecil berarti lebih cepat. "naik" akan terbaca sebagai kabar baik.
    expect(Perubahan::teks('Sprint 20 m', -6.0, false, 'Tes 3'))
        ->toBe('Sprint 20 m membaik 6% dari Tes 3');
    expect(Perubahan::teks('Sprint 20 m', 6.0, false, 'Tes 3'))
        ->toBe('Sprint 20 m memburuk 6% dari Tes 3');
});
```

- [ ] **Step 2: Run them and confirm they fail**

- [ ] **Step 3: Implement `Asimetri` dan `Perubahan`**

- [ ] **Step 4: Run them and confirm they pass**

- [ ] **Step 5: Write the failing feature test** — tambahan di `AthleteDetailTest.php`

```php
// 9.8: tiga item bilateral.
test('menampilkan batang kanan kiri tiga item bilateral', function () { /* ... */ });

test('menandai asimetri sepuluh persen atau lebih', function () { /* ... */ });

test('satu sisi saja menggambar batang tanpa penanda', function () { /* ... */ });

// D-40.
test('catatan membandingkan dua sesi terakhir yang atlet itu punya nilainya', function () {
    // Atlet melewatkan sesi terakhir untuk satu item: catatan memakai dua sesi
    // terakhir YANG IA PUNYA, bukan dua sesi terakhir menurut kalender.
});

test('catatan paling banyak lima dan yang memburuk lebih dulu', function () { /* ... */ });

test('perubahan di bawah lima persen tidak jadi catatan', function () { /* ... */ });

test('catatan tidak pernah membandingkan antar item', function () { /* ... */ });

// D-30.
test('menandai ambang asimetri dan catatan belum berujukan', function () { /* ... */ });

test('jumlah query tetap setelah asimetri dan catatan', function () { /* ... */ });
```

- [ ] **Step 6: Run it and confirm it fails**

- [ ] **Step 7: Implement `asimetri()`, `catatan()`, dan kedua partial**

- [ ] **Step 8: Run the whole suite, then build assets**

- [ ] **Step 9: Commit**

```bash
git add app/Support/Benchmark app/Http/Controllers/AthleteDetailController.php resources tests
git commit -m "feat(atlet): penanda asimetri kanan-kiri dan catatan otomatis"
```

---

## Task 5: Halaman kekuatan — kekuatan relatif dan pemilih %1RM

**Files:**
- Create: `app/Http/Controllers/Dashboard/StrengthController.php`
- Create: `resources/views/dasbor/kekuatan.blade.php`
- Modify: `routes/web.php`
- Modify: `resources/views/layouts/app.blade.php`
- Modify: `resources/css/app.css`
- Test: `tests/Feature/Dashboard/StrengthTest.php`

**Interfaces:**
- Consumes: `KonteksSesi::dariPermintaan()` dari Task 2; `_penyaring.blade.php` dari Task 2.
- Produces: rute bernama `dasbor.kekuatan` di `/dasbor/kekuatan`. Konstanta `StrengthController::PERSEN = [95, 90, 85, 80, 75, 70, 65, 60, 55, 50]` dan `PERSEN_BAWAAN = 70`, dipakai juga oleh Task 6.

- [ ] **Step 1: Write the failing feature test** — `tests/Feature/Dashboard/StrengthTest.php`

```php
// D-37, pola sama dengan Task 2.
test('pelatih fisik dan pelatih teknik boleh membuka', function (Role $peran) { /* assertOk */ })
    ->with([Role::PelatihFisik, Role::PelatihTeknik]);

test('manajemen dan atlet menerima 403', function (Role $peran) {
    // ?persen=999&sesi=abc — badan tidak sah, supaya kebocoran muncul sebagai 422
})->with([Role::Manajemen, Role::Atlet]);

// D-27, keterangan WAJIB, dan di atas.
test('memuat keterangan bahwa sebagian angka 1rm adalah turunan persentase', function () { /* ... */ });

// 9.5.
test('kekuatan relatif memakai berat sesi itu', function () {
    // 1RM 110 kg, berat 60,5 kg pada sesi itu → 1,82
});

test('berat sesi lain tidak pernah dipakai', function () {
    // berat ada di Tes 1 tapi tidak di Tes 2 → Tes 2 tidak dihitung, ditandai
});

// D-39.
test('atlet tanpa berat sesi itu tetap muncul di tabel beban', function () {
    // beban = 1RM × persen, berat tidak relevan
});

// 9.7.
test('beban adalah satu rm dikali persen', function () {
    // 1RM 110 pada 70% → 77,0
});

test('persen bawaan tujuh puluh', function () { /* ... */ });

// Review Focus 5.
test('persen tidak sah kembali ke tujuh puluh', function (string $persen) {
    // ?persen=999, ?persen=0, ?persen=abc, ?persen=72 (tidak di daftar)
})->with(['999', '0', 'abc', '72']);

test('pilihan persen bisa ditautkan dan tanpa javascript', function () {
    // form method=get; tidak ada atribut on*=
});

// 9.7: tanpa pembulatan ke kelipatan piringan.
test('beban tidak dibulatkan ke kelipatan dua setengah kilogram', function () {
    // 1RM 103,2 pada 70% → 72,2 bukan 72,5
});

test('tujuh gerakan dan leg extension dua sisi', function () { /* ... */ });

test('atlet yang tidak boleh dilihat tidak pernah masuk html', function () { /* ... */ });

test('jumlah query tetap berapa pun data', function () { /* ... */ });
```

- [ ] **Step 2: Run it and confirm it fails**

- [ ] **Step 3: Implement `StrengthController`**, satu aksi, `authorize('viewTeam', TestResult::class)` sebagai baris pertama, memakai `KonteksSesi`.

- [ ] **Step 4: Implement `kekuatan.blade.php`** — tata letak di spec §10.3, keterangan D-27 **di atas tabel**. Di bawah 768 px tabel beban jadi satu kartu per atlet.

- [ ] **Step 5: Add CSS and the nav item**

- [ ] **Step 6: Run the whole suite, then build assets and check 1440 px and 360 px**

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Dashboard/StrengthController.php resources routes/web.php tests/Feature/Dashboard/StrengthTest.php
git commit -m "feat(dasbor): halaman kekuatan dengan kekuatan relatif dan pemilih %1RM"
```

---

## Task 6: Peringkat per gerakan dan per posisi

**Files:**
- Modify: `app/Http/Controllers/Dashboard/StrengthController.php` (method `peringkat()` dan `peringkatPosisi()`)
- Modify: `resources/views/dasbor/kekuatan.blade.php`
- Modify: `resources/css/app.css`
- Test: `tests/Feature/Dashboard/StrengthTest.php`

**Interfaces:**
- Consumes: segalanya dari Task 5. Tanpa query tambahan: peringkat dihitung dari baris yang sudah dimuat.

- [ ] **Step 1: Write the failing feature test** — tambahan di `StrengthTest.php`

```php
// 9.6.
test('diurutkan atas kekuatan relatif dengan nilai mentah di sebelahnya', function () { /* ... */ });

test('nilai sama berbagi peringkat dan berikutnya melompat', function () {
    // dua atlet 1,74 → 1, 2, 2, 4
});

// D-39, dua angka yang masuk naskah.
test('atlet tanpa berat sesi itu tidak diperingkat dan tidak masuk n', function () {
    // muncul di bawah baris berperingkat dengan alasannya; n tidak menghitungnya
});

test('menulis n pada tiap tabel peringkat', function () { /* ... */ });

// 9.6.
test('peringkat per posisi dihitung di dalam posisi', function () {
    // Atlet peringkat 5 keseluruhan bisa peringkat 1 di posisinya
});

test('atlet tanpa posisi masuk keranjang tanpa posisi', function () { /* ... */ });

// Non-goal: tidak ada peringkat gabungan.
test('tidak ada peringkat gabungan lintas gerakan', function () {
    // assertDontSee('%Overall'); assertDontSee('peringkat keseluruhan')
});

test('filter posisi tidak mengubah peringkat di dalam posisi lain', function () { /* ... */ });

test('jumlah query tetap setelah peringkat', function () { /* ... */ });
```

- [ ] **Step 2: Run it and confirm it fails**

- [ ] **Step 3: Implement `peringkat()` dan `peringkatPosisi()`**

Peringkat "melompat" adalah peringkat kompetisi standar: posisi berikutnya setelah dua seri di peringkat 2 adalah 4.

- [ ] **Step 4: Run the whole suite, then build assets**

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Dashboard/StrengthController.php resources tests/Feature/Dashboard/StrengthTest.php
git commit -m "feat(dasbor): peringkat kekuatan per gerakan dan per posisi"
```

---

## Setelah seluruh tugas selesai

1. Jalankan seluruh suite sekali lagi dan catat jumlah test dan assertion.
2. Pasang ulang data demo, lalu buka kelima layar sungguhan — bukan hanya test — di 1440 px dan 360 px. Data demo dipasak ke tanggal seed dan hanya bertahan sehari.
3. Catat di `docs/keputusan-developer-rilis-sempro.md`: K-25 sampai K-27 dan D-33 sampai D-41, berikut sembilan butir daftar tunggu klien dari spec §14.
