# Multi-cabor dan penguatan arah pemulihan

Tanggal: 14 Desember 2026. Sumber: revisi sempro (Dr. Bayu: cakupan seluruh cabor
PPLM; Dr. Albert: nilai ilmiah, norma interpretasi, dasar rekomendasi pemulihan),
diteruskan Ka Naufal.

## A. Multi-cabor

Keputusan: cabor + saringan. Tes biomotor tetap sama untuk semua cabor. Pelatih
tidak dibatasi per cabor. Daftar cabor PPLM menunggu Ka Naufal.

- Daftar cabor di `config/cabor.php` (kunci => nama, posisi). Bukan tabel: belum
  ada kebutuhan pelatih menambah cabor lewat layar, dan mengganti daftar dari
  Ka Naufal cukup satu berkas.
- Kolom `athletes.sport` (string, default `sepak_takraw`). Atlet lama otomatis
  Sepak Takraw lewat default migrasi.
- `Athlete::POSITIONS` diganti `Cabor::posisi($kunci)`. Validasi posisi mengikuti
  cabor yang dipilih. Posisi takraw tidak berubah (smash, umpan, tekong).
- Saringan cabor sebagai **cabor aktif** yang disimpan di sesi dan dipilih dari
  sidebar (Semua cabor atau satu cabor). Semua layar tim membaca pilihan yang
  sama: Atlet, Hari ini, Ringkasan tim, Ringkasan manajemen, Biomotor, Kekuatan,
  Rekap pemulihan, Laporan tim, Excel. Satu mekanisme, tidak ada parameter per
  layar yang bisa lupa dipasang.
- Pembanding skuad pada laporan satu atlet memakai cabor atlet itu sendiri.
- Ambang privasi agregat manajemen tetap berlaku pada hasil yang sudah disaring.
- Data demo: tambah dua cabor contoh yang ditandai "(contoh)" di config, dengan
  atlet berkode baru, supaya saringan bisa didemokan. Diganti setelah daftar
  dari Ka Naufal tiba.

## B. Arah pemulihan

1. **Rujukan per saran.** Tiap saran membawa `rujukan` (penulis, tahun) dan
   tampil sebagai "Rujukan: ...". Halaman baru **Dasar ilmiah** (`/dasar-ilmiah`)
   menjelaskan tiap indikator: apa yang diukur, rumus, ambang, cara membaca,
   saran yang dipicu, dan daftar pustaka. Ambang dibaca dari konstanta
   ArahPemulihan, jadi halaman tidak bisa berbeda dari mesin.
2. **Takaran.** Saran memuat dosis konkret. Nutrisi dan cairan dihitung per kg
   dari berat badan antropometri terakhir atlet; bila belum ada, yang tampil
   rumusnya (misalnya "1,0 sampai 1,2 g/kg").
3. **Rekap pemulihan tim** (`/dasbor/pemulihan`, pelatih fisik dan teknik):
   jumlah atlet per arah hari ini, tema saran terbanyak, sebaran arah 14 hari,
   dan daftar atlet yang perlu ditindaklanjuti. Mengikuti cabor aktif dan aturan
   keluhan D-1 (pelatih teknik melihat arah tanpa keluhan).

Ambang tetap ditandai sementara untuk uji coba.

## C. Tambahan 15 Desember 2026 (jawaban Ka Naufal)

Ka Naufal: cabor belum fix, item tes berbeda tiap cabor, minta periodisasi, dan
minta modalitas pemulihan (massage, ice bath, contrast bath) bertakaran.

- **Modalitas** (`ArahPemulihan::MODALITAS`): ice bath, contrast bath, massage,
  pakaian kompresi, pemulihan aktif, masing-masing dengan takaran dan rujukan.
  Muncul sebagai satu saran bertema "Modalitas pemulihan" berisi rincian.
- **Periodisasi**: tabel `training_phases` (fase per cabor, rentang tanggal, tidak
  boleh bertumpuk) dan `competitions` (hari pertandingan). Layar `/periodisasi`
  dengan garis waktu; pelatih fisik menyusun, pelatih teknik membaca. Strip fase
  dan hitung mundur pertandingan di Hari ini dan Rekap pemulihan.
- **Saran mengikuti fase**: fase persiapan menahan ice bath dan contrast bath
  (Roberts dkk., 2015) dan menggantinya dengan pemulihan aktif; fase prakompetisi
  dan kompetisi, atau pertandingan dalam 3 hari, mengutamakan pendinginan.
  Pertandingan yang mendekat hanya mengubah pilihan; tanpa tanda kelelahan ia
  tidak memunculkan saran, kecuali hari pertandingan dan sehari sesudahnya
  (ditambah pakaian kompresi).
- **Item tes per cabor**: belum dikerjakan, menunggu daftar cabor dan item.
