# Brief P1 — Fondasi

Paket: **P1 Fondasi** · Rilis: Sempro · Estimasi 7 jam · Branch: `p1-fondasi`
Sumber kebutuhan: Claude Doc "Rencana Pengerjaan AMS Sepaktakraw" dan "Analisis Sistem dan Baseline Requirement AMS v0.1" (21 November 2026).

**Selesai bila:** feature test akses tiap peran lulus.

## Cakupan

Masuk:

1. Login dan logout. Tanpa registrasi publik.
2. Empat peran: atlet, pelatih fisik, pelatih teknik, manajemen.
3. Middleware dan Policy yang menjaga akses di server, bukan hanya menyembunyikan menu.
4. Master atlet: kode, gender, tanggal lahir, posisi, tinggi, status aktif.
5. Akun per atlet, dibuat pelatih fisik.
6. Tabel `consents` untuk persetujuan orang tua.
7. Seeder data tersamar A01 sampai A24.
8. Feature test akses untuk keempat peran.

Keluar (paket lain):

- Readiness (P4), training load (P5), antropometri (P2), tes fisik (P3), dashboard (P6).
- Reset sandi lewat email, verifikasi email, impor Excel, ekspor.
- Tampilan final sesuai DESIGN.md. P1 memakai tata letak Tailwind sederhana yang fungsional.

## Aturan bisnis

Dirujuk di feature test.

| Kode | Aturan |
| --- | --- |
| CB-1 | Hanya pelatih fisik boleh membuat, mengubah, dan menonaktifkan data atlet |
| CB-2 | Pelatih teknik boleh melihat daftar dan detail atlet, tidak boleh mengubah apa pun |
| CB-3 | Atlet hanya boleh melihat datanya sendiri. Membuka atlet lain dengan mengganti ID di URL harus 403 |
| CB-4 | Manajemen tidak punya akses ke master atlet sama sekali (403), karena hanya menerima ringkasan di P6 |
| CB-5 | Tidak ada registrasi publik. Akun dibuat pelatih fisik dan sandi awal wajib diganti saat login pertama |
| CB-6 | Nama asli atlet tidak disimpan. Kolom `users.name` dan `athletes.code` berisi kode A01 sampai A24 |
| CB-7 | Persetujuan orang tua hanya wajib bila usia atlet di bawah 18 tahun pada tanggal pendaftaran (UU PDP No. 27 Tahun 2022) |
| CB-8 | Atlet nonaktif tetap tersimpan beserta riwayatnya, tidak dihapus |
| CB-9 | Login dibatasi 5 percobaan per menit per kombinasi email dan IP |

## Hak akses master atlet

Diambil dari baris "Atlet dan akun" di tabel modul dokumen rencana.

| Aksi | Atlet | Pelatih fisik | Pelatih teknik | Manajemen |
| --- | --- | --- | --- | --- |
| Lihat daftar atlet | Tidak | Ya | Ya | Tidak |
| Lihat detail atlet lain | Tidak (403) | Ya | Ya | Tidak |
| Lihat detail diri sendiri | Ya | Ya | Ya | Tidak |
| Buat atlet | Tidak | Ya | Tidak | Tidak |
| Ubah atlet | Tidak | Ya | Tidak | Tidak |
| Nonaktifkan atlet | Tidak | Ya | Tidak | Tidak |
| Buat akun atlet | Tidak | Ya | Tidak | Tidak |

## Tabel

Sesuai bagian "Model data dan rumus" dokumen rencana.

### `users` (menambah kolom ke migrasi bawaan)

| Kolom | Tipe | Catatan |
| --- | --- | --- |
| `role` | string, enum cast | `atlet`, `pelatih_fisik`, `pelatih_teknik`, `manajemen` |
| `athlete_id` | foreignId nullable | Hanya terisi untuk peran atlet, unik |
| `must_change_password` | boolean, default true | CB-5 |

### `athletes`

| Kolom | Tipe | Catatan |
| --- | --- | --- |
| `id` | id | |
| `code` | string, unique | A01 sampai A24, CB-6 |
| `gender` | string nullable | `L` atau `P`; 12 baris Excel belum punya gender |
| `birth_date` | date nullable | |
| `position` | string nullable | `smash`, `umpan`, `tekong` |
| `height_cm` | unsignedSmallInteger nullable | Tinggi acuan; tinggi per sesi tes ada di P2 |
| `is_active` | boolean, default true | CB-8 |

### `consents`

| Kolom | Tipe | Catatan |
| --- | --- | --- |
| `athlete_id` | foreignId, unique | |
| `guardian_consent` | boolean, default false | |
| `consent_date` | date nullable | |

## Keputusan desain

1. **Login ditulis sendiri, bukan Laravel Breeze.** Breeze memasang rute registrasi, verifikasi email, dan reset sandi. Registrasi publik justru dilarang di CB-5, dan rute tambahan itu jadi permukaan serangan yang harus ditutup lagi. Login sendiri cukup satu controller, satu FormRequest, satu view. Alternatif yang ditolak: Breeze lalu hapus rutenya, lebih banyak kerja dan lebih mudah salah.
2. **Peran sebagai PHP enum, bukan tabel `roles`.** Empat peran yang tidak akan bertambah dan tidak perlu diatur dari UI. Enum memberi pengecekan tipe saat kompilasi dan tidak butuh join. Alternatif yang ditolak: paket permission seperti Spatie, terlalu berat untuk empat peran tetap dan menambah dependensi.
3. **Otorisasi lewat Policy, dipanggil dengan `authorize()`.** Bukan `if ($user->role === ...)` yang tersebar di controller. Satu tempat untuk diuji dan diubah.
4. **`athlete_id` nullable di `users`, bukan tabel pivot.** Satu akun atlet memegang tepat satu atlet, dijaga unique index.
5. **Sandi awal wajib diganti.** Middleware memaksa redirect ke form ganti sandi selama `must_change_password` masih true, supaya sandi awal yang diketahui pelatih tidak dipakai terus.
6. **Manajemen 403, bukan halaman kosong.** Hak akses dijaga di server. Menyembunyikan menu saja tidak cukup.

## Rencana eksekusi (TDD)

1. Tulis feature test akses keempat peran. Semuanya gagal.
2. Enum `Role`, migrasi `athletes`, `consents`, dan kolom tambahan `users`.
3. Model `Athlete`, `Consent`, relasi di `User`, factory.
4. `AthletePolicy` dan middleware `EnsurePasswordChanged`.
5. Login, logout, ganti sandi.
6. Controller dan view master atlet.
7. Seeder A01 sampai A24 tersamar.
8. Jalankan seluruh test.

## Gerbang yang belum terpenuhi

Dicatat terbuka, tidak dilewati diam-diam.

| Gerbang | Status |
| --- | --- |
| Tahap 1 PRD disetujui klien | Baseline requirement ada di Claude Doc "Analisis Sistem dan Baseline Requirement AMS v0.1", belum ada persetujuan tertulis klien |
| Tahap 2 DESIGN.md dan `/impeccable` | Belum ada. P1 memakai Tailwind apa adanya; tampilan dirapikan sebelum demo sempro |
| Laravel Boost MCP | Belum terpasang. CLAUDE.md meminta pemasangannya, skill web-workflow melarang memasang paket tanpa izin. Sementara API Laravel 13 diverifikasi dengan membaca `vendor/laravel/framework` langsung, bukan dari ingatan |
| Larastan | Belum terpasang. Butuh izin `composer require --dev larastan/larastan` |
| Izin Coach Fariz dan termin 1 | Belum tercentang. Aulia memutuskan P1 tetap dimulai 21 November 2026 |
| Test end to end Playwright | Belum. Alur login sampai master atlet sudah diverifikasi manual di browser, lihat docs/inventaris-sistem.md |
| `audit_logs` | Belum dibuat. Checklist keamanan web-workflow meminta jejak audit untuk aksi penting, dan "nonaktifkan atlet" di P1 termasuk salah satunya |
