# Verifikasi Excel Klien — Biomotor PPLM Sepak Takraw

Diperiksa: 21 November 2026, langsung dari file asli di luar repo.
**Tanpa nama atlet.** Baris dirujuk dengan nomor baris Excel saja (baris 4 sampai 28), sesuai aturan privasi proyek.
File asli tidak disalin ke repo ini dan tidak boleh disalin.

## Struktur file

| Sheet | Ukuran | Isi |
| --- | --- | --- |
| `BMI & Biomotor` | A1:HX28 — 232 kolom, 21 atlet (baris 4–24); baris 26–28 rata-rata, terendah, tertinggi | Profil, antropometri 4 sesi, 11 item biomotor × 4 sesi, %Performance, %Overall, Peringkat, rekap absensi bulanan |
| `1 RM` | A1:AK192 — 37 kolom | Profil ulang di kolom A sampai G, lalu tabel 1RM per atlet: 12 tabel di kolom I sampai Q (Epley) dan 21 tabel di kolom Y sampai AK (Brzycki) |

Tata letak: tiga baris header bertingkat (baris 1 = kelompok biomotor, baris 2 = nama item + Benchmark + %Performance, baris 3 = Test 1–4 atau sub-input seperti `R`/`L`, `TIME 1`–`TIME 6`, `Level`/`Shuttle`).

## Kelengkapan profil

13 dari 21 atlet lengkap (gender, tanggal lahir, posisi, tinggi): **baris 4–11 dan 20–24**.

- Putra 8 (baris 4–11), putri 5 (baris 20–24).
- Posisi: Smash 7, Umpan 3, Tekong 3.
- Lahir 2003 sampai 2007 — semua sudah 18+ per 21 November 2026.
- 8 atlet sisanya (baris 12–19) hanya punya nama panggilan; tiga di antaranya punya tinggi (baris 12, 17, 19). Excel menilai kedelapannya dengan target putra, tetapi kolom `L/P`-nya kosong.
- Baris 25 kosong dan baris 26–28 adalah `AVERAGE`, `LOW`, `HIGH`, bukan atlet. (Sampai 26 Desember 2026 dokumen ini salah menghitungnya sebagai atlet, sehingga tertulis 24.)

Data tes juga tidak penuh: kolom per sesi banyak yang kosong (contoh baris 4 — Balance Test 3 kosong, Vertical Jump Test 2 kosong, Y-Shaped Test 2 dan 3 kosong, RAST Test 3 kosong). Sel %Overall tetap menghitung dari sel kosong tersebut.

## Benchmark yang terbaca di file

Putra dan putri punya angka sendiri. (Sampai 26 Desember 2026 hanya angka putra yang terbaca dan dipakai untuk keduanya, D-28; sudah dibetulkan.)

| Item | Benchmark putra | Benchmark putri | Arah | Rentang nilai nyata |
| --- | --- | --- | --- | --- |
| Sit and reach | 28 cm | 30 cm | tinggi lebih baik | 18–33 |
| 1 Leg Balance | 1 | 1 | tinggi lebih baik | 0,02–1,00 |
| Vertical jump | 70 cm | 60 cm | tinggi lebih baik | 42–74 |
| Sprint 20 m | 2,8 detik | 3,0 detik | rendah lebih baik | 2,99–3,87 |
| Y-Shaped Test | 2 detik | 2 detik | rendah lebih baik | 2,14–2,79 |
| Push up 1 menit | 60 rep | 50 rep | tinggi lebih baik | — |
| Sit up 2 menit | 105 rep | 105 rep | tinggi lebih baik | — |
| 1 Leg Squat 1 menit | 30 rep | 28 rep | tinggi lebih baik | — |
| RAST average power | 700 W | 500 W | tinggi lebih baik | — |
| Bleep test VO2max | 55 ml/kg/menit | 50 ml/kg/menit | tinggi lebih baik | — |

## Rumus yang dikonfirmasi benar

Keempat rumus turunan di dokumen rencana cocok dengan isi file:

- **BMI** `= berat / ((tinggi/100)^2)`, kategori `RENDAH` di bawah 18,7 dan `TINGGI` di atas 23,8.
- **RAST power per sprint** `= berat × 35 × 35 / waktu³`, memakai **berat pada sesi tes itu** (kolom H, I, J, K untuk Test 1–4), lalu `MAX`, `MIN`, `AVERAGE`, dan Fatigue Index `= (maks − min) / Σ enam waktu`.
- **VO2max bleep** `= 3,46 × (Level + Shuttle / (Level × 0,4325 + 7,0048)) + 12,2`.
- **Epley** `= beban × (1 + 0,0333 × repetisi)`, setara dengan `beban × (1 + rep/30)`.

## Temuan yang perlu disampaikan ke klien

### 1. Sheet `1 RM`: tiap atlet punya tabel sendiri (DIKOREKSI 26 Desember 2026)

**Temuan 21 November di bagian ini salah.** Dulu ditulis bahwa hanya baris 4 yang diukur, dan baris 5 ke bawah adalah 1RM atlet lain yang diturunkan dari baris 4. Kekeliruannya: daftar atlet di kolom A sampai G kebetulan sejajar dengan tabel di kolom I sampai Q, jadi tiap baris terbaca sebagai milik atlet di sebelah kirinya.

Yang benar: tabel itu milik **satu atlet**, namanya tertulis di sel judul (`I3`, lalu `I18`, dan seterusnya). Baris pertama (kolom I = 1) adalah 1RM hasil tes dari beban dan repetisi nyata. Baris di bawahnya, 95% sampai 40%, adalah resep beban latihan untuk atlet yang sama.

- Kolom I sampai Q: 12 tabel, rumus Epley (`beban*(1+0,0333*repetisi)`), termasuk Deadlift dan Hip Thrust.
- Kolom Y sampai AK: 21 tabel, rumus Brzycki (`beban*(36/(37-repetisi))`), tanpa Hip Thrust. Satu tabel masih berupa templat (`#NAME?`), dan tabel terakhir sama persis dengan tabel ketujuh.
- Beberapa atlet ada di kedua sisi dengan angka berbeda. Belum jelas apakah itu dua kali tes.

Angka 1RM ini hasil tes, jadi boleh dipakai. Saat impor, ambil hanya baris 100% tiap tabel.

### 2. Nama item agility: Y-Shaped Test di data lama, T Test untuk data baru

File memakai **`Y-Shaped Test`** (kolom BL2) dengan benchmark 2 detik dan nilai nyata 2,14 sampai 2,79 detik.

**Keputusan klien, 21 November 2026:** item agility **diganti ke T Test** (target putra 10 detik, putri 11 detik). Dokumen "Rencana Pengerjaan AMS Sepaktakraw" sudah benar; yang tertinggal adalah dokumen konteks proyek yang masih menulis "Y-shaped agility".

Akibatnya sistem harus memuat **dua item terpisah** di master `test_items`, bukan satu item yang berubah nama:

| `name` | `unit` | `higher_is_better` | `is_active` | Dipakai untuk |
| --- | --- | --- | --- | --- |
| Y-Shaped Test | detik | false | false | 4 sesi tes historis dari Excel |
| T Test | detik | false | true | Pengambilan data mulai sekarang; `target_l` 10, `target_p` 11 |

Alasannya: 2,2 detik dan 10 detik mengukur hal yang beda dan tidak bisa dibandingkan. Kalau dipaksa satu item, grafik progres atlet akan menampilkan lonjakan dari 2,2 ke 10 detik seolah performanya jatuh drastis, padahal hanya alat ukurnya yang berganti. Dengan dua item, grafik Y-Shaped berhenti di sesi terakhir dan grafik T Test mulai dari nol — keduanya jujur.

Ini berarti kolom `is_active` perlu ada di `test_items`, yang belum tercantum di tabel model data dokumen rencana.

### 3b. Kolom `is_active` pada `test_items` — tambahan model data

Dokumen rencana menulis `test_items` dengan kolom `id, biomotor, name, unit, calc_type, higher_is_better, target_l, target_p`. Kasus Y-Shaped versus T Test menunjukkan perlunya satu kolom lagi:

```
is_active (boolean, default true)
```

Item yang sudah tidak dipakai disembunyikan dari form input tapi tetap muncul di grafik historis. Tanpa ini, satu-satunya cara menghentikan sebuah item adalah menghapusnya, yang ikut menghapus data lamanya.

### 3. Satuan 1 Leg Balance: menit, target 1 menit

Nilai berkisar 0,02 sampai tepat 1,00 dengan benchmark 1. Konsisten dengan satuan **menit** dan target 60 detik (0,02 menit = 1,2 detik; 1,00 = 60 detik). Pertanyaan terbuka soal satuan ini bisa ditutup dengan konfirmasi singkat ke klien.

Usulan untuk sistem: pelatih menginput **detik**, sistem menyimpan detik, tampilan boleh menit. Menyimpan detik menghindari pembulatan dan lebih mudah dibandingkan antar sesi. Data historis dari Excel dikali 60 saat impor.

Diambil sebagai keputusan kerja; tetap dikonfirmasi ke klien bersama daftar di akhir dokumen.

### 4. Empat kesalahan rumus — semuanya terkonfirmasi di file

| # | Sel | Isi | Masalah |
| --- | --- | --- | --- |
| 1 | `BB4` | `=AW4/BA4` | %Performance Vertical Jump Test 4 dibagi `BA4` (kolom %Performance Test 3), bukan benchmark `AX4`. Seharusnya `=AW4/$AX4` |
| 2 | `GQ4` | `=AVERAGE(GM4,FE4,CK4,CB4,BS4,BJ4,BA4,FE4...)` | `FE4` muncul dua kali, jadi RAST dihitung ganda di %Overall Test 3 |
| 3 | `GT4`–`GV4` | `=RANK(GO4,$GO$4:$GO$10,0)`, `$GV$4:$GW$11` | Rentang RANK berhenti di baris 10 atau 11, padahal data sampai baris 28. Atlet di luar rentang tidak ikut diurutkan dan peringkat jadi salah |
| 4 | `E4`, `D4` (sheet 1 RM) | `=DATEDIF(D4,TODAY(),"y")` | Usia berubah tiap file dibuka, jadi usia pada tanggal tes tidak bisa direproduksi |

Nomor 1 sampai 3 ada di kolom Benchmark, %Performance, %Overall, dan Peringkat — semuanya **di luar cakupan** AMS atas permintaan klien, jadi tidak terbawa ke sistem. Tetap layak diberitahukan karena rumus yang sama mungkin dipakai di naskah tesis.

Nomor 4 ditangani sistem dengan menyimpan `birth_date` dan menghitung usia pada `test_date`, bukan pada hari file dibuka.

### 5. Rekap absensi bulanan ada di file tapi tidak diimpor

Kolom GY sampai HT memuat `SAKIT`, `IZIN`, `ALFA`, `HADIR`, dan persentase kehadiran untuk tiga periode, plus persentase per bulan April sampai September. Sesuai rencana, data ini **tidak diimpor**: kehadiran dihitung otomatis dari modul sesi latihan. Perlu dipastikan ke klien apakah rekap historis ini masih dibutuhkan sebagai data awal.

### 6. Tabel kalkulator persentase beban di luar cakupan

Kolom 95% sampai 50% di tabel sheet `1 RM` adalah resep beban latihan, bukan hasil tes (kolom 100% tetap hasil tes, lihat bagian 1). Dokumen rencana sudah menempatkan "kalkulator persentase beban latihan" di luar cakupan. Dicatat di sini supaya tidak ikut terbawa saat impor historis (P7).

## Dampak ke rencana pengerjaan

1. **P3 Tes fisik** — master `test_items` memuat dua item agility: `Y-Shaped Test` (tidak aktif, untuk data historis) dan `T Test` (aktif, target 10 detik putra dan 11 detik putri).
2. **P3** — tabel `test_items` menambah kolom `is_active`.
3. **P3** — satuan 1 Leg Balance ditetapkan detik di database; data historis dikali 60 saat impor.
4. **P7 Impor historis** — dari sheet `1 RM`, impor hanya nilai 100% tiap tabel atlet (lihat bagian 1).
5. **Tidak ada dampak ke P0 sampai P2 dan P4 sampai P6.** Jadwal sprint versi sempro tidak berubah.

## Daftar konfirmasi ke klien

Dikumpulkan di satu tempat, ditanyakan setelah versi sempro jalan, bukan sekarang. Urutan dari yang paling memengaruhi keabsahan data tesis.

| # | Hal | Yang perlu dipastikan | Kenapa penting |
| --- | --- | --- | --- |
| 1 | Dua kelompok tabel 1RM | Tabel kiri (Epley) dan kanan (Brzycki) itu dua kali tes yang berbeda? Kapan masing-masing? | Menentukan jadi satu atau dua sesi tes. Pertanyaan lama soal placeholder dicabut |
| 2 | Data tes yang kosong | Sel kosong di Test 2 dan Test 3 (Balance, Vertical Jump, Y-Shaped, RAST): atlet tidak hadir, tes tidak dilakukan, atau belum diinput? | Menentukan apakah ditampilkan "belum ada data" atau "tidak ikut tes" |
| 3 | Delapan atlet tanpa profil | Baris 12–19: putra semua? Nama lengkap, tanggal lahir, posisi, dan tinggi? Masih aktif? | Tanpa gender, hampir semua tesnya tidak dinilai terhadap target, jadi rerata tim tampak lebih rendah |
| 4 | Transisi Y-Shaped ke T Test | Data Y-Shaped historis tetap ditampilkan atau disembunyikan sama sekali? | Memengaruhi tampilan grafik agility |
| 5 | Satuan 1 Leg Balance | Konfirmasi detik dengan target 60 detik | Sudah jelas dari data, butuh persetujuan saja |
| 6 | Rekap kehadiran historis | Angka April sampai September di Excel perlu diimpor sebagai data awal, atau kehadiran mulai dari nol di sistem? | Menentukan apakah P7 menambah satu importer lagi |
| 7 | Empat kesalahan rumus | Beri tahu klien supaya tidak terpakai di naskah tesis | Nilai tambah; semuanya di luar cakupan sistem |
| 8 | Daftar tes final | Semua item di Excel, atau sebagian saja untuk tesis? | Menentukan isi master `test_items` |
| 9 | Benchmark | Tampil sebagai garis acuan di grafik, atau dihilangkan sama sekali? | Kolom `target_l` dan `target_p` sudah disiapkan |
| 10 | Kuesioner readiness | Lima indikator rancangan awal, atau instrumen lain dari literatur klien? | Mengunci isi kuesioner sebelum pengambilan data |

Nomor 1 sampai 4 muncul dari pembacaan file ini. Nomor 5 sampai 10 sudah ada di dokumen rencana dan dibawa ke sini supaya satu daftar saja yang dipakai saat menghubungi klien.

## Riwayat keputusan

| Tanggal | Keputusan | Sumber |
| --- | --- | --- |
| 21 Nov 2026 | Item agility diganti ke T Test, target putra 10 detik dan putri 11 detik | Klien, lewat chat |
| 21 Nov 2026 | Data Excel diambil apa adanya dulu, termasuk kolom 1RM; konfirmasi menyusul | Aulia |
| 21 Nov 2026 | Y-Shaped Test dan T Test jadi dua item terpisah, bukan satu item yang berganti nama | Aulia, usulan dari dokumen ini |
| 21 Nov 2026 | 1 Leg Balance disimpan dalam detik | Aulia, usulan dari dokumen ini |
| 26 Des 2026 | Target putra dan putri dipisah sesuai kolom Benchmark; jumlah atlet dibetulkan menjadi 21 | Pemeriksaan ulang file |
| 26 Des 2026 | Data awal diimpor lewat `tes:impor-takraw`, lihat bagian di bawah | Aulia |
| 26 Des 2026 | Temuan "1RM atlet lain diturunkan dari baris 4" dicabut karena salah baca | Pemeriksaan ulang file |

## Impor data awal (26 Desember 2026)

Perintah `php artisan tes:impor-takraw "<berkas>.xlsx"` memindahkan isi file ini ke database yang masih kosong. Database yang sudah berisi ditolak, jadi data contoh tidak tercampur. Tambahkan `--dry-run` untuk melihat hasilnya tanpa menulis.

- **Yang masuk:** 21 atlet, 4 sesi tes, 47 data berat badan, 534 hasil tes. Semuanya dicocokkan ulang dengan file asli; tidak ada yang berbeda.
- **Tanggal** tidak ada di file. Bawaannya perkiraan (15 Januari, April, Juli, Oktober 2026) dan ditandai di nama sesinya. Tanggal asli diberikan lewat `--tanggal`, atau diubah di halaman tes.
- **Berat badan** dibulatkan ke satu desimal (aturan sistem). Selisih RAST paling besar 0,08 persen dari angka Excel.
- **Nol:** 0 repetisi disimpan sebagai hasil, 0 menit pada balance dilewati (sel AI22).
- **1RM:** hanya tabel kiri (Epley) yang namanya pasti milik satu atlet, 6 dari 12 tabel, masuk ke tes terakhir. Enam tabel lain (sel I18, I48, I63, I108, I138, I168) menunggu kepastian pemiliknya, lalu dipasangkan dengan `--pasangkan=SEL:KODE`. Tabel kanan (Brzycki) belum diimpor.
- **Belum bisa disimpan:** berat 4 atlet tanpa tinggi badan (sel K13, K14, K15, K18). Daya RAST 4 atlet tanpa berat badan pada tes itu dihitung otomatis begitu beratnya diisi.
