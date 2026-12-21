# Akses per Cabor dan Peran Pengelola: Rencana Kerja

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tiap pelatih terkunci pada satu cabor dan hanya melihat atau mengubah data cabor itu. Peran baru Pengelola melihat semua cabor, membuat akun pelatih, dan memegang pengaturan global.

**Architecture:** Cabor pelatih disimpan di `users.sport`. `Cabor::aktif()`, satu titik yang sudah dibaca semua layar tim, mengembalikan cabor akun untuk pelatih. Setiap aksi pada satu data bercabor diperiksa lewat `User::bolehAksesCabor()` di policy atau controller. Tes sapu bersih rute memastikan tidak ada jalan yang lolos.

**Tech Stack:** Laravel 13, PHP 8.3 (Laragon), PHPUnit 12, SQLite, Blade.

**Spec:** `docs/superpowers/specs/2026-12-20-akses-per-cabor-design.md`

## Global Constraints

- Tes dijalankan dengan `/c/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php artisan test`. Seluruh tes lama tetap lulus, kecuali tes yang memang berubah aturannya (disebut di Task 5).
- Kunci cabor yang sudah dipakai tidak diganti: `sepak_takraw`, `pencak_silat`, `bulu_tangkis`.
- Repo publik: tidak ada nama atau data asli atlet di kode, seeder, atau tes. Data contoh memakai kode atlet dan email `@pplm.test`.
- `role`, `athlete_id`, `must_change_password`, dan kolom baru `sport` di `users` TIDAK fillable. Diisi dari server.
- Commit dilakukan user sendiri di VS Code (sedang belajar git). Kerjakan di branch `akses-per-cabor`. Setiap langkah commit berarti: berhenti, beri tahu user file yang berubah dan pesan commit yang disarankan.
- Gaya tulisan Indonesia tanpa tanda pisah panjang.

## Review Focus

1. Pelatih membuka alamat langsung data cabor lain (atlet, sesi latihan, sesi tes, fase, pertandingan): harus 403. Dijaga Task 6.
2. Pelatih mengirim formulir dengan `sport` cabor lain (fase, pertandingan, atlet baru, item target): server memakai cabor akunnya atau menolak, tidak menuruti isian. Dijaga Task 3 dan Task 4.
3. Pelatih yang akunnya belum punya cabor (data lama yang lolos migrasi): diperlakukan tanpa akses ke data bercabor mana pun, bukan "semua cabor". Dijaga Task 1.
4. Pengelola mengubah cabor seorang pelatih saat pelatih itu sedang login: permintaan berikutnya pelatih langsung memakai cabor baru, karena cabor dibaca dari akun, bukan dari sesi. Dijaga Task 2.
5. Kiriman Google Sheets dari sesi tes hanya memuat atlet cabor sesi itu. Dijaga Task 4.

---

### Task 1: Peran Pengelola, cabor di akun, daftar cabor

**Files:**
- Modify: `app/Enums/Role.php`, `app/Models/User.php`, `database/factories/UserFactory.php`, `config/cabor.php`
- Create: `database/migrations/2026_12_20_000001_add_sport_to_users.php`
- Test: `tests/Unit/AksesCaborTest.php`

**Interfaces:**
- Produces: `Role::Pengelola` (`'pengelola'`, label `Pengelola`); `Role::isPelatih(): bool` (fisik atau teknik); `Role::mengelolaSistem(): bool` (hanya Pengelola); `User::bolehAksesCabor(?string $sport): bool`; kolom `users.sport` nullable string; `UserFactory::cabor(?string $sport)`.

- [ ] **Step 1: Tulis tes gagal** `tests/Unit/AksesCaborTest.php` (pakai `RefreshDatabase`):
  - `test_pengelola_memenuhi_hak_pelatih_fisik`: `Role::Pengelola->managesAthletes()`, `viewsAthleteRoster()`, `viewsSquadSummary()`, `mengelolaSistem()` semuanya true; `Role::PelatihFisik->mengelolaSistem()` false.
  - `test_pelatih_hanya_boleh_cabornya`: pelatih fisik `sport='taekwondo'`: `bolehAksesCabor('taekwondo')` true, `bolehAksesCabor('panahan')` false, `bolehAksesCabor(null)` false.
  - `test_pelatih_tanpa_cabor_tidak_boleh_apa_pun`: pelatih teknik `sport=null`: `bolehAksesCabor('sepak_takraw')` false.
  - `test_pengelola_dan_manajemen_boleh_semua`: keduanya `bolehAksesCabor('panahan')` true.
  - `test_daftar_cabor`: `array_keys(config('cabor'))` sama dengan `['sepak_takraw','pencak_silat','bulu_tangkis','voli_pasir','karate','taekwondo','panahan']`, dan tidak ada nama yang memuat `(contoh)`.
- [ ] **Step 2: Jalankan, pastikan gagal.** `php artisan test tests/Unit/AksesCaborTest.php`. Expected: FAIL.
- [ ] **Step 3: Terapkan.**
  - Migrasi: `users.sport` string nullable, indeks. Isi `sepak_takraw` untuk baris dengan role `pelatih_fisik` atau `pelatih_teknik`.
  - `Role`: kasus `Pengelola`, ikut di `managesAthletes()`, `viewsAthleteRoster()`, `viewsSquadSummary()`, plus `isPelatih()` dan `mengelolaSistem()`.
  - `User`: cast tidak perlu; `bolehAksesCabor()`: pelatih → `$sport !== null && $this->sport === $sport`; Pengelola dan Manajemen → true; Atlet → false. `homePath()` Pengelola sama dengan pelatih (`/dasbor`). Perbarui komentar CB-6 di atas kelas: nama atlet asli boleh dipakai sejak 20 Desember 2026, tetapi tetap tidak di repo.
  - `UserFactory`: definisi `'sport' => 'sepak_takraw'`; `role()` mengosongkan `sport` untuk peran selain pelatih; tambah `cabor()`.
  - `config/cabor.php`: tujuh cabor sesuai spec. Hapus "(contoh)". Posisi cabor baru `[]`. Perbarui komentar kepala berkas.
- [ ] **Step 4: Jalankan tes ini lalu seluruh tes.** Expected: tes baru PASS. Bila tes lama gagal karena label "(contoh)", sesuaikan tes itu.
- [ ] **Step 5: Berhenti untuk commit user.** Saran: `feat: peran pengelola dan cabor di akun pelatih`.

### Task 2: Cabor terkunci untuk pelatih

**Files:**
- Modify: `app/Support/Cabor/Cabor.php`, `app/Http/Controllers/CaborAktifController.php`, `resources/views/layouts/app.blade.php`, `routes/web.php`
- Test: `tests/Feature/Akses/CaborTerkunciTest.php`

**Interfaces:**
- Consumes: `Role::isPelatih()`, `users.sport` (Task 1).
- Produces: `Cabor::aktif()` mengembalikan `auth()->user()->sport` untuk pelatih; `Cabor::terkunci(): bool` (true untuk pelatih).

- [ ] **Step 1: Tulis tes gagal:**
  - `test_pelatih_membaca_cabor_akunnya_walau_sesi_lain`: pelatih `taekwondo`, sesi `cabor_aktif='panahan'`, `GET /atlet` hanya menampilkan atlet taekwondo (buat satu atlet tiap cabor dengan kode berbeda, `assertSee` kode taekwondo, `assertDontSee` kode panahan).
  - `test_pelatih_tidak_bisa_ganti_cabor`: `POST /cabor-aktif` `['cabor'=>'panahan']` → 403.
  - `test_sidebar_pelatih_tanpa_pilihan`: `GET /dasbor` tidak memuat `id="cabor-aktif"`, memuat teks `Taekwondo`.
  - `test_ganti_cabor_akun_langsung_berlaku`: pelatih login, ubah `sport` di database menjadi `panahan`, permintaan berikutnya hanya menampilkan atlet panahan.
  - `test_pengelola_tetap_bisa_memilih_semua_cabor`: Pengelola `POST /cabor-aktif` `['cabor'=>'semua']` lalu `GET /atlet` menampilkan atlet dua cabor.
  - `test_pengelola_semua_cabor_diminta_pilih_saat_membuat`: Pengelola dengan "Semua cabor", `GET /latihan/create` menampilkan layar pilih cabor (`dasbor.pilih-cabor`).
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Terapkan.** `Cabor::aktif()` cek pelatih lebih dulu. `CaborAktifController` tolak pelatih. Sidebar menampilkan nama cabor sebagai teks bila `Cabor::terkunci()`. Tambah middleware `satu.cabor:<judul>` ke rute create dan store: `athletes.create`, `athletes.store`, `latihan.create`, `latihan.store`, `tes.create`, `tes.store`, `periodisasi.fase.store`, `periodisasi.pertandingan.store`.
- [ ] **Step 4: Jalankan tes ini lalu seluruh tes.** Expected: PASS.
- [ ] **Step 5: Berhenti untuk commit user.** Saran: `feat: cabor pelatih terkunci pada akunnya`.

### Task 3: Pemeriksaan cabor per data

**Files:**
- Modify: `app/Policies/AthletePolicy.php`, `ReadinessEntryPolicy.php`, `TestResultPolicy.php`, `AnthropometricPolicy.php`, `TrainingSessionPolicy.php`, `TrainingPhasePolicy.php`; `app/Http/Controllers/RecoveryDecisionController.php`, `Dashboard/StrengthTargetController.php`, `PeriodisasiController.php`, `AthleteController.php`
- Test: `tests/Feature/Akses/PemeriksaanCaborTest.php`

**Interfaces:**
- Consumes: `User::bolehAksesCabor()` (Task 1).
- Produces: `TrainingPhasePolicy::manageRecord(User, TrainingPhase|Competition): bool`.

- [ ] **Step 1: Tulis tes gagal** (pelatih fisik `taekwondo`, data milik `panahan`):
  - `test_atlet_cabor_lain_ditolak`: `GET /atlet/{id}`, `/detail`, `/edit`, `/laporan`, `/laporan/kesiapan`, `PUT`, `DELETE`, `POST /atlet/{id}/akun`, `GET` dan `POST /readiness/atlet/{id}`, `POST /dasbor/pemulihan/keputusan/{id}`, `GET /api/readiness/atlet/{id}/series` → semuanya 403.
  - `test_atlet_baru_selalu_cabor_pelatih`: `POST /atlet` dengan `sport=panahan` membuat atlet ber-`sport` `taekwondo`.
  - `test_sesi_latihan_cabor_lain_ditolak`: `GET /latihan/{id}`, `/edit`, `PUT` → 403.
  - `test_fase_dan_pertandingan_cabor_lain_ditolak`: `GET /periodisasi/fase/{id}`, `DELETE` fase, `DELETE` pertandingan → 403; `POST /periodisasi/fase` dengan `sport=panahan` tersimpan sebagai `taekwondo`.
  - `test_target_kekuatan_item_cabor_lain_ditolak`: `PUT /dasbor/kekuatan/target` untuk item `sport='panahan'` → 403 atau tidak berubah; item `sport=null` oleh pelatih → tidak berubah; oleh Pengelola → berubah.
  - `test_pelatih_teknik_juga_dibatasi`: pelatih teknik `taekwondo`, `GET /atlet/{id panahan}` → 403.
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Terapkan.** Tiap method policy yang menerima data menambah `&& $user->bolehAksesCabor(<sport data>)` untuk peran non-atlet (atlet tetap aturan pemilik). Cabor hasil tes, antropometri, kesiapan, dan keputusan pemulihan diambil dari atletnya. Di `AthleteController::store` dan `PeriodisasiController::storeFase/storePertandingan`, pelatih memakai `$user->sport`, abaikan isian. Controller yang memakai `abort_unless(managesAthletes())` menambah cek cabor atlet atau item.
- [ ] **Step 4: Jalankan tes ini lalu seluruh tes.** Expected: PASS.
- [ ] **Step 5: Berhenti untuk commit user.** Saran: `feat: pelatih ditolak membuka data cabor lain`.

### Task 4: Sesi tes milik satu cabor

**Files:**
- Create: `database/migrations/2026_12_20_000002_add_sport_to_test_sessions.php`
- Modify: `app/Models/TestSession.php`, `app/Policies/TestSessionPolicy.php`, `app/Http/Controllers/TestSessionController.php`, `TestSessionReportController.php`, `TestResultController.php`, `AnthropometricController.php`, `database/seeders/DemoDataSeeder.php`
- Test: `tests/Feature/Akses/SesiTesCaborTest.php`

**Interfaces:**
- Produces: kolom `test_sessions.sport` (string, nullable di skema, diisi `sepak_takraw` untuk data lama, selalu terisi untuk data baru). Tidak fillable; diisi `Cabor::aktif()` di `store`.

- [ ] **Step 1: Tulis tes gagal:**
  - `test_daftar_tes_hanya_cabor_pelatih`: `GET /tes` memuat label sesi taekwondo, tidak memuat label sesi panahan.
  - `test_sesi_tes_cabor_lain_ditolak`: `GET /tes/{id}`, `/edit`, `PUT`, `POST /tes/{id}/selesai`, `POST /tes/{id}/antropometri` → 403.
  - `test_hasil_atlet_beda_cabor_dengan_sesi_ditolak`: Pengelola menyimpan hasil atlet panahan di sesi taekwondo → 403 atau 422, tidak tersimpan.
  - `test_kiriman_sheets_hanya_atlet_cabor_sesi`: data kiriman laporan sesi (pakai titik uji yang sudah dipakai tes Sheets yang ada) hanya memuat atlet cabor sesi.
  - `test_sesi_baru_milik_cabor_aktif`: pelatih taekwondo `POST /tes` → `sport='taekwondo'`.
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Terapkan.** Migrasi dan pengisian data lama. `index` memakai `Cabor::terapkan()`. Policy `view`/`update` menambah `bolehAksesCabor($session->sport)`. `TestResultController::store` dan `AnthropometricController::store` menolak atlet yang `sport`-nya beda dengan sesi. Laporan Sheets menyaring atlet ke cabor sesi. Seeder demo mengisi `sport` sesi tes.
- [ ] **Step 4: Jalankan tes ini lalu seluruh tes.** Expected: PASS.
- [ ] **Step 5: Berhenti untuk commit user.** Saran: `feat: sesi tes milik satu cabor`.

### Task 5: Pengaturan global hanya untuk Pengelola (DICORET 2026-12-21: Pengelola dibiarkan tidur)

**Files:**
- Modify: `app/Http/Controllers/AmbangController.php`, `EfektivitasController.php`, `app/Policies/ReadinessQuestionnairePolicy.php`, view menu yang menampilkan tombol ubah ketiga layar
- Modify tes lama yang mengharapkan pelatih fisik bisa mengubah: `tests/Feature/Platform/AmbangTest.php`, `EfektivitasTest.php`, tes kuesioner di `tests/Feature/Readiness/`
- Test: `tests/Feature/Akses/PengaturanGlobalTest.php`

**Interfaces:**
- Consumes: `Role::mengelolaSistem()` (Task 1).

- [ ] **Step 1: Tulis tes gagal:**
  - `test_pelatih_fisik_tidak_bisa_ubah_pengaturan_global`: `PUT /pengaturan/ambang`, `PUT /efektivitas`, `POST /kuesioner`, `POST /kuesioner/{id}/terbitkan` → 403.
  - `test_pelatih_fisik_masih_bisa_melihat`: `GET /pengaturan/ambang`, `GET /efektivitas` → 200, tanpa tombol simpan.
  - `test_pengelola_bisa_ubah`: Pengelola melakukan keempat aksi di atas → redirect sukses.
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Terapkan.** Aksi ubah memakai `mengelolaSistem()`. Aksi lihat tetap `managesAthletes()` (yang kini juga mencakup Pengelola). Kuesioner: `viewAny`/`view` tetap, `create`/`update`/`delete`/`publish`/`lock`/`newVersion` memakai `mengelolaSistem()`. Ubah tes lama yang memakai pelatih fisik untuk aksi ubah menjadi Pengelola; jangan hapus assertion-nya.
- [ ] **Step 4: Jalankan tes ini lalu seluruh tes.** Expected: PASS.
- [ ] **Step 5: Berhenti untuk commit user.** Saran: `feat: pengaturan global hanya diubah pengelola`.

### Task 6: Tes sapu bersih rute

Catatan 2026-12-21: sakelar `app.kunci_cabor_pelatih` dinyalakan di `setUp`, karena pembatasan hanya berlaku bila sakelar nyala.

**Files:**
- Test: `tests/Feature/Akses/SapuBersihRuteTest.php`

**Interfaces:**
- Consumes: semua aturan Task 2 sampai Task 5.

- [ ] **Step 1: Tulis tes** `test_setiap_rute_berparameter_data_menolak_pelatih_cabor_lain`: siapkan satu data `panahan` untuk tiap parameter rute (`athlete`, `latihan`, `partisipasi`, `tes`, `antropometri`, `fase`, `pertandingan`). Ambil semua rute dari `Route::getRoutes()` yang URI-nya memuat salah satu parameter itu. Untuk tiap rute dan tiap method-nya, kirim permintaan sebagai pelatih fisik `taekwondo` dengan parameter diisi data panahan. Assert status 403. Rute dengan parameter yang belum dikenal membuat tes gagal dengan pesan nama rutenya, supaya rute baru tidak lolos diam-diam. Pengecualian hanya `latihan.rpe` (khusus atlet, sudah 403 untuk pelatih).
- [ ] **Step 2: Jalankan.** Expected: PASS. Bila ada rute yang lolos, perbaiki pemeriksaannya di task pemiliknya, bukan dengan menambah pengecualian.
- [ ] **Step 3: Berhenti untuk commit user.** Saran: `test: sapu bersih rute akses per cabor`.

### Task 7: Layar akun pelatih untuk Pengelola (DICORET 2026-12-21: Pengelola dibiarkan tidur)

**Files:**
- Create: `app/Http/Controllers/Pengelola/AkunStafController.php`, `app/Http/Requests/AkunStafRequest.php`, `resources/views/pengelola/akun/index.blade.php`, `resources/views/pengelola/akun/_form.blade.php`
- Modify: `routes/web.php`, `resources/views/layouts/app.blade.php` (menu "Akun pelatih", hanya Pengelola)
- Test: `tests/Feature/Akses/AkunStafTest.php`

**Interfaces:**
- Consumes: `Role::mengelolaSistem()`, `users.sport`, `AuditLog::record()`.
- Produces: rute `pengelola.akun.index` (GET `/pengelola/akun`), `pengelola.akun.store` (POST `/pengelola/akun`), `pengelola.akun.update` (PUT `/pengelola/akun/{user}`), `pengelola.akun.sandi` (POST `/pengelola/akun/{user}/sandi`).

- [ ] **Step 1: Tulis tes gagal:**
  - `test_hanya_pengelola_membuka_layar_akun`: pelatih fisik, pelatih teknik, atlet → 403 di keempat rute; Pengelola `GET` → 200.
  - `test_pengelola_membuat_akun_pelatih`: `POST` `name`, `email`, `role=pelatih_teknik`, `sport=karate`, `password` sementara → user tercipta dengan `sport='karate'`, `must_change_password=true`, audit `akun.dibuat`.
  - `test_cabor_wajib_dan_harus_terdaftar`: tanpa `sport` atau `sport='renang'` → error validasi.
  - `test_peran_hanya_pelatih`: `role=pengelola` atau `role=atlet` → error validasi.
  - `test_ubah_cabor_dan_atur_ulang_sandi`: `PUT` mengubah `sport`, audit `akun.diubah` memuat cabor lama dan baru; `POST .../sandi` menyetel `must_change_password=true`, audit `akun.sandi_diatur_ulang`.
  - `test_tidak_bisa_mengubah_akun_bukan_pelatih`: `PUT` pada akun atlet atau Pengelola → 404 atau 403.
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Terapkan.** Validasi `sport` dengan `Rule::in(array_keys(config('cabor')))`, `role` dengan `Rule::in(['pelatih_fisik','pelatih_teknik'])`, email unik. Isi `role`, `sport`, `must_change_password` lewat penugasan langsung, bukan mass assignment. Tampilan mengikuti gaya layar daftar atlet.
- [ ] **Step 4: Jalankan tes ini lalu seluruh tes.** Expected: PASS.
- [ ] **Step 5: Berhenti untuk commit user.** Saran: `feat: layar akun pelatih untuk pengelola`.

### Task 8: Akun Pengelola, data demo, dokumen (DICORET 2026-12-21, kecuali pembaruan `docs/konteks-peaklab.md`)

**Files:**
- Create: `app/Console/Commands/BuatPengelola.php`
- Modify: `database/seeders/DemoDataSeeder.php`, `tests/Feature/DemoSeederTest.php`, `docs/konteks-peaklab.md`
- Test: `tests/Feature/Akses/BuatPengelolaTest.php`

**Interfaces:**
- Produces: perintah `peaklab:buat-pengelola` dengan pertanyaan nama, email, sandi sementara.

- [ ] **Step 1: Tulis tes gagal:**
  - `test_perintah_membuat_pengelola`: `artisan('peaklab:buat-pengelola')` dengan jawaban nama, email, sandi → user `role=pengelola`, `sport=null`, `must_change_password=true`; exit 0.
  - `test_email_ganda_ditolak`: email yang sudah ada → exit bukan 0, tidak ada user baru.
  - Di `DemoSeederTest`: seeder membuat `pengelola@pplm.test` (role Pengelola) dan minimal satu pelatih contoh di cabor selain `sepak_takraw`, dengan atlet contoh di cabor itu.
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Terapkan.** Perintah memakai `$this->ask()` dan `$this->secret()`. Seeder: akun Pengelola contoh dan pelatih contoh cabor kedua, mengikuti pola `$staf(...)` yang ada. Perbarui `docs/konteks-peaklab.md` bagian 4 dan 6: akses per cabor selesai, cara membuat akun Pengelola.
- [ ] **Step 4: Jalankan seluruh tes.** Expected: semua PASS.
- [ ] **Step 5: Periksa di browser.** Login demo sebagai pelatih cabor kedua: sidebar tanpa pilihan cabor, daftar atlet hanya cabor itu. Login Pengelola: menu Akun pelatih ada, pilihan cabor lengkap.
- [ ] **Step 6: Berhenti untuk commit user.** Saran: `feat: perintah buat pengelola dan akun demo per cabor`. Lalu pandu user: Publish Branch, pull request, merge.
