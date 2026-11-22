# Rencana Implementasi Rilis Sempro AMS Sepaktakraw

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Empat modul monitoring berjalan utuh dari input sampai dasbor — readiness harian, training load, antropometri, dan tes fisik 17 item — supaya Ka Naufal bisa mendemokan seluruh siklus di sempro akhir November 2026.

**Architecture:** Laravel 13 monolit, Blade server-rendered, tanpa SPA. Tiap rumus hidup di satu kelas perhitungan murni yang diuji terpisah dari HTTP. Nilai turunan disimpan sebagai snapshot di baris datanya, bukan dihitung saat dibaca, supaya angka yang pernah dilihat pelatih bisa ditampilkan ulang persis. Otorisasi lewat Policy per model, dipanggil di controller dan di FormRequest.

**Tech Stack:** Laravel 13.43, PHP 8.3.30 (biner Laragon), SQLite (dev dan test), Tailwind 4 lewat Vite 8, PHPUnit 12.5. Grafik digambar sebagai SVG inline, tanpa pustaka grafik.

**Spec:** `docs/desain-rilis-sempro.md`

## Global Constraints

Berlaku untuk setiap tugas, tidak diulang di masing-masing.

- PHP dijalankan lewat `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe`, Node lewat `C:\laragon\bin\nodejs\node-v22.22.2-win-x64`. PHP di PATH adalah 8.2.12 dan akan fatal error.
- Tanpa paket runtime baru. `composer require` dan `npm install <paket>` butuh izin Aulia lebih dulu.
- CSP memakai `script-src 'self'`. **Tidak boleh ada atribut `on*=` di Blade mana pun** — dijaga `tests/Feature/Security/NoInlineHandlersTest.php`. Interaksi memakai atribut `data-*` plus listener di `resources/js/app.js`.
- Timezone aplikasi `Asia/Jakarta`. Semua tanggal harian memakai hari WIB.
- Tidak ada nama asli atlet di kode, seeder, test, maupun pesan commit. Identitas hanya kode `A01` sampai `A24`.
- Otorisasi dipanggil di Policy **dan** di `authorize()` FormRequest. Peran tak berhak menerima **403**, bukan 422.
- Model memakai `#[Fillable([...])]` eksplisit. Dilarang `$guarded = []` dan `$request->all()`.
- Tabel **data** menggulir di dalam kartunya (`.sp-kartu.sp-gulung`). Tabel **isian** menumpuk jadi blok di layar sempit (`.sp-isian-baris`), tidak pernah menggulir ke samping.
- Sasaran sentuh minimal 44px, isian `font-size: 16px`. Token dan kelas komponen dari `docs/DESIGN.md`.
- Keluhan dan catatan keluhan tidak pernah masuk log, jejak audit, atau respons untuk peran selain pelatih fisik dan atlet pemiliknya.
- Tiap tugas diakhiri satu commit.

## Review Focus

Lima kelas masukan yang tersirat di spec tapi tidak dipegang tugas mana pun. Tiap baris sudah ditambahkan sebagai test di tugas pemiliknya.

1. **σ₇ = 0 pada monotony.** Atlet dengan beban identik tujuh hari berturut-turut membuat monotony jadi pembagian nol. Spec memberi lantai simpangan baku untuk readiness (K-10) tapi diam soal training load. → Tugas 10.
2. **Entri readiness ganda di hari yang sama.** Kunci unik menjaga basis data, tapi pengguna harus melihat pesan yang bisa dipahami, bukan halaman 500. → Tugas 5.
3. **Waktu sprint RAST nol, kosong, atau negatif.** Rumus `berat × 35² / t³` meledak di nol dan menghasilkan daya negatif di nilai negatif. → Tugas 14.
4. **Pengisian tepat lewat tengah malam WIB.** `entry_date` harus hari WIB, bukan hari UTC. Timezone sudah benar; yang belum diuji adalah baris entrinya. → Tugas 5.
5. **Atlet nonaktif di dasbor dan rerata tim.** Atlet yang dinonaktifkan tidak boleh ikut dihitung dalam rerata tim maupun muncul di daftar Hari Ini. → Tugas 17.

---

## File Structure

| Berkas | Tanggung jawab |
| --- | --- |
| `app/Enums/ReadinessStatus.php` | Empat status warna |
| `app/Enums/Attendance.php` | hadir, sakit, izin, alfa |
| `app/Enums/CalcType.php` | single, bilateral, rast, bleep, epley |
| `app/Models/{ReadinessEntry,ReadinessAnswer,RuleVersion}.php` | Entri harian dan riwayat aturan |
| `app/Models/{TrainingSession,SessionParticipation}.php` | Sesi latihan dan kehadiran |
| `app/Models/{TestSession,Anthropometric,TestItem,TestResult}.php` | Sesi tes, antropometri, master item, hasil |
| `app/Support/Readiness/ReadinessScorer.php` | Skor, baseline, z, dua status. Murni, tanpa HTTP |
| `app/Support/Load/LoadCalculator.php` | Beban, monotony, strain, ACWR. Murni |
| `app/Support/Tests/Calculators/*.php` | Lima kalkulator tipe hitung. Murni |
| `app/Http/Controllers/Readiness*.php` | Form atlet, isi atas nama atlet, riwayat |
| `app/Http/Controllers/{TrainingSession,TestSession,Anthropometric,TestResult}Controller.php` | Layar input tiap modul |
| `app/Http/Controllers/Dashboard/{Today,Biomotor,Management}Controller.php` | Tiga dasbor |
| `app/Http/Resources/{ReadinessEntry,ReadinessStatus}Resource.php` | Pemisahan kolom keluhan |
| `app/Policies/*.php` | Satu Policy per model |
| `app/Observers/AnthropometricObserver.php` | Hitung ulang RAST saat berat masuk |
| `app/Console/Commands/{ReadinessRecompute,VerifyExcelFormulas}.php` | Hitung ulang dan verifikasi lokal |
| `database/seeders/{TestItemSeeder,DemoDataSeeder}.php` | 18 item tes, data contoh 4 minggu |

---

## Tugas

### Tugas 1: Tabel readiness dan riwayat aturan

**Files:**
- Create: `app/Enums/ReadinessStatus.php`, `database/migrations/*_create_readiness_entries_tables.php`, `app/Models/ReadinessEntry.php`, `app/Models/ReadinessAnswer.php`, `app/Models/RuleVersion.php`, `database/factories/ReadinessEntryFactory.php`
- Test: `tests/Feature/Readiness/ReadinessSchemaTest.php`

**Interfaces:**
- Consumes: `App\Models\Athlete`, `App\Models\ReadinessQuestionnaire`, `App\Models\Setting` (sudah ada)
- Produces: enum `ReadinessStatus` dengan case `Hijau`, `Kuning`, `Merah`, `BelumAdaBaseline` dan method `label(): string`; `ReadinessEntry` dengan relasi `athlete()`, `questionnaire()`, `answers()`, `filledBy()`; `RuleVersion::current(): self`

- [ ] **Step 1: Tulis test yang gagal**

`ReadinessSchemaTest`:
- `test_entri_unik_per_atlet_per_tanggal` — simpan dua entri atlet sama tanggal sama, harapkan `QueryException`
- `test_status_dan_status_tanpa_keluhan_dua_kolom_terpisah` — assert `Schema::hasColumn('readiness_entries', 'status')` dan `'status_tanpa_keluhan'` keduanya true
- `test_rule_version_menyimpan_snapshot_ambang` — `RuleVersion::create(['version' => 1, 'settings' => ['readiness.z_red' => -1.5]])`, baca ulang, assert `$v->settings['readiness.z_red'] === -1.5`

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Readiness/ReadinessSchemaTest.php`
Expected: FAIL, tabel belum ada

- [ ] **Step 3: Buat enum, migrasi, model, factory**

Kolom persis seperti bagian 8 spec. `status` dan `status_tanpa_keluhan` di-cast ke `ReadinessStatus`. `rule_versions.settings` di-cast `array`. `side` tidak relevan di sini.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): tabel entri readiness dan riwayat aturan`

---

### Tugas 2: Skor readiness dari jawaban

**Files:**
- Create: `app/Support/Readiness/ReadinessScorer.php`
- Test: `tests/Unit/Readiness/ScoreTest.php`

**Interfaces:**
- Produces: `ReadinessScorer::score(Collection $answers): float` — `$answers` berisi pasangan `ReadinessQuestion` dan nilai int

- [ ] **Step 1: Tulis test yang gagal**

`ScoreTest`:
- `test_semua_pertanyaan_arah_normal` — tiga pertanyaan skala 1–5 `higher_is_better = true`, jawaban 4, 4, 5 → `4.33`
- `test_pertanyaan_arah_terbalik_dibalik_dulu` — satu pertanyaan skala 1–5 `higher_is_better = false`, jawaban 2 → skor `4.0` (karena `(5+1)-2`)
- `test_campuran_arah` — jawaban 4 (normal) dan 2 (terbalik) → `4.0`
- `test_skala_selain_satu_sampai_lima` — skala 0–10 `higher_is_better = false`, jawaban 3 → `7.0`

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi `score()`**

Normalisasi tiap jawaban lewat `ReadinessQuestion::normalise(int $value): int` yang sudah ada, lalu rerata. Bulatkan dua desimal.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): hitung skor readiness dengan normalisasi arah`

---

### Tugas 3: Baseline 28 hari dan z-score

**Files:**
- Modify: `app/Support/Readiness/ReadinessScorer.php`
- Test: `tests/Unit/Readiness/BaselineTest.php`

**Interfaces:**
- Produces: `ReadinessScorer::baseline(Athlete $athlete, int $questionnaireId, CarbonInterface $date): array` mengembalikan `['mean' => ?float, 'sd' => ?float, 'n' => int]`; `ReadinessScorer::zScore(float $score, array $baseline): ?float`

- [ ] **Step 1: Tulis test yang gagal**

`BaselineTest`:
- `test_jendela_tidak_memasukkan_hari_ini` — 20 entri skor 4.0 sampai kemarin, lalu entri hari ini skor 1.0; `baseline()` untuk hari ini mengembalikan `mean` 4.0, bukan 3.85
- `test_jendela_berhenti_di_28_hari` — entri hari ke-29 ke belakang tidak ikut; `n` maksimal 28
- `test_di_bawah_14_entri_mengembalikan_n_apa_adanya_dan_z_null` — 9 entri → `n` 9, `zScore()` mengembalikan `null`
- `test_lantai_simpangan_baku` — 20 entri dengan skor identik 4.0, skor hari ini 3.0 → `sd` dipakai 0.1, `z` = `-10.0`, berhingga
- `test_entri_versi_kuesioner_lain_tidak_ikut` — 20 entri pada questionnaire 1 dan 20 pada questionnaire 2; baseline untuk questionnaire 2 hanya memakai miliknya

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi `baseline()` dan `zScore()`**

Jendela `[D−28, D−1]` inklusif, difilter `questionnaire_id`. Minimal entri dan lantai sd dibaca dari `Setting::get('readiness.baseline_min_entries')` dan `'readiness.sd_floor'`.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): baseline 28 hari dan z-score dengan lantai simpangan baku`

---

### Tugas 4: Dua status warna

**Files:**
- Modify: `app/Support/Readiness/ReadinessScorer.php`
- Test: `tests/Unit/Readiness/StatusTest.php`

**Interfaces:**
- Produces: `ReadinessScorer::statuses(?float $z, Collection $answers, bool $complaint, bool $complaintNote): array` mengembalikan `['lengkap' => ReadinessStatus, 'tanpa_keluhan' => ReadinessStatus]`

- [ ] **Step 1: Tulis test yang gagal**

`StatusTest`:
- `test_z_di_atas_minus_satu_hijau` — z `-0.3` → keduanya `Hijau`
- `test_z_antara_minus_satu_dan_minus_satu_setengah_kuning` — z `-1.2` → keduanya `Kuning`
- `test_z_di_bawah_minus_satu_setengah_merah` — z `-1.6` → keduanya `Merah`
- `test_z_null_belum_ada_baseline` — z `null` → keduanya `BelumAdaBaseline`
- `test_pertanyaan_di_nilai_terendah_memerahkan` — z `-0.1` tapi satu jawaban tepat `scale_min` → keduanya `Merah`
- `test_keluhan_hanya_mengubah_status_lengkap` — z `-0.1`, tanpa jawaban rendah, `complaint = true` dengan catatan → `lengkap` `Merah`, `tanpa_keluhan` `Hijau`
- `test_keluhan_tanpa_catatan_kuning_di_status_lengkap` — `complaint = true`, catatan kosong → `lengkap` `Kuning`, `tanpa_keluhan` `Hijau`
- `test_terburuk_dari_tiga_sinyal_yang_menang` — z `-1.2` (kuning) dan jawaban di `scale_min` (merah) → `Merah`

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi `statuses()`**

Ambang dibaca dari `Setting`. Urutan buruk: `BelumAdaBaseline` berdiri sendiri; selain itu Merah > Kuning > Hijau. `tanpa_keluhan` dihitung dari dua sinyal saja.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): dua status warna, lengkap dan tanpa sinyal keluhan`

---

### Tugas 5: Atlet mengisi readiness harian

**Files:**
- Create: `app/Http/Controllers/ReadinessController.php`, `app/Http/Requests/StoreReadinessRequest.php`, `app/Policies/ReadinessEntryPolicy.php`, `resources/views/readiness/form.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Readiness/EntryTest.php`

**Interfaces:**
- Consumes: `ReadinessScorer` dari Tugas 2–4
- Produces: rute `GET /readiness`, `POST /readiness`; `ReadinessEntryPolicy::{create,view,viewAny,createOnBehalf}`

- [ ] **Step 1: Tulis test yang gagal**

`EntryTest`:
- `test_atlet_melihat_form_hari_ini` — 200, memuat teks tiap pertanyaan versi aktif
- `test_atlet_menyimpan_entri_dan_nilai_turunan_ikut_tersimpan` — POST jawaban valid → `readiness_entries` punya `score`, `status`, `status_tanpa_keluhan`, `rule_version`, dan `filled_by_self = true`
- `test_mengisi_dua_kali_di_hari_yang_sama_ditolak_dengan_pesan` — POST kedua → redirect balik dengan error pada `entry_date`, bukan 500, dan jumlah baris tetap 1 *(Review Focus 2)*
- `test_tanggal_entri_memakai_hari_wib` — `Carbon::setTestNow('2026-11-30 23:00 UTC')`, POST → `entry_date` tersimpan `2026-12-01` *(Review Focus 4)*
- `test_jawaban_di_luar_skala_ditolak` — nilai 9 pada skala 1–5 → error validasi
- `test_peran_lain_tidak_bisa_mengisi_untuk_dirinya` — pelatih teknik POST → 403
- `test_kuesioner_terkunci_tetap_bisa_diisi` — versi `locked_at` terisi → 200, karena terkunci berarti beku, bukan mati
- `test_layar_menandai_ambang_masih_sementara` — selama `Setting::get('readiness.ambang_berujukan')` masih `false`, halaman readiness memuat penanda bahwa ambang warna belum berujukan; saat disetel `true`, penandanya hilang (K-14)

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi controller, request, policy, view, rute**

Form satu layar, pil skala sebagai `input[type=radio]` + `label`, sasaran sentuh 44px. Kuesioner yang dipakai adalah `ReadinessQuestionnaire::active()`. Nilai turunan dihitung di controller lewat `ReadinessScorer` lalu disimpan bersama barisnya. Tambahkan kunci `readiness.ambang_berujukan` (boolean, default `false`) ke `ReadinessSettingsSeeder`; penanda di layar tampil selama kunci itu `false`.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): form readiness harian untuk atlet`

---

### Tugas 6: Pelatih fisik mengisi atas nama atlet

**Files:**
- Create: `app/Http/Controllers/ReadinessOnBehalfController.php`
- Modify: `app/Policies/ReadinessEntryPolicy.php`, `routes/web.php`
- Test: `tests/Feature/Readiness/OnBehalfTest.php`

**Interfaces:**
- Produces: rute `POST /readiness/atlet/{athlete}`

- [ ] **Step 1: Tulis test yang gagal**

`OnBehalfTest`:
- `test_pelatih_fisik_mengisi_untuk_atlet` — entri tersimpan dengan `filled_by_user_id` = id pelatih dan `filled_by_self = false`
- `test_pengisian_atas_nama_tercatat_di_audit_log` — satu baris `audit_logs` dengan action `readiness.diisi_atas_nama`, dan `context` **tidak memuat** kunci `complaint` maupun `complaint_note`
- `test_peran_lain_ditolak` — pelatih teknik, manajemen, dan atlet lain → 403 masing-masing
- `test_atlet_tidak_bisa_mengisi_untuk_atlet_lain` — 403

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi**

Otorisasi di `authorize()` FormRequest supaya peran tak berhak menerima 403 sebelum validasi.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): pelatih fisik mengisi readiness atas nama atlet`

---

### Tugas 7: Dua Resource dan endpoint JSON per peran

**Files:**
- Create: `app/Http/Resources/ReadinessEntryResource.php`, `app/Http/Resources/ReadinessStatusResource.php`, `app/Http/Controllers/Api/ReadinessSeriesController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Readiness/ComplaintLeakTest.php`

**Interfaces:**
- Produces: rute `GET /api/readiness/atlet/{athlete}/series` dengan `throttle:60,1`

- [ ] **Step 1: Tulis test yang gagal**

`ComplaintLeakTest`:
- `test_pelatih_fisik_menerima_keluhan` — JSON memuat `complaint` dan `complaint_note`
- `test_pelatih_teknik_tidak_menerima_keluhan` — `assertJsonMissingPath('data.0.complaint')`, `assertJsonMissingPath('data.0.complaint_note')`, dan isi respons tidak memuat teks catatan yang diseed
- `test_pelatih_teknik_menerima_status_tanpa_keluhan` — nilai `status` di JSON sama dengan kolom `status_tanpa_keluhan`, bukan `status`
- `test_atlet_hanya_menerima_miliknya` — atlet A membuka seri atlet B → 403
- `test_manajemen_tidak_bisa_membuka_seri_per_atlet` — 403

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi**

Controller memilih kelas Resource berdasarkan Policy, bukan `if` peran. `ReadinessStatusResource` hanya memuat `entry_date`, `score`, `z_score`, dan `status` yang diisi dari `status_tanpa_keluhan`.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): pisahkan Resource keluhan dan endpoint seri readiness`

---

### Tugas 8: Perintah hitung ulang readiness

**Files:**
- Create: `app/Console/Commands/ReadinessRecompute.php`
- Test: `tests/Feature/Readiness/RecomputeTest.php`

**Interfaces:**
- Produces: `php artisan readiness:recompute --from= --to= [--dry-run]`

- [ ] **Step 1: Tulis test yang gagal**

`RecomputeTest`:
- `test_dry_run_tidak_mengubah_apa_pun` — ubah ambang, jalankan `--dry-run`, status lama tetap
- `test_hitung_ulang_menaikkan_rule_version` — setelah dijalankan, baris tersentuh punya `rule_version` lebih besar dan ada baris `rule_versions` baru berisi ambang saat itu
- `test_hanya_rentang_tanggal_yang_diminta` — entri di luar `--from`/`--to` tidak berubah
- `test_tercatat_di_audit_log` — satu baris action `readiness.hitung_ulang` dengan jumlah baris di `context`

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi**

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p4): perintah hitung ulang readiness dengan versi aturan`

---

### Tugas 9: Tabel sesi latihan dan kehadiran

**Files:**
- Create: `app/Enums/Attendance.php`, `database/migrations/*_create_training_tables.php`, `app/Models/TrainingSession.php`, `app/Models/SessionParticipation.php`, factory keduanya
- Test: `tests/Feature/Load/TrainingSchemaTest.php`

**Interfaces:**
- Produces: enum `Attendance` case `Hadir`, `Sakit`, `Izin`, `Alfa` dengan `countsAsPresent(): bool`; `SessionParticipation` dengan relasi `session()`, `athlete()`

- [ ] **Step 1: Tulis test yang gagal**

`TrainingSchemaTest`:
- `test_satu_baris_per_atlet_per_sesi` — duplikat → `QueryException`
- `test_rpe_boleh_kosong_untuk_yang_tidak_hadir` — simpan `Attendance::Sakit` dengan `rpe` null → tersimpan
- `test_hanya_hadir_yang_dihitung_hadir` — `Attendance::Hadir->countsAsPresent()` true, tiga lainnya false

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Buat enum, migrasi, model, factory**
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p5): tabel sesi latihan dan kehadiran`

---

### Tugas 10: Perhitungan beban latihan

**Files:**
- Create: `app/Support/Load/LoadCalculator.php`
- Test: `tests/Unit/Load/LoadCalculatorTest.php`

**Interfaces:**
- Produces: `LoadCalculator::sessionLoad(int $durationMin, int $rpe): int`; `::dailyLoads(Athlete $athlete, CarbonInterface $from, CarbonInterface $to): array` berisi satu nilai per hari kalender; `::monotony(array $dailyLoads): ?float`; `::strain(array $dailyLoads): ?float`; `::acwr(Athlete $athlete, CarbonInterface $date): ?float`

- [ ] **Step 1: Tulis test yang gagal**

`LoadCalculatorTest`:
- `test_beban_sesi` — 90 menit × RPE 7 → `630`
- `test_hari_tanpa_sesi_dihitung_nol` — 3 hari berlatih dan 4 hari libur dalam 7 hari → `dailyLoads()` mengembalikan 7 nilai, empat di antaranya 0
- `test_sakit_izin_alfa_dihitung_nol` — atlet hadir di sesi tapi berstatus `Sakit` → beban harinya 0
- `test_dua_sesi_sehari_dijumlahkan` — dua sesi 630 dan 400 di tanggal sama → satu nilai 1030
- `test_monotony_memakai_simpangan_baku_populasi` — beban `[600,600,600,0,0,0,0]` → rerata `257.14`, σ populasi `296.92`, monotony `0.87`
- `test_monotony_saat_simpangan_baku_nol` — beban identik tujuh hari `[500,...]` → `monotony()` mengembalikan `null`, bukan pembagian nol *(Review Focus 1)*
- `test_strain` — total mingguan × monotony
- `test_acwr_null_sebelum_28_hari` — hanya 20 hari data → `null`
- `test_acwr_rerata_harian_tujuh_banding_dua_puluh_delapan` — data 28 hari → nilai yang dihitung tangan di test

- [ ] **Step 2: Jalankan, pastikan gagal**

- [ ] **Step 3: Implementasi**

σ memakai pembagi n. `monotony()` mengembalikan `null` saat σ nol; pemanggil menampilkan "tidak terdefinisi", bukan angka. Keputusan ini melengkapi spec bagian 9 dan dicatat di sana.

- [ ] **Step 4: Jalankan, pastikan lulus**

- [ ] **Step 5: Commit** — `feat(p5): perhitungan beban, monotony, strain, dan ACWR`

---

### Tugas 11: Layar sesi latihan

**Files:**
- Create: `app/Http/Controllers/TrainingSessionController.php`, `app/Http/Requests/StoreTrainingSessionRequest.php`, `app/Policies/TrainingSessionPolicy.php`, `resources/views/latihan/{index,create,show}.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Load/TrainingSessionTest.php`

**Interfaces:**
- Consumes: `LoadCalculator` dari Tugas 10
- Produces: rute resource `/latihan`

- [ ] **Step 1: Tulis test yang gagal**

`TrainingSessionTest`:
- `test_pelatih_fisik_membuat_sesi_dengan_kehadiran` — satu POST menyimpan sesi dan 24 baris partisipasi
- `test_beban_tersimpan_untuk_yang_hadir` — `load_au` terisi `durasi × rpe`
- `test_rpe_tidak_disimpan_untuk_yang_tidak_hadir` — `load_au` dan `rpe` null untuk `Sakit`
- `test_atlet_hanya_bisa_mengisi_rpe_miliknya` — atlet PUT RPE atlet lain → 403
- `test_pelatih_teknik_hanya_melihat` — GET 200, POST 403
- `test_manajemen_tidak_bisa_membuka_daftar_sesi` — 403

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Tabel kehadiran adalah tabel isian: di layar sempit tiap atlet jadi satu blok, tidak menggulir ke samping.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p5): layar sesi latihan, kehadiran, dan RPE`

---

### Tugas 12: Sesi tes dan antropometri

**Files:**
- Create: `database/migrations/*_create_test_sessions_and_anthropometrics.php`, `app/Models/TestSession.php`, `app/Models/Anthropometric.php`, `app/Support/Tests/Bmi.php`, `app/Http/Controllers/AnthropometricController.php`, `app/Policies/{TestSession,Anthropometric}Policy.php`, view terkait
- Test: `tests/Unit/Tests/BmiTest.php`, `tests/Feature/Tests/AnthropometricTest.php`

**Interfaces:**
- Produces: `Bmi::value(float $weightKg, int $heightCm): float`; `Bmi::category(float $bmi): string` mengembalikan `RENDAH`, `NORMAL`, atau `TINGGI`

- [ ] **Step 1: Tulis test yang gagal**

`BmiTest`:
- `test_bmi_cocok_dengan_excel` — 67.8 kg, 170 cm → `23.46`
- `test_kategori_rendah` — 18.6 → `RENDAH`
- `test_kategori_normal_di_batas` — 18.7 dan 23.8 keduanya → `NORMAL`
- `test_kategori_tinggi` — 23.9 → `TINGGI`

`AnthropometricTest`:
- `test_pelatih_fisik_menyimpan_tinggi_dan_berat` — `bmi` ikut tersimpan
- `test_satu_baris_per_atlet_per_sesi_tes` — duplikat ditolak
- `test_atlet_hanya_melihat_miliknya` — 403 untuk atlet lain

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p2): sesi tes, antropometri, dan BMI`

---

### Tugas 13: Master item tes

**Files:**
- Create: `app/Enums/CalcType.php`, `database/migrations/*_create_test_items_and_results.php`, `app/Models/TestItem.php`, `app/Models/TestResult.php`, `database/factories/TestItemFactory.php`, `database/factories/TestResultFactory.php`, `database/seeders/TestItemSeeder.php`
- Test: `tests/Feature/Tests/TestItemSeederTest.php`

**Interfaces:**
- Produces: enum `CalcType` case `Single`, `Bilateral`, `Rast`, `Bleep`, `Epley` dengan `isBilateral(): bool`; `TestItem::active()` scope

- [ ] **Step 1: Tulis test yang gagal**

`TestItemSeederTest`:
- `test_tujuh_belas_item_aktif` — setelah seed, `TestItem::where('is_active', true)->count()` = 17
- `test_y_shaped_ada_tapi_nonaktif` — satu baris `Y-Shaped Test` dengan `is_active = false`
- `test_kelima_tipe_hitung_terpakai` — `pluck('calc_type')->unique()` memuat kelima nilai enum
- `test_t_test_punya_target_putra_dan_putri` — `target_l` 10, `target_p` 11
- `test_sprint_dan_t_test_arahnya_rendah_lebih_baik` — `higher_is_better` false
- `test_side_default_string_kosong_mencegah_baris_ganda` — dua `TestResult` item non-bilateral dengan sesi dan atlet sama → `QueryException` *(kunci unik tidak akan menangkap ini kalau `side` memakai NULL)*

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Daftar 18 baris persis dari spec bagian 8.1. `side` kolom string `default ''`.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p3): master 17 item tes dan tabel hasil`

---

### Tugas 14: Lima kalkulator tipe hitung

**Files:**
- Create: `app/Support/Tests/Calculators/{SingleCalculator,BilateralCalculator,RastCalculator,BleepCalculator,EpleyCalculator}.php`, `app/Support/Tests/CalculatorFactory.php`
- Test: `tests/Unit/Tests/CalculatorTest.php`

**Interfaces:**
- Produces: antarmuka `Calculator` dengan `compute(array $inputs, ?float $bodyWeightKg): array` mengembalikan `['value' => ?float, 'extra' => array]`; `CalculatorFactory::for(CalcType $type): Calculator`

- [ ] **Step 1: Tulis test yang gagal**

`CalculatorTest`:
- `test_single_meneruskan_angkanya` — input `['value' => 29]` → value `29.0`
- `test_bilateral_meneruskan_per_sisi` — dipanggil per baris sisi, value sama dengan inputnya
- `test_rast_cocok_dengan_excel` — berat 67.8, waktu `[5.11, 5.94, 5.38, 6.01, 6.02, 5.87]` → `value` rerata daya, `extra` memuat `max`, `min`, `fatigue_index`, dan enam daya per sprint; nilai harapan dihitung tangan di test
- `test_rast_tanpa_berat_mengembalikan_null` — `bodyWeightKg` null → `value` null, `extra` memuat `alasan => 'berat_belum_diisi'`
- `test_rast_menolak_waktu_nol_atau_negatif` — salah satu waktu 0 → `value` null, `extra.alasan` `'waktu_tidak_sah'`; sama untuk nilai negatif *(Review Focus 3)*
- `test_bleep_cocok_dengan_excel` — level 8, shuttle 6 → VO2max `41.86` (dihitung tangan: `3.46 × (8 + 6/(8×0.4325 + 7.0048)) + 12.2`)
- `test_bleep_menolak_level_nol` — `value` null
- `test_epley_cocok_dengan_excel` — beban 80, repetisi 2 → `85.33`
- `test_epley_satu_repetisi_sama_dengan_bebannya` — beban 80, repetisi 1 → `82.66`

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Rumus persis dari spec bagian 9. Tiap kalkulator murni: tidak menyentuh basis data.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p3): lima kalkulator tipe hitung tes fisik`

---

### Tugas 15: Layar input tes fisik dan hitung ulang RAST

**Files:**
- Create: `app/Http/Controllers/TestResultController.php`, `app/Http/Requests/StoreTestResultRequest.php`, `app/Observers/AnthropometricObserver.php`, view terkait
- Modify: `app/Providers/AppServiceProvider.php`, `routes/web.php`
- Test: `tests/Feature/Tests/TestResultTest.php`

**Interfaces:**
- Consumes: `CalculatorFactory` dari Tugas 14
- Produces: rute `/tes/{testSession}/atlet/{athlete}`

- [ ] **Step 1: Tulis test yang gagal**

`TestResultTest`:
- `test_menyimpan_hasil_menghitung_nilai_turunan` — POST enam waktu RAST dengan berat sudah ada → `value` dan `extra` terisi
- `test_rast_tertunda_saat_berat_belum_ada` — POST tanpa antropometri → `value` null, baris tetap tersimpan
- `test_berat_masuk_belakangan_memicu_hitung_ulang` — simpan RAST tanpa berat, lalu simpan `Anthropometric` sesi itu → baris RAST `value` terisi tanpa menyentuh layar tes
- `test_hitung_ulang_tercatat_di_audit_log` — action `tes.rast_dihitung_ulang`
- `test_layar_menandai_baris_tertunda` — GET layar input memuat teks penanda saat ada baris `value` null berjenis rast
- `test_item_bilateral_menyimpan_dua_baris` — satu POST → dua baris `side` `kanan` dan `kiri`
- `test_pelatih_teknik_tidak_bisa_menyimpan` — 403

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Observer didaftarkan di `AppServiceProvider::boot()`. Form input adalah tabel isian: menumpuk di layar sempit.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p3): input hasil tes dan hitung ulang RAST saat berat masuk`

---

### Tugas 16: Verifikasi rumus terhadap Excel asli

**Files:**
- Create: `app/Console/Commands/VerifyExcelFormulas.php`
- Test: `tests/Feature/Tests/VerifyCommandTest.php`

**Interfaces:**
- Produces: `php artisan tes:verifikasi-excel {path}`

- [ ] **Step 1: Tulis test yang gagal**

`VerifyCommandTest`:
- `test_berhenti_rapi_kalau_berkas_tidak_ada` — keluar dengan kode 1 dan pesan, bukan exception
- `test_tidak_menyimpan_apa_pun` — jalankan dengan berkas CSV contoh buatan, assert tidak ada baris baru di tabel mana pun
- `test_melaporkan_lulus_dan_gagal_per_item` — berkas contoh dengan satu nilai sengaja salah → keluaran memuat jumlah lulus dan gagal

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Membaca CSV format panjang dari `database/data/` yang sudah di-gitignore. Hanya mencetak; tidak menulis ke basis data. Berkas contoh untuk test dibuat di `tests/fixtures/` dengan angka buatan.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p3): perintah verifikasi rumus terhadap data Excel lokal`

---

### Tugas 17: Dasbor Hari Ini

**Files:**
- Create: `app/Http/Controllers/Dashboard/TodayController.php`, `resources/views/dasbor/hari-ini.blade.php`
- Test: `tests/Feature/Dashboard/TodayTest.php`

**Interfaces:**
- Consumes: `ReadinessScorer` (Tugas 2–4) dan `LoadCalculator::dailyLoads()` (Tugas 10) untuk kolom beban 7 hari
- Produces: rute `GET /dasbor` (nama `dasbor.hari-ini`)

- [ ] **Step 1: Tulis test yang gagal**

`TodayTest`:
- `test_urutan_merah_kuning_belum_isi_hijau` — seed empat atlet masing-masing satu status, assert urutan kode di respons
- `test_belum_ada_baseline_tampil_abu_bukan_hijau` — atlet dengan 9 entri → respons memuat teks `Belum ada baseline` dan tidak menandainya hijau
- `test_atlet_nonaktif_tidak_muncul_dan_tidak_ikut_hitungan` — atlet `is_active = false` dengan entri hari ini → tidak ada di daftar, dan jumlah hijau tidak menghitungnya *(Review Focus 5)*
- `test_pelatih_teknik_tidak_melihat_kolom_keluhan` — respons tidak memuat teks catatan keluhan yang diseed
- `test_pelatih_teknik_melihat_status_tanpa_keluhan` — atlet yang `status` Merah tapi `status_tanpa_keluhan` Hijau tampil hijau bagi pelatih teknik
- `test_atlet_tidak_bisa_membuka_dasbor_tim` — 403

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p6): dasbor Hari Ini dengan urutan status`

---

### Tugas 18: Dasbor Biomotor

**Files:**
- Create: `app/Http/Controllers/Dashboard/BiomotorController.php`, `resources/views/dasbor/biomotor.blade.php`
- Test: `tests/Feature/Dashboard/BiomotorTest.php`

**Interfaces:**
- Produces: rute `GET /dasbor/biomotor`

- [ ] **Step 1: Tulis test yang gagal**

`BiomotorTest`:
- `test_rerata_tim_per_item` — tiga atlet dengan nilai vertical jump 68, 70, 72 → kartu memuat `70`
- `test_arah_perubahan_memakai_kata_bukan_hanya_warna` — sprint turun dari 3.30 ke 3.27 → respons memuat `membaik`; vertical jump turun → memuat `memburuk`
- `test_atlet_nonaktif_tidak_ikut_rerata` — sama seperti Tugas 17
- `test_item_baru_satu_sesi_tidak_dibandingkan` — T Test hanya ada di sesi terakhir → memuat `baru satu sesi`, tanpa chip perubahan
- `test_tidak_ada_peringkat_di_mana_pun` — respons tidak memuat teks `Peringkat` maupun `%Performance`
- `test_rerata_per_posisi_mencantumkan_jumlah_orang` — baris Tekong memuat `3`

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Sparkline SVG inline, satu per item, diskalakan terhadap rentang item itu sendiri lintas sesi. Untuk item `higher_is_better = false`, pemetaan tinggi batang dibalik.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p6): dasbor biomotor tim tanpa skor gabungan`

---

### Tugas 19: Detail atlet

**Files:**
- Create: `app/Http/Controllers/AthleteDetailController.php`, `resources/views/atlet/detail.blade.php`
- Test: `tests/Feature/Dashboard/AthleteDetailTest.php`

**Interfaces:**
- Consumes: `ReadinessScorer`, `LoadCalculator`, hasil tes dari Tugas 15
- Produces: rute `GET /atlet/{athlete}/detail`

- [ ] **Step 1: Tulis test yang gagal**

`AthleteDetailTest`:
- `test_grafik_readiness_empat_belas_hari` — respons memuat 14 elemen `<rect>` dan garis baseline
- `test_grafik_tes_satu_item_satu_grafik` — dua item berbeda satuan menghasilkan dua `<svg>` terpisah, bukan satu
- `test_item_bilateral_digambar_dua_garis` — 1 Leg Balance muncul sebagai dua seri, kanan dan kiri, tidak dirata-rata
- `test_atlet_hanya_bisa_membuka_miliknya` — atlet A membuka detail atlet B → 403
- `test_pelatih_teknik_tidak_melihat_catatan_keluhan` — respons tidak memuat teks catatan yang diseed
- `test_pelatih_fisik_melihat_catatan_keluhan` — memuat teksnya

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Grafik SVG inline dengan `role="img"` dan `aria-label` yang menyebut angkanya, supaya terbaca pembaca layar.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p6): halaman detail atlet dengan grafik readiness dan tes`

---

### Tugas 20: Ringkasan manajemen

**Files:**
- Create: `app/Http/Controllers/Dashboard/ManagementController.php`, `resources/views/dasbor/manajemen.blade.php`
- Test: `tests/Feature/Dashboard/ManagementTest.php`

**Interfaces:**
- Produces: rute `GET /ringkasan`

- [ ] **Step 1: Tulis test yang gagal**

`ManagementTest`:
- `test_manajemen_melihat_hitungan_tim` — respons memuat jumlah per status
- `test_tidak_ada_kode_atlet_di_respons` — tidak memuat satu pun kode `A01` sampai `A24`
- `test_rerata_per_posisi_dengan_jumlah_orang` — memuat `Tekong` dan `3`
- `test_peran_lain_selain_manajemen_dan_pelatih_fisik_ditolak` — atlet dan pelatih teknik → 403
- `test_manajemen_tetap_403_di_master_atlet` — regresi CB-4 dari P1

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat(p6): ringkasan manajemen tanpa data per individu`

---

### Tugas 21: Data contoh untuk demo

**Files:**
- Create: `database/seeders/DemoDataSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/DemoSeederTest.php`

**Interfaces:**
- Produces: `php artisan db:seed --class=DemoDataSeeder`

- [ ] **Step 1: Tulis test yang gagal**

`DemoSeederTest`:
- `test_dua_puluh_delapan_hari_entri_readiness` — 20 atlet punya 28 entri
- `test_dua_atlet_sengaja_belum_punya_baseline` — tepat dua atlet dengan 9 entri dan status `BelumAdaBaseline`
- `test_dua_atlet_belum_mengisi_hari_ini` — tepat dua atlet tanpa entri tanggal hari ini
- `test_lima_sesi_tes_dengan_hasil` — 21 atlet punya hasil di sesi terakhir
- `test_satu_atlet_rast_tertunda` — tepat satu baris rast `value` null karena berat sengaja kosong
- `test_tidak_ada_nama_asli` — setiap `users` yang `athlete_id`-nya terisi punya `name` cocok `/^A\d{2}$/`, dan setiap `athletes.code` cocok pola yang sama
- `test_acwr_belum_cukup_data` — kurang dari 28 hari sesi latihan

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**

Angka dibuat masuk akal secara keolahragaan dengan `fake()`, bukan disalin dari atlet sungguhan. Seeder menolak jalan di produksi, mengikuti pola `DatabaseSeeder` yang ada.

- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: data contoh empat minggu untuk demo sempro`

---

## Pemetaan tugas ke jadwal

| Hari | Tanggal | Tugas |
| --- | --- | --- |
| 2–3 | 23–24 Nov | 1 sampai 8 |
| 4 | 25 Nov | 9 sampai 11 |
| 5–6 | 26–27 Nov | 12 sampai 16 |
| 7 | 28 Nov | 17 sampai 20 |
| 8 | 29 Nov | 21, uji alur, latihan demo |
| 9 | 30 Nov | Cadangan |

Katup bila 26 November meleset: kurangi jumlah baris di `TestItemSeeder` (Tugas 13), bukan jumlah kalkulator (Tugas 14). Tujuh item 1RM adalah yang paling murah dipangkas karena kelima tipe hitung tetap terwakili tanpa mereka.
