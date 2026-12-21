# Desain: akses per cabor dan peran Pengelola

Tanggal: 2026-12-20
Status: disetujui user 2026-12-20, diubah 2026-12-21

## Perubahan setelah disetujui (2026-12-21)

- **Sakelar kunci cabor.** Selama uji coba user memilih pelatih tetap bisa
  memilih semua cabor seperti dulu. Pembatasan per cabor tetap dibangun, tetapi
  hanya berlaku bila `KUNCI_CABOR_PELATIH=true` (config
  `app.kunci_cabor_pelatih`). Bawaannya mati.
- **Peran Pengelola dibiarkan tidur.** Peran ini rancangan user dan Claude,
  bukan permintaan Ka Naufal. Kodenya tetap ada (enum, aturan akses), tetapi
  belum ada akun yang memakainya dan tidak terlihat di web. Pekerjaan yang
  bergantung padanya dicoret: pengaturan global khusus Pengelola, layar akun
  pelatih, perintah buat Pengelola, dan akun Pengelola demo. Bila kelak
  sakelar dinyalakan untuk pemakaian sungguhan, bagian itu perlu dibangun dulu.

## Maksud dan alasan

Ka Naufal sudah mengirim data tes fisik asli dari 6 cabor PPLM (voli pasir,
badminton, karate, taekwondo, panahan, pencak silat). Sebelum data itu masuk ke
PeakLab, tiap pelatih harus hanya bisa melihat cabornya sendiri. Pelatih
taekwondo tidak boleh melihat atlet, hasil tes, latihan, atau laporan panahan.
Alasannya kerahasiaan antar cabor: tiap cabor punya pelatih sendiri.

Selama masa uji coba, pengembang (user) memegang peran baru **Pengelola** yang
melihat semua cabor dan membuat akun pelatih.

Pekerjaan ini adalah proyek pertama dari dua. Proyek kedua, impor data PPLM,
dirancang terpisah setelah ini selesai, supaya pagar akses sudah berdiri
sebelum data asli masuk.

## Sasaran

- Satu pelatih (fisik atau teknik) terikat pada tepat satu cabor, tersimpan di
  akunnya.
- Pelatih hanya melihat dan mengubah data cabornya, di semua layar, laporan,
  dan ekspor Excel.
- Membuka alamat data cabor lain secara langsung ditolak (403), tidak cukup
  disembunyikan dari menu.
- Peran baru Pengelola: melihat semua cabor (termasuk "Semua cabor"), punya
  semua hak pelatih fisik di cabor mana pun, dan membuat serta mengubah akun
  pelatih beserta cabornya.
- Daftar cabor diganti dengan cabor PPLM yang diketahui.

## Bukan sasaran

- Impor data PPLM (proyek berikutnya).
- Hosting atau database produksi.
- Satu pelatih memegang beberapa cabor. User memastikan pelatih selalu satu
  cabor.
- Pengelola per cabor atau hierarki admin.

## Yang membuat ini gagal walau secara teknis jalan

- Ada satu saja jalan (layar, laporan, Excel, alamat langsung, formulir simpan)
  yang membuat pelatih melihat atau mengubah data cabor lain.
- Pelatih masih bisa memilih "Semua cabor" atau cabor lain.
- Paket demo sempro atau tes yang ada jadi rusak.

## Batasan

- Laravel yang ada, PHP 8.3 Laragon untuk tes
  (`/c/laragon/bin/php/php-8.3.30-Win32-vs16-x64`), Node 22 Laragon untuk build.
- Kunci cabor tersimpan di `athletes.sport` dan kolom `sport` lain. Kunci yang
  sudah dipakai tidak boleh diganti.
- Akun demo dan login cepat demo tetap berjalan.
- Repo publik: tidak ada data atau nama asli atlet di kode, seeder, atau tes.

## Pendekatan yang ditimbang

1. **Kunci cabor di akun, plus pemeriksaan per data (dipilih user).** Semua
   layar tim sudah membaca cabor lewat satu titik (`Cabor::aktif()` dan
   `Cabor::terapkan()`). Untuk pelatih, titik itu mengembalikan cabor akunnya
   dan mengabaikan sesi. Policy memeriksa cabor setiap data yang dibuka atau
   diubah. Perubahan kecil dan memakai mekanisme yang ada. Risikonya layar
   yang tidak lewat titik itu, ditutup dengan tes sapu bersih semua rute.
2. **Saringan otomatis (global scope) di semua model bercabor.** Sulit lupa,
   tetapi bekerja diam-diam, mengganggu seeder, perintah artisan, dan ekspor,
   dan tidak menangkap query builder mentah yang dipakai sebagian layar.
3. **Database terpisah per cabor.** Paling rapat, tetapi Pengelola sulit
   melihat semua cabor, dan pekerjaannya jauh terlalu besar untuk uji coba.

User memilih pendekatan 1.

## Yang sudah diputuskan user

- Pengelola adalah user sendiri selama uji coba. Pengelola melihat semua cabor
  dan membuat akun pelatih.
- Satu pelatih pasti satu cabor.
- Pendekatan 1.
- Mulai dengan cabor yang sudah ada datanya ("yang ada aja dulu"). Ka Naufal
  (2026-12-20): cabor lain menyusul, jadi menambah cabor harus cukup lewat
  `config/cabor.php` dan layar akun.
- Pengaturan global hanya diubah Pengelola (pilihan A), dikonfirmasi Ka Naufal.
- Ka Naufal juga memegang akun Pengelola, karena pengaturan dipusatkan ke user
  dan Ka Naufal.
- Nama asli atlet boleh dipakai (Ka Naufal, 2026-12-20). Nama hanya disimpan di
  database. Kode repo, seeder, tes, dan paket demo tetap memakai kode atlet.
- Bila Ka Naufal mengonfirmasi sesuatu, pandangan Ka Naufal yang diikuti.

## Rancangan

### Peran

| Peran | Cabor yang terlihat | Pilihan cabor di sidebar |
|---|---|---|
| Pengelola (baru) | semua, termasuk "Semua cabor" | ada |
| Pelatih fisik | cabor akunnya saja | tidak ada, hanya nama cabor |
| Pelatih teknik | cabor akunnya saja | tidak ada, hanya nama cabor |
| Manajemen | semua, seperti sekarang | seperti sekarang |
| Atlet | data dirinya sendiri, tidak berubah | tidak ada |

- `Role::Pengelola` (`pengelola`) ditambahkan ke enum. Pengelola memenuhi
  `managesAthletes()`, `viewsAthleteRoster()`, dan `viewsSquadSummary()`, dan
  mendapat izin baru untuk mengelola akun staf. Halaman awalnya sama dengan
  pelatih fisik.
- Manajemen tetap melihat semua cabor. Perannya memantau PPLM secara
  keseluruhan, dan peran ini masih disembunyikan selama uji coba.

### Cabor di akun

- Kolom baru `users.sport`, nullable, berisi kunci dari `config/cabor.php`.
- Wajib untuk pelatih fisik dan pelatih teknik. Kosong untuk Pengelola,
  Manajemen, dan Atlet (cabor atlet tetap dari `athletes.sport`).
- Migrasi mengisi akun pelatih yang sudah ada dengan `sepak_takraw`, cabor
  semua data demo sekarang.

### Titik pembatasan

- `Cabor::aktif()`: bila pengguna yang login adalah pelatih, kembalikan
  `users.sport`, abaikan sesi. Peran lain tidak berubah.
- `Cabor::pilih()` dan `CaborAktifController`: pelatih ditolak (403), sama
  seperti atlet sekarang.
- Sidebar: pelatih melihat nama cabornya sebagai teks, tanpa pilihan.
- Middleware `satu.cabor` otomatis lolos untuk pelatih karena cabornya selalu
  terisi.

### Pemeriksaan per data (policy)

Setiap aksi pelatih yang menyentuh satu data dengan cabor memeriksa kecocokan
cabor. Bila tidak cocok, hasilnya 403. Ini berlaku untuk lihat, ubah, simpan,
dan nonaktifkan:

- Atlet (`athletes.sport`), termasuk detail, laporan atlet, akun atlet,
  isi kesiapan atas nama atlet, dan keputusan pemulihan.
- Hasil tes dan antropometri, lewat cabor atletnya.
- Sesi latihan (`training_sessions.sport`) dan partisipasinya.
- Fase periodisasi dan kompetisi (`sport`).
- Item tes (`test_items.sport`). Item tanpa cabor (umum) boleh dibaca semua
  pelatih, tetapi hanya Pengelola yang mengubahnya.
- Sesi tes (keputusan pengembang): tambah kolom `test_sessions.sport`, diisi
  `sepak_takraw` untuk sesi yang ada. Satu sesi tes milik satu cabor, seperti
  sesi latihan. Pelatih hanya melihat dan mengubah sesi tes cabornya, termasuk
  daftar `/tes`, ubah tanggal dan nama, dan kirim ke Google Sheets
  (`/tes/{tes}/selesai`). Tanpa ini, kiriman Sheets memuat hasil atlet cabor
  lain. Menyimpan hasil untuk atlet yang cabornya berbeda dengan sesinya
  ditolak.
- Target kekuatan (`/dasbor/kekuatan/target`, kolom `target_l`/`target_p` di
  `test_items`): pelatih hanya boleh mengubah target item cabornya. Item umum
  hanya diubah Pengelola.

### Membuat data saat Pengelola memilih "Semua cabor"

Keputusan pengembang: data baru selalu punya cabor. Rute pembuatan atlet, sesi
latihan, sesi tes, fase, kompetisi, dan item tes yang bercabor memakai
middleware `satu.cabor`, sehingga Pengelola diminta memilih satu cabor dulu.
Tidak ada data baru dengan cabor kosong yang tidak terlihat oleh pelatih mana
pun.

### Pengaturan yang berlaku untuk semua cabor

Keputusan user (pilihan A), dikonfirmasi Ka Naufal 2026-12-20: pengaturan ini
tidak perlu dibedakan per cabor, dan pengubahnya dipusatkan ke user dan Ka
Naufal saja untuk sementara ("bakal ribet" bila pelatih teknik ikut mengubah).
Tiga pengaturan global hanya boleh diubah Pengelola. Pelatih tetap bisa
melihatnya.

- Ambang kesiapan (`/pengaturan/ambang`, `readiness.*`). Ambang ini
  membandingkan atlet dengan baseline dirinya sendiri, jadi wajar sama untuk
  semua cabor.
- Kuesioner kesiapan (`/kuesioner`: terbitkan, kunci, versi baru).
- Nilai uji efektivitas (`/efektivitas`, `efektivitas.manual.*`).

Bila kelak pelatih perlu ikut mengatur, alternatifnya (pelatih mengusulkan
lalu Pengelola menyetujui, atau pengaturan per cabor) dirancang sebagai
pekerjaan terpisah.

### Manajemen

Keputusan pengembang: Manajemen tidak berubah. Tetap hanya membaca ringkasan,
tanpa akses roster dan tanpa hak ubah. Helper `bolehAksesCabor()` hanya
menjawab soal cabor. Hak ubah tetap ditentukan oleh method peran yang ada
(`managesAthletes()` dan sejenisnya), jadi Manajemen tidak mendapat jalan ubah
baru.

Pengecekan memakai satu helper, misalnya
`$user->bolehAksesCabor(?string $sport): bool`, supaya aturan tidak tersebar.
Pengelola dan Manajemen selalu `true`. Pelatih `true` hanya bila sama.

### Layar akun staf (khusus Pengelola)

Menu baru "Akun pelatih" di `/pengelola/akun`:

- Daftar akun staf: nama, email, peran, cabor.
- Buat akun: nama, email, peran (pelatih fisik atau pelatih teknik), cabor,
  dan sandi sementara. Akun baru wajib ganti sandi saat login pertama, memakai
  `must_change_password` yang sudah ada.
- Ubah cabor dan peran akun pelatih.
- Atur ulang sandi sementara.
- Setiap pembuatan dan perubahan tercatat di `audit_logs`.

### Akun Pengelola

- Perintah artisan `peaklab:buat-pengelola` membuat akun Pengelola dengan
  nama, email, dan sandi sementara yang diketik saat dijalankan. Dipakai untuk
  dua akun: user dan Ka Naufal.
- Seeder demo menambah akun contoh `pengelola@pplm.test`, dan menambah satu
  pelatih contoh di cabor kedua supaya pembatasan bisa diperagakan.

### Daftar cabor

`config/cabor.php` menjadi:

| Kunci | Nama | Keterangan |
|---|---|---|
| `sepak_takraw` | Sepak Takraw | tetap, dipakai data demo |
| `pencak_silat` | Pencak Silat | label "(contoh)" dihapus |
| `bulu_tangkis` | Bulu Tangkis | label "(contoh)" dihapus, ini badminton |
| `voli_pasir` | Voli Pasir | baru |
| `karate` | Karate | baru |
| `taekwondo` | Taekwondo | baru |
| `panahan` | Panahan | baru |

Posisi cabor baru dikosongkan dulu, lalu diisi saat impor data menunjukkan
posisi yang dipakai.

### Tes

- Tes sapu bersih: buat dua cabor, satu pelatih untuk masing-masing, lalu
  untuk setiap rute bernama yang menerima atlet, sesi latihan, item tes, fase,
  atau kompetisi, pastikan pelatih cabor lain mendapat 403 (GET maupun
  POST/PUT/DELETE). Daftar rute diambil dari router, supaya rute baru yang
  lupa diberi pemeriksaan membuat tes gagal.
- Layar daftar, dasbor, laporan tim, dan Excel untuk pelatih tidak memuat atlet
  cabor lain.
- Pelatih tidak bisa mengganti cabor lewat sidebar (403).
- Pengelola melihat semua cabor dan bisa membuat akun pelatih. Peran lain
  mendapat 403 di layar akun.
- Seluruh tes yang ada tetap lulus.

## Diserahkan ke pembuat

- Bentuk tampilan layar akun, mengikuti gaya layar yang ada.
- Daftar rinci rute dan policy yang perlu disentuh, dari hasil penelusuran
  kode.
- Cara tes sapu bersih menyusun parameter rute.

## Pertanyaan terbuka (tidak menghalangi)

- Apakah sepak takraw masih cabor PPLM? Tetap disimpan karena data demo
  memakainya.
- Cabor lain dari Ka Naufal menyusul. Cukup ditambahkan ke config.
