# Inventaris Sistem AMS Sepaktakraw

Diperbarui: 21 November 2026 · setelah paket **P1 Fondasi**
Laravel v13.43.0 · PHP 8.3 · PHPUnit 12.5 · SQLite (dev dan test)

## Paket yang sudah jalan

| Paket | Status | Bukti |
| --- | --- | --- |
| P0 Persiapan | Sebagian | Repo git, `.gitignore`, pengerasan keamanan dasar (commit `5aa0fdb`). Izin Coach Fariz dan termin 1 belum tercentang |
| P1 Fondasi | Selesai | 49 test lulus, 111 asersi |
| P2 sampai P11 | Belum | — |

## Tabel

| Tabel | Kolom | Dibuat di |
| --- | --- | --- |
| `users` | id, name, email, **role**, **athlete_id**, email_verified_at, password, **must_change_password**, remember_token, timestamps | bawaan + migrasi `2026_11_21_000002` |
| `athletes` | id, code, gender, birth_date, position, height_cm, is_active, timestamps | `2026_11_21_000001` |
| `consents` | id, athlete_id, guardian_consent, consent_date, timestamps | `2026_11_21_000001` |
| `password_reset_tokens`, `sessions`, `cache`, `jobs` | bawaan Laravel | bawaan |

Indeks tambahan: `athletes.code` unique, `athletes.is_active`, `users.athlete_id` unique, `users.role`, `consents.athlete_id` unique.

Belum dibuat (ada di model data dokumen rencana): `readiness_questionnaires`, `readiness_questions`, `readiness_entries`, `readiness_answers`, `training_sessions`, `session_participations`, `test_sessions`, `anthropometrics`, `test_items`, `test_results`, `settings`, `audit_logs`.

## Rute

16 rute. `php artisan route:list`.

| Method | URI | Nama | Middleware | Policy |
| --- | --- | --- | --- | --- |
| GET | `/` | — | web | — |
| GET | `/login` | login | web, guest | — |
| POST | `/login` | — | web, guest, throttle:20,1 | — |
| POST | `/logout` | logout | web, auth | — |
| GET | `/ganti-sandi` | password.edit | web, auth | — |
| PUT | `/ganti-sandi` | password.update | web, auth | — |
| GET | `/beranda` | beranda | web, auth, password.changed | — |
| GET | `/atlet` | athletes.index | web, auth, password.changed | `viewAny` |
| GET | `/atlet/create` | athletes.create | web, auth, password.changed | `create` |
| POST | `/atlet` | athletes.store | web, auth, password.changed | `create` |
| GET | `/atlet/{athlete}` | athletes.show | web, auth, password.changed | `view` |
| GET | `/atlet/{athlete}/edit` | athletes.edit | web, auth, password.changed | `update` |
| PUT | `/atlet/{athlete}` | athletes.update | web, auth, password.changed | `update` |
| DELETE | `/atlet/{athlete}` | athletes.destroy | web, auth, password.changed | `delete` |
| POST | `/atlet/{athlete}/akun` | athletes.account.store | web, auth, password.changed | `createAccount` |
| GET | `/up` | — | web | — |

Rute `storage/{path}` bawaan sudah dimatikan (temuan I-1 laporan audit).

## Kelas

| Jenis | Kelas |
| --- | --- |
| Enum | `App\Enums\Role` (atlet, pelatih_fisik, pelatih_teknik, manajemen) |
| Model | `User`, `Athlete`, `Consent` |
| Policy | `AthletePolicy` (viewAny, view, create, update, delete, createAccount) |
| Controller | `AthleteController`, `AthleteAccountController`, `Auth\LoginController`, `Auth\PasswordController` |
| FormRequest | `LoginRequest`, `ChangePasswordRequest`, `AthleteRequest`, `StoreAthleteAccountRequest` |
| Middleware | `SecurityHeaders` (grup web), `EnsurePasswordChanged` (alias `password.changed`) |
| Factory | `UserFactory` (state `role`, `forAthlete`, `mustChangePassword`), `AthleteFactory` (state `inactive`, `withoutProfile`) |
| Seeder | `DatabaseSeeder` — 24 atlet tersamar A01 sampai A24, 13 profil lengkap, 4 akun |

## Test

| Berkas | Test | Yang dibuktikan |
| --- | --- | --- |
| `tests/Feature/Security/SecurityHeadersTest.php` | 2 | Header keamanan, rute storage mati |
| `tests/Feature/Auth/LoginTest.php` | 8 | Login, tidak ada registrasi publik, regenerasi sesi, rate limit CB-9, logout |
| `tests/Feature/Auth/MustChangePasswordTest.php` | 4 | CB-5 sandi awal wajib diganti |
| `tests/Feature/Athletes/AthleteAccessTest.php` | 26 | Matriks akses 4 peran × 6 aksi, IDOR, CB-6 tanpa nama asli |
| `tests/Feature/Athletes/AthleteAccountTest.php` | 5 | Pembuatan akun, satu akun per atlet, CB-7 persetujuan wali |
| `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php` | 2 | Bawaan |
| **Total** | **49 lulus, 111 asersi** | `php artisan test` |

## Alat yang belum terpasang

| Alat | Status |
| --- | --- |
| Laravel Boost MCP | Belum. CLAUDE.md memintanya; butuh izin `composer require laravel/boost --dev` |
| Larastan | Belum. Butuh izin `composer require --dev larastan/larastan`. Gerbang Tahap 3 "Larastan bersih" belum bisa dibuktikan |
| Playwright MCP | Belum dipakai. Gerbang Tahap 4 test end to end belum terpenuhi |
| `/impeccable` dan DESIGN.md | Belum. Tampilan P1 memakai Tailwind apa adanya |

## Runtime yang dipakai

PATH sistem memuat runtime lama di depan runtime Laragon untuk PHP maupun Node. Sampai PATH dibereskan, pakai biner Laragon secara eksplisit.

| Runtime | Di PATH | Yang dipakai proyek | Kenapa |
| --- | --- | --- | --- |
| PHP | 8.2.12 (`C:\xampp\php`) | **8.3.30** (`C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe`) | `composer.json` minta `^8.3`; PHP 8.2 kena fatal error di `platform_check.php` |
| Node | 20.12.2 (`C:\Program Files\nodejs`) | **22.22.2** (`C:\laragon\bin\nodejs\node-v22.22.2-win-x64`) | rolldown (mesin Vite 8) minta `^20.19.0 \|\| >=22.12.0` |

Build aset: **berhasil** dengan Node 22 (`npm run build`, 1,04 detik, `public/build/manifest.json` terbentuk, 0 vulnerabilities). Dengan Node 20.12.2 npm melewati `@rolldown/binding-win32-x64-msvc` karena engine tidak cocok, lalu build gagal.

Test tidak bergantung pada hasil build karena `TestCase` memakai `withoutVite()`.

## Verifikasi di browser

Dicek 21 November 2026 lewat `php artisan serve --port=8123`:

| Yang dicek | Hasil |
| --- | --- |
| `/login` di lebar 375 px | Tata letak rapi, tidak ada teks tumpah |
| Login sebagai pelatih fisik | Diarahkan ke `/ganti-sandi`, bukan ke `/atlet` (CB-5 terbukti di browser, bukan hanya di test) |
| Ganti sandi lalu lanjut | Mendarat di `/atlet`, 24 atlet tampil dengan kode, usia terhitung, status, dan kolom akun |
| Console browser | Nol error, termasuk nol pelanggaran CSP |
