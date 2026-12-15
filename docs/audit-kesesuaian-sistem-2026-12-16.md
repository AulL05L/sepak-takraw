# Audit kesesuaian PeakLab dengan kesepakatan klien

Tanggal: 16 Desember 2026. Dasar pemeriksaan: kode di branch `master` beserta perubahan yang belum di-commit, data demo 10 minggu, dan pengecekan langsung di browser sebagai pelatih fisik.

## Patokan yang dipakai

Sistem dibandingkan dengan empat sumber kesepakatan:

1. **Kesepakatan paket (5 Desember 2026, Rp4 juta).** Paket Mahasiswa (readiness harian, training load, tes fisik, dasbor ringkas), ditambah laporan cetak per atlet dan per tim (PDF dan Excel) serta arah pemulihan.
2. **Revisi sempro (14 Desember 2026).** Catatan Dr. Albert dan Dr. Bayu, ditambah dua permintaan website dari Ka Naufal: lebih dari satu cabor, dan arah pemulihan yang lebih menonjolkan sport science.
3. **Jawaban Ka Naufal (15 Desember 2026).** Cabor belum fix, item tes berbeda tiap cabor, minta periodisasi, dan minta modalitas pemulihan (massage, ice bath, contrast bath) lengkap dengan takarannya.
4. **Aturan rancangan yang sudah disepakati** (docs/desain-rilis-sempro.md). Setiap angka harus bisa dihitung ulang dengan tangan, data keluhan tidak boleh bocor ke pelatih teknik, dan ambang yang belum berujukan harus ditandai di layar.

---

## 1. Gap analysis

### Yang sudah sesuai

- **Readiness harian.** Butir wellness sudah sama dengan Tabel 2.3 naskah. Skor dibandingkan dengan baseline 28 hari atlet itu sendiri, lalu menghasilkan z-skor dan status warna. Sebelum ada 14 isian, statusnya abu-abu, bukan hijau.
- **Training load.** Beban sesi dihitung dari sRPE (RPE × durasi). Monotony dan ACWR sekarang tampil sebagai pengingat, bukan ramalan cedera (Impellizzeri dkk., 2020).
- **Arah pemulihan.** Saran dibuat otomatis dan masing-masing membawa alasan, takaran, serta rujukan jurnal. Modalitas pemulihan (ice bath, contrast bath, massage, kompresi, pemulihan aktif) sudah lengkap dengan takarannya dan menyesuaikan fase latihan. Ada rekap pemulihan tim dan halaman Dasar ilmiah yang menjelaskan norma interpretasinya.
- **Periodisasi.** Kalender fase per cabor sudah ada. Tiap fase bisa dibuka untuk melihat dasbor beban dan kesiapan selama fase itu. Penanda taper menghitung target turun 41 sampai 60 persen (Bosquet dkk., 2007).
- **Pemantauan menurut Dr. Bayu:**
  - **Mental:** butir stres dan suasana hati masuk wellness, ditambah tema saran "Kondisi mental".
  - **Periodisasi dan transisi:** sudah ada di kalender fase.
  - **Evaluasi:** dasbor fase, dasbor Biomotor lintas sesi tes, dan grafik progres per atlet.
- **Laporan cetak.** Tersedia laporan per atlet dan per tim, versi cetak (PDF) maupun Excel Biomotor.

### Yang baru sebagian

- **Multi-cabor.** Strukturnya sudah ada: kolom cabor pada atlet, pemilih cabor di sidebar, dan posisi per cabor. Tiga hal masih kurang:
  - Cabornya masih contoh (Pencak Silat dan Bulu Tangkis bertanda "contoh").
  - Item tes dan target tes masih satu daftar milik sepak takraw, padahal Ka Naufal bilang itemnya berbeda tiap cabor.
  - Pada pilihan "Semua cabor", laporan dan dasbor mencampur cabor. Rinciannya di bagian 2.
- **"Saat bertanding" (Dr. Bayu).** Tanggal pertandingan dan taper sudah tercatat. Namun sistem belum bisa membedakan sesi pertandingan dari sesi latihan, karena jenis sesi masih diketik bebas ("fisik, teknik, taktik").
- **Norma interpretasi (Dr. Albert).** Penjelasannya sudah ada di halaman Dasar ilmiah. Tetapi ambang z-skor, ambang 90 dan 75 persen target, serta ambang pemulihan masih berlabel "sementara untuk uji coba". Selain itu belum ada layar untuk memasukkan angka hasil validasi ahli; saat ini harus lewat database.
- **Laporan cetak.** Laporan belum memuat fase periodisasi, status taper, maupun ringkasan modalitas pemulihan. Laporan tes selalu memakai sesi tes terakhir, belum bisa memilih sesi (sudah diputuskan untuk dikerjakan setelah sempro).

### Yang belum ada

- **Kerangka konseptual Dr. Albert:** input, analisis, interpretasi, rekomendasi, keputusan pelatih, lalu evaluasi. Empat langkah pertama sudah dijalankan sistem. Dua langkah terakhir belum. Pelatih belum bisa mencatat keputusannya atas sebuah saran (diikuti, disesuaikan, atau diabaikan), dan sistem belum menilai apakah kondisi atlet membaik setelah saran itu. Padahal dua langkah inilah yang membuat novelty "rekomendasi ke pelatih" bisa dibuktikan.
- **Uji efektivitas website dibanding cara manual (Dr. Bayu, Dr. Albert).** Belum ada pencatatan waktu dari data masuk sampai laporan jadi. Ini bergantung pada metode yang dipilih Ka Naufal.
- **Item tes per cabor.** Masih menunggu daftar dari PPLM.

### Langkah membangun yang efektif, urut

1. Amankan dulu pekerjaan yang ada dengan commit. Saat ini 61 berkas belum di-commit.
2. Perbaiki logika yang membuat angka berbeda antar layar (bagian 2, temuan L-1 dan L-2). Validator pasti membandingkan layar satu dengan layar lain.
3. Tambahkan catatan keputusan pelatih dan evaluasinya, supaya kerangka konseptual di Bab 2 dan 3 benar-benar terlihat di sistem.
4. Siapkan struktur item tes per cabor, supaya begitu daftar dari PPLM datang, tinggal diisi tanpa mengubah kode lagi.
5. Lengkapi pendukung validasi: layar pengaturan ambang, pencatatan waktu proses, dan panduan yang diperbarui.

---

## 2. Audit logika dan alur kerja

Alur sistem diperiksa langkah demi langkah, sesuai urutan pemakaiannya.

**Langkah 1. Atlet mengisi kesiapan pagi.** Skor, baseline, z-skor, dan status disimpan sebagai snapshot, jadi status lama bisa ditampilkan ulang persis. Tidak ada celah baru.

**Langkah 2. Pelatih mencatat sesi latihan dan RPE.**
- *L-4 (sedang): sesi latihan tidak punya cabor.* Kalau pelatih membuat sesi saat pilihan "Semua cabor" aktif, atlet dari semua cabor masuk ke satu sesi.
- *L-5 (sedang): jenis sesi diketik bebas.* Aturan pemulihan berbunyi "hindari ice bath dalam 4 jam setelah latihan kekuatan", tetapi sistem tidak tahu sesi mana yang latihan kekuatan dan mana yang pertandingan. Saran modalitas hanya bisa menebak dari fase.

**Langkah 3. Sistem menghitung arah pemulihan.**
- *L-1 (tinggi): saran untuk atlet yang sama bisa berbeda antar layar.*
  - Layar Hari ini, Rekap pemulihan, dan Laporan tim mengirim pembanding "beban 7 hari dibanding rata-rata tim" (`TodayController.php:84`, `RecoveryController.php:64`, `LaporanTim.php:112`).
  - Profil atlet, layar atlet sendiri, formulir kesiapan, dan Laporan atlet tidak mengirimnya (`AthleteDetailController.php:124`, `AthleteHomeController.php:76`, `ReadinessController.php:36`, `LaporanAtlet.php:210`).
  - Akibatnya saran "Beban 7 hari tinggi" dan pakaian kompresi bisa muncul di Hari ini tetapi tidak muncul di profil atlet yang sama, pada hari yang sama.
- *L-2 (tinggi): "rata-rata tim" ikut berubah mengikuti pilihan cabor di sidebar.* Pada "Semua cabor", beban atlet pencak silat dibandingkan dengan rata-rata gabungan semua cabor. Saran seorang atlet jadi bergantung pada menu yang sedang dipilih pelatih, bukan pada kondisi atletnya.
- *Solusi untuk L-1 dan L-2:* hitung pembanding beban di satu tempat (`SinyalPemulihan`), selalu terhadap rekan satu cabor, lalu pakai di semua layar.

**Langkah 4. Pelatih membaca dasbor dan laporan.**
- *L-3 (tinggi): pada "Semua cabor", Laporan tim dan Biomotor mencampur cabor.*
  - Di laporan tim cetak, atlet pencak silat (misalnya A17 Seni) dan bulu tangkis ikut diurutkan dalam satu peringkat dengan atlet sepak takraw.
  - Persentase mereka pun dihitung terhadap target tes sepak takraw.
  - Rata-rata tim 83 persen adalah gabungan tiga cabor, jadi angka itu tidak bermakna untuk cabor mana pun.
- *L-6 (tinggi, menunggu data): item dan target tes masih milik sepak takraw.* Selama belum diganti, persen target atlet cabor lain tidak valid untuk naskah.

**Langkah 5. Keputusan pelatih dan evaluasi.**
- *L-7 (tinggi untuk naskah): langkah ini belum ada di sistem* (lihat bagian 1).

**Langkah 6. Periodisasi dan taper.**
- Fase satu cabor tidak bisa bertumpuk, dan hari kedua sebuah turnamen ikut jendela taper yang sama.
- Atlet baru tidak ikut menarik rata-rata acuan taper.
- *L-8 (rendah):* acuan taper memakai beban empat minggu sebelum jendela taper. Kalau keempat minggu itu sendiri sudah ringan (misalnya baru pulang libur), targetnya ikut rendah. Ini perlu dicatat di bagian keterbatasan naskah, tidak perlu diubah.

**Operasional.**
- *L-9 (sedang):* data demo terpaku pada hari ia dibuat. Seed ulang harus dilakukan pada pagi hari validasi.
- *L-10 (sedang):* ambang masih diubah lewat database. Kalau validator ahli meminta angka lain, belum ada layar untuk mengubahnya.

---

## 3. Audit UI/UX

Yang sudah baik:
- Kartu arah pemulihan dan saran tim sudah diringkas. Penjelasan metode pindah ke tombol ⓘ, dan alasan plus rujukan jadi satu baris.
- Fase di kalender bisa diklik untuk membuka dasbornya.
- Slider fakta di Dasar ilmiah berjalan otomatis, punya tombol kiri dan kanan, dan berhenti saat disorot.
- Tidak ada geser horizontal di lebar HP 375 px, dan tidak ada galat di console.

Yang perlu disesuaikan sebelum validasi:
- *U-1 (tinggi):* pilihan bawaan sidebar adalah "Semua cabor", dan inilah yang memunculkan L-2 dan L-3 di layar. Untuk pelatih, sebaiknya bawaannya satu cabor. "Semua cabor" tetap disediakan, tetapi laporan dan Biomotor di pilihan itu dikelompokkan per cabor, bukan digabung.
- *U-2 (sedang):* panduan PDF, video tutorial, dan docs/inventaris-sistem.md masih menggambarkan sistem sebelum ada multi-cabor, rekap pemulihan, periodisasi, dan taper. Validator yang membaca panduan akan menemukan layar yang tidak dijelaskan.
- *U-3 (sedang):* jenis sesi diketik bebas. Lebih tepat berupa pilihan tetap: fisik atau kekuatan, teknik, taktik, pemulihan, uji coba atau pertandingan.
- *U-4 (rendah):* di layar sempit, judul kotak taper terhimpit di kolom kiri.
- *U-5 (rendah, disengaja):* label "Versi DEMO", "(contoh)" pada nama cabor, dan "ambang sementara" tetap dipasang sampai data riil masuk dan ambang divalidasi.

---

## 4. Rekomendasi solusi dan prioritas

### Prioritas tinggi (sebelum web divalidasi)

1. **Commit semua pekerjaan.** Supaya ada titik pasti yang divalidasi, dan supaya pekerjaan tidak hilang.
2. **Satukan perhitungan arah pemulihan (L-1, L-2).** Pembanding beban dihitung di `SinyalPemulihan` terhadap rekan satu cabor. Tambahkan tes yang memastikan saran seorang atlet sama di semua layar.
3. **Pisahkan cabor di laporan tim dan Biomotor (L-3, U-1).** Bawaan pelatih satu cabor. Pada "Semua cabor", tampilan dikelompokkan per cabor, tanpa peringkat lintas cabor.
4. **Catatan keputusan pelatih dan evaluasi (L-7).**
   - Di kartu tindak lanjut, pelatih menandai sebuah saran: diikuti, disesuaikan, atau tidak diikuti, dengan catatan singkat bila perlu.
   - Keesokan harinya sistem menunjukkan apakah status atlet membaik.
   - Rekapnya menjadi data untuk Bab 4 naskah.
5. **Tanyakan ke Ka Naufal.** Empat hal ini menentukan pekerjaan berikutnya:
   - daftar cabor final;
   - item dan target tes per cabor;
   - cara uji efektivitas website dibanding manual;
   - siapa yang memvalidasi ambang (ahli atau pelatih).

### Prioritas sedang

6. **Struktur item tes per cabor (L-6).** Item dan target bisa diatur per cabor, dan item sepak takraw yang sekarang tetap jalan. Begitu daftar PPLM datang, tinggal diisi.
7. **Sesi latihan milik satu cabor, dengan jenis sesi berupa pilihan tetap (L-4, L-5, U-3).** Dengan begitu aturan "4 jam setelah latihan kekuatan" dan pemantauan saat bertanding bisa dihitung dari data, bukan ditebak dari fase.
8. **Layar pengaturan ambang (L-10).** Hanya pelatih fisik yang bisa mengubahnya, setiap perubahan tercatat di audit log, dan versi aturan naik otomatis.
9. **Pencatatan waktu proses (uji efektivitas).** Sistem mencatat kapan data masuk dan kapan laporan dibuat, lalu menampilkan rata-ratanya. Hanya dikerjakan kalau metode Ka Naufal membutuhkannya.
10. **Fase dan taper masuk laporan cetak.** Laporan atlet dan laporan tim memuat fase saat itu, status taper, dan ringkasan modalitas pemulihan.
11. **Perbarui panduan PDF, video, dan inventaris sistem (U-2).**

### Prioritas rendah

12. Rapikan kotak taper di layar sempit (U-4).
13. Pemilih sesi tes di laporan, plus grafik dan sheet per atlet di Excel (sudah diputuskan setelah sempro).
14. Sambungkan Google Sheets (langkahnya sudah dicatat).
15. Jalankan tes penuh setelah semua perubahan di atas, dan tambahkan tes untuk slider fakta.

### Urutan validasi yang disarankan (untuk validator)

1. Seed ulang data demo pada pagi hari validasi.
2. Masuk sebagai atlet, isi kesiapan pagi, lalu baca arah pemulihan yang muncul.
3. Masuk sebagai pelatih fisik dan pilih satu cabor. Buka Hari ini, Rekap pemulihan, lalu profil atlet yang sama, dan pastikan sarannya sama.
4. Buka Periodisasi, klik satu fase, dan baca kotak taper.
5. Buka Biomotor dan Laporan tim untuk cabor yang sama, lalu cetak laporan atlet.
6. Buka Dasar ilmiah dan cocokkan ambang di sana dengan yang muncul di layar.
7. Masuk sebagai pelatih teknik dan pastikan keluhan atlet tidak terlihat.

---

## Keputusan setelah audit (Aulia, 16 Desember 2026)

- **Daftar cabor, item dan target tes per cabor, serta cara uji efektivitas memakai data contoh dulu.** Semua ditandai "contoh" di layar, dan bisa ditukar dengan data PPLM tanpa mengubah kode.
- **Ambang divalidasi pelatih sebagai pengambil keputusan.** Sistem memberi nilai bawaan yang berujukan literatur. Pelatih fisik menyetujui atau mengubahnya lewat layar pengaturan, dan setiap perubahan tercatat (siapa, kapan, dari berapa ke berapa) dengan versi aturan yang naik. Validasi ahli tetap bisa ditambahkan di tahap uji kelayakan ADDIE tanpa mengubah alur ini.

---

## Status penerapan (16 Desember 2026)

Semua butir prioritas tinggi dan sedang sudah dikerjakan dan di-commit:

1. **Commit pekerjaan.** Selesai (`1de9742`).
2. **L-1, L-2. Arah pemulihan sama di semua layar.** Pembanding beban dihitung di `SinyalPemulihan` terhadap rekan aktif satu cabor (`1c648e2`).
3. **L-3, U-1. Cabor tidak dicampur.** Bawaan pelatih satu cabor. Biomotor, Kekuatan, Ringkasan, dan laporan tim meminta satu cabor bila "Semua cabor" dipilih. Beban di Hari ini dibanding rekan satu cabor (`a52633c`).
4. **L-7. Keputusan pelatih dan evaluasi.** Kartu "Perlu ditindaklanjuti" punya tombol Diikuti, Disesuaikan, dan Tidak diikuti. Rekap pemulihan menilai hasilnya dari arah keesokan harinya (`a409b75`).
5. **L-6. Item tes per cabor.** Item umum ditambah empat item contoh khusus Pencak Silat dan Bulu Tangkis, dipakai di layar, laporan, validasi, dan data demo.
6. **L-4, L-5, U-3. Sesi latihan.** Sesi baru milik cabor aktif. Jenis sesi berupa pilihan tetap. Ice bath hanya ditahan pada hari latihan kekuatan.
7. **L-10. Layar Ambang.** Pelatih fisik menetapkan dan menyetujui ambang kesiapan dan pemulihan. Perubahan tercatat dan menaikkan versi aturan (`9554cc4`).
8. **Uji efektivitas.** Lama pengisian formulir dan penyusunan laporan tercatat otomatis, lalu dibandingkan dengan waktu manual contoh (`2cbc3ca`).
9. **Laporan cetak.** Memuat kotak periodisasi (fase, pertandingan, status taper), plus pemilih sesi tes (`9ab3f74`, `c4a7bf4`).
10. **U-4. Kotak taper.** Tidak lagi terhimpit di layar sempit.

Yang belum:
- **U-2. Panduan PDF dan video.** Belum diperbarui. Dikerjakan bersama paket folder validasi untuk klien.
- **Grafik dan sheet per atlet di Excel.** Belum dikerjakan (prioritas rendah).
- **Google Sheets.** Belum tersambung; butuh akun Google pengguna.
