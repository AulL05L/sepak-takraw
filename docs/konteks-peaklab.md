# Konteks PeakLab: baca ini dulu sebelum lanjut

Diperbarui: 27 Desember 2026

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
- **Laporan cetak dan Excel**: per atlet dan per tim. Excel tim meniru
  workbook pelatih, ditambah lembar Grafik Tim dan satu lembar bergrafik per atlet.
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

**Sepak takraw bukan cabor contoh.** Ia data awal sistem ini: item tes, target,
dan rumusnya berasal dari Excel asli (`docs/temuan-excel-klien.md`). Data atletnya
sudah diimpor (26 Desember 2026) ke `database/pplm.sqlite`, terpisah dari database
demo. Tanggal tesnya masih perkiraan, jadi di tampilan hanya tertulis "Tes 1",
"Tes 2", dan seterusnya. Tanggalnya tetap tersimpan untuk urutan, dan muncul lagi
begitu tanggal asli diisi di halaman ubah sesi (`App\Support\Tests\SesiTes`).

## 5. Data asli PPLM

- Disimpan di `docs/data-pplm/<cabor>/` di laptop. Folder ini diabaikan git
  (`.gitignore`), jadi tidak pernah masuk GitHub.
- Isi per 26 Desember: badminton, gulat, karate, panahan, pencak silat,
  taekwondo, tarung derajat, voli pasir, dan wushu. Voli pasir dan karate
  aslinya gambar; angkanya sudah disalin ke Excel di folder yang sama.
- Data sepak takraw ada di `Biomotor pplm sepak takraw.xlsx` di folder utama
  (juga diabaikan git).
- Hasil seleksi PPLM 2027 (279 calon, 160 lolos, 16 cabor) **tidak diimpor**:
  tes umum sekali jalan, itemnya disamakan untuk semua cabor.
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
2. **Impor sepak takraw** (branch `impor-takraw`, selesai): perintah
   `tes:impor-takraw`, 21 atlet dan 534 hasil tes. Yang tersisa menunggu jawaban,
   lihat bagian 7.
3. **Impor cabor lain** ditahan sampai aturan tiap cabor dikonfirmasi.
4. **Penyederhanaan untuk pengguna awam** (branch `impor-takraw`, 26 dan 27
   Desember, atas permintaan Aulia). Patokannya: pelatih dan atlet terbiasa
   dengan Excel, bukan dengan sistem web.
   - Menu harian pelatih 6 butir. Kuesioner, dasar ilmiah, batas warna, dan uji
     efektivitas pindah ke grup lipat "Riset & pengaturan". Tidak ada yang dihapus.
     Isinya di `app/Support/Tampilan/Menu.php`.
   - Istilah asing diganti bahasa sehari-hari. Istilah ilmiahnya tetap ada di
     Dasar ilmiah.
   - Batas warna, kuesioner, dan nilai efektivitas hanya bisa diubah akun yang
     emailnya ada di `EMAIL_PENGATURAN` (`.env`). Kosong berarti tidak seorang
     pun. **Sebelum dipakai sungguhan, isi dengan email Aulia dan Ka Naufal.**
   - Isi hasil tes model tabel di `/tes/{tes}/isi-tabel`: atlet ke bawah, tes ke
     samping, bisa tempel dari Excel. Nilai yang sudah tersimpan bisa diganti,
     tidak bisa dikosongkan dari sini.
   - Perkembangan tim dibuka dengan grafik jarak ke target per tes. Persennya
     dihitung per atlet terhadap target gendernya sendiri, lalu dirata-ratakan.
     Rincian tiap tes muncul sebagai pop-up, dan tabel lengkapnya dilipat (27
     Desember, usul Aulia). Grafik di pop-up punya garis skala; rentangnya
     mengikuti nilai tes itu, bukan selalu 0 sampai 100, karena satuannya
     berbeda-beda (`App\Support\Biomotor\GrafikTren`).
   - Profil atlet, tab Hasil tes: grafik dan pop-up yang sama untuk satu atlet.
     Radar dilipat, tidak dihapus, karena bentuk itu ada di Excel Ka Naufal.
   - Nilai per atlet: judul kategori punya warna tetap
     (`App\Support\Tampilan\WarnaKategori`), dan nama atlet membuka pop-up.
     Hijau, kuning, dan merah tidak dipakai di sana karena sudah berarti nilai.
   - Kekuatan (1RM): form target dilipat, atlet yang belum dites dikumpulkan di
     bawah tabel.

## 7. Pertanyaan terbuka untuk Ka Naufal

- Enam cabor ada di file seleksi 2027 tetapi belum ada di sistem: atletik, futsal
  putri, kempo, panjat tebing, petanque, dan renang. Ikut dimasukkan atau tidak?
- Tanggal tes: Ka Naufal menjawab "disamain aja semua, kira-kira Oktober" (26
  Desember 2026). Perlu dipastikan itu untuk tes terakhir, karena tiap cabor
  punya 3 atau 4 kali tes dan tiap tes butuh tanggal berbeda.
- Aturan tiap cabor (item tes, cara ukur, target). Impor cabor selain sepak takraw
  ditahan sampai ini dikonfirmasi (26 Desember 2026).
- Sepak takraw: delapan atlet (baris 12 sampai 19 di Excel) belum punya gender,
  tanggal lahir, dan posisi; enam tabel 1RM belum pasti milik siapa; tabel 1RM kiri
  dan kanan itu dua kali tes atau bukan.
- Hosting untuk pemakaian sungguhan: di mana, biaya, siapa yang mengelola.

## 8. Menjalankan, menguji, mengemas

- Jalankan lewat Laragon. Database dev: `database/demo2.sqlite` (di `.env`).
- Melihat data asli takraw tanpa mengubah `.env`: server `data-asli-takraw` di
  `.claude/launch.json` (port 8124, database `database/pplm.sqlite`). Di sana
  belum ada akun atlet; buat dari halaman salah satu atlet sebagai pelatih fisik.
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
