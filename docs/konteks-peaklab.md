# Konteks PeakLab: baca ini dulu sebelum lanjut

Diperbarui: 20 Desember 2026

Dokumen ini untuk mengembalikan gambaran besar dengan cepat, terutama bila Ka
Naufal meminta perubahan setelah jeda lama. Baca dari atas ke bawah. Rincian
lengkapnya ada di dokumen yang ditautkan.

## 1. PeakLab itu apa

PeakLab adalah sistem pemantauan atlet PPLM berbasis web (Laravel). Pelatih
memakainya untuk mencatat dan membaca:

- **Kesiapan harian**: atlet mengisi kuesioner singkat (tidur, pegal, mood, dan
  sejenisnya). Skornya dibandingkan dengan rata-rata 28 hari atlet itu sendiri,
  lalu diberi warna hijau, kuning, atau merah.
- **Sesi latihan dan beban**: beban latihan per atlet per sesi.
- **Tes fisik**: sesi tes, item tes per cabor, hasil, antropometri, target
  kekuatan, dasbor Biomotor dan Kekuatan.
- **Arah pemulihan**: saran pemulihan dari sinyal kesiapan dan beban, plus
  keputusan pelatih (Diikuti, Disesuaikan, Tidak diikuti).
- **Periodisasi**: fase latihan, pertandingan, status taper.
- **Laporan cetak dan Excel**: per atlet dan per tim.
- **Uji efektivitas**: lama proses di website dibandingkan dengan proses manual.

## 2. Siapa memakai apa

| Peran | Gunanya |
|---|---|
| Atlet | mengisi kesiapan, melihat datanya sendiri |
| Pelatih fisik | mengelola atlet, tes, latihan, membaca semua dasbor |
| Pelatih teknik | membaca data atlet dan latihan |
| Manajemen | ringkasan tingkat skuad, disembunyikan selama uji coba |
| Pengelola (tidur) | ada di kode, belum dipakai akun mana pun; lihat bagian 6 |

## 3. Riwayat arah perubahan dan sumbernya

| Kapan | Perubahan | Sumber |
|---|---|---|
| Nov 2026 | Fondasi, peran, kesiapan, latihan, tes | rencana awal, `docs/brief-p1-fondasi.md` |
| 6 Des | Atlet ditampilkan sebagai kode (A01, ...) untuk sempro | Ka Naufal |
| 10 Des | Setelah sempro dipakai sungguhan di PPLM | Ka Naufal |
| 14 Des | Multi-cabor | revisi sempro (Dr. Bayu lewat Ka Naufal) |
| 15 Des | Periodisasi dan modalitas pemulihan, item tes berbeda per cabor | Ka Naufal |
| 16 Des | Audit sistem, data contoh, layar ambang, uji efektivitas | `docs/audit-kesesuaian-sistem-2026-12-16.md` |
| 20 Des | Data asli 6 cabor diterima, cabor lain menyusul | Ka Naufal |
| 20 Des | Nama asli atlet boleh dipakai di web | Ka Naufal |
| 20 Des | Akses per cabor (permintaan Aulia), dibangun dengan sakelar yang mati selama uji coba | `docs/superpowers/specs/2026-12-20-akses-per-cabor-design.md` |
| 20 Des | Ambang, kuesioner, dan nilai efektivitas hanya diubah Aulia dan Ka Naufal | Ka Naufal |

Catatan: keputusan 16 Desember menyebut ambang disetujui pelatih fisik. Per 20
Desember, Ka Naufal memusatkannya ke Aulia dan Ka Naufal. Aturan kita: bila Ka
Naufal mengonfirmasi sesuatu, pandangan Ka Naufal yang diikuti.

## 4. Yang masih data contoh

- Item tes dan target per cabor, kecuali sepak takraw.
- Nilai manual untuk uji efektivitas.
- Seluruh data demo (atlet A01 dan seterusnya, akun `@pplm.test`).
- Cabor: sepak takraw, pencak silat, dan bulu tangkis masih bertanda contoh
  sampai desain akses per cabor diterapkan.

## 5. Data asli PPLM

- Disimpan di `docs/data-pplm/<cabor>/` di laptop. Folder ini diabaikan git
  (`.gitignore`), jadi tidak pernah masuk GitHub.
- Isi per 20 Desember: voli pasir (PDF), badminton (Excel), karate
  (PowerPoint), taekwondo (3 Excel), panahan (Excel), pencak silat (Excel).
- Formatnya berbeda-beda. Impor data adalah proyek berikutnya setelah akses per
  cabor, dan data asli masuk ke file database sendiri, terpisah dari database
  demo `database/demo2.sqlite`.
- Repo GitHub `AulL05L/sepak-takraw` **publik**. Nama dan data asli atlet hanya
  boleh ada di database, tidak pernah di kode, seeder, tes, atau paket demo.

## 6. Pekerjaan yang sedang berjalan

1. **Akses per cabor** (branch `akses-per-cabor`). Daftar cabor menjadi 7, dan
   sesi tes serta sesi latihan milik satu cabor. Pembatasan pelatih ke satu
   cabor sudah dibangun tetapi **mati** selama uji coba (`KUNCI_CABOR_PELATIH`);
   pelatih tetap memilih cabor di sidebar. Peran Pengelola ada di kode tetapi
   tidur: ini rancangan Aulia dan Claude, bukan permintaan Ka Naufal. Sebelum
   sakelar dinyalakan, akun Pengelola dan layar akun pelatih perlu dibangun.
   Desain: `docs/superpowers/specs/2026-12-20-akses-per-cabor-design.md`.
2. **Impor data PPLM** (berikutnya). Belum dirancang.

## 7. Pertanyaan terbuka untuk Ka Naufal

- Daftar cabor PPLM lengkap (masih menunggu pelatih mengirim data).
- Apakah sepak takraw masih cabor PPLM.
- Hosting untuk pemakaian sungguhan: di mana, biaya, siapa yang mengelola.

## 8. Menjalankan, menguji, mengemas

- Jalankan lewat Laragon. Database dev: `database/demo2.sqlite` (di `.env`).
- Tes: pakai PHP 8.3 Laragon,
  `/c/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php artisan test`.
- Build tampilan: pakai Node 22 Laragon (`/c/laragon/bin/nodejs/node-v22.22.2-win-x64`),
  `npm run build`. Node 20 bawaan gagal.
- Paket demo laptop dan batasannya: `docs/catatan-operator-dan-batasan.md`,
  `docs/rencana-rilis-sempro.md`.

## 9. Peta dokumen

| Dokumen | Isi |
|---|---|
| `docs/audit-kesesuaian-sistem-2026-12-16.md` | audit dan status penerapan |
| `docs/riset-periodisasi-2026-12-15.md` | dasar ilmiah periodisasi |
| `docs/inventaris-sistem.md` | tabel, rute, kelas (sebagian sudah lama) |
| `docs/superpowers/specs/` | desain tiap fitur |
| `docs/superpowers/plans/` | rencana kerja tiap fitur |
| `docs/belajar-git.md` | panduan belajar git di VS Code dengan proyek ini |
