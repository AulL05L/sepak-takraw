# Desain — Benchmark, Heatmap Tim, Profil Atlet, dan Halaman Kekuatan

Tanggal: 27 November 2026 · Target demo: akhir November 2026
Cakupan: tiga halaman baru plus dukungan benchmark · estimasi 22 jam
Status: **sudah ditinjau, menunggu persetujuan Aulia.** Belum ada kode dari
dokumen ini.

Produk: **PeakLab**. Dokumen ini melengkapi `docs/desain-rilis-sempro.md`
dan **membalik K-5** di dokumen itu (lihat bagian 7).

---

## 1. Maksud dan alasannya

Brief dari Ka Naufal, 27 November 2026: pelatih butuh satu layar yang
langsung menunjukkan **siapa merah di mana**, tanpa membaca tabel; satu
halaman profil untuk bicara dengan satu atlet; dan satu halaman kekuatan
untuk menentukan beban latihan hari itu.

Kalimat kunci di brief: *"Warna sebagai bahasa utama, angka sebagai
pendukung."* Pelatih sering membukanya di lapangan, dari ponsel.

Yang berubah dari rilis sebelumnya: 21 November 2026 klien meminta
benchmark, %Performance, pembobotan, dan peringkat **dihapus** (K-5).
27 November 2026 klien memintanya **kembali**, lengkap. Dokumen ini
mencatat pembalikan itu beserta akibatnya, supaya tidak ada yang mengira
sistem kehilangan jejak keputusan.

Karena ini instrumen penelitian, aturan dari dokumen induk tetap:
**tiap angka yang tampil harus bisa dihitung ulang dengan tangan dan
hasilnya sama.**

---

## 2. Goals

1. Benchmark dari Excel klien tersimpan di `test_items` dan dipakai.
2. **Halaman ringkasan tim**: kartu angka, heatmap atlet × item, filter
   sesi tes / posisi / putra-putri.
3. **Halaman profil atlet**: radar atlet vs benchmark vs rerata tim,
   batang kanan-kiri dengan penanda asimetri, catatan otomatis.
4. **Halaman kekuatan**: kekuatan relatif (1RM ÷ berat badan), peringkat
   per gerakan dan per posisi, pemilih %1RM.
5. Jalan di 360 px tanpa geser ke samping; sasaran sentuh ≥ 44 px.
6. Tiap angka turunan punya unit test terhadap hitungan manual.
7. 492 test yang sudah ada tetap hijau.

## 3. Non-goals

- Impor data historis Excel (P7). Halaman ini jalan di atas data yang
  sudah masuk sistem, termasuk data contoh demo.
- **Peringkat gabungan lintas gerakan** (%Overall + RANK). Brief hanya
  meminta peringkat *per gerakan* dan *per posisi*. Peringkat gabungan
  adalah tempat tiga dari empat kesalahan rumus Excel berada.
- **Pembobotan antar item.** Brief tidak memintanya; K-5 menghapusnya dan
  pembalikan 27 November tidak menyebutnya. Rerata memakai bobot sama.
- Layar admin untuk mengubah benchmark. Nilainya lewat seeder.
- Ekspor, cetak, hosting.

## 4. Anti-goals

Hal yang membuat pekerjaan ini gagal meski secara teknis jalan:

1. **Layar merah seluruhnya.** Kalau hijau berarti "≥ benchmark", data
   nyata klien membuat hampir semua sel merah (bukti di 9.2). Pelatih
   membukanya sekali lalu berhenti, dan yang benar-benar perlu perhatian
   justru tenggelam.
2. **Satu angka yang mencampur satuan tanpa menyebut asalnya.** Rerata
   %Performance tim adalah angka semacam itu; ia hanya boleh tampil
   dengan keterangan dari berapa item dan berapa atlet ia dihitung.
3. **Peringkat yang terlihat seperti hasil pengukuran padahal turunan.**
   Lihat D-27.
4. **Angka yang tidak bisa dihitung ulang dengan tangan.**
5. **Warna tanpa kata.** Buta warna merah-hijau sekitar 8% laki-laki; tiap
   sel wajib punya teks atau label yang terbaca pembaca layar.

---

## 5. Batasan

- Sempro akhir November 2026; dokumen ini ditulis 27 November.
- Laravel 13 gaya atribut: `#[Fillable([...])]`, `casts()` sebagai method.
  Dilarang `$fillable`, `$guarded = []`, `$request->all()`.
- CSP `script-src 'self'`: dilarang atribut `on*=` di Blade. Pendengar
  didelegasikan di `resources/js/app.js`. Dijaga `NoInlineHandlersTest`.
- Otorisasi ganda: Policy **dan** `authorize()` di FormRequest, supaya
  peran tanpa hak menerima **403, bukan 422**.
- Palet dan token yang sudah ada di `resources/css/app.css` dipakai apa
  adanya. Hijau `#4ADE9B`, merah `#FF6B6B`, aksen `#FF6B00`.
- PHP dijalankan lewat
  `C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe`. `npm run build`
  butuh Node 22 dari `/c/laragon/bin/nodejs/node-v22.22.2-win-x64`.
- Data atlet asli tidak masuk repo. Nilai benchmark bukan data atlet, jadi
  boleh masuk kode.
- Tidak boleh menambah pustaka pihak ketiga.

---

## 6. Approaches

Tiga cara dipertimbangkan dan disampaikan ke Aulia 27 November 2026.

**A. Semua persis seperti brief, peringkat ikut.** Sekitar 20 jam.
**DIPILIH Aulia, 27 November 2026.**

**B. Semua kecuali peringkat dan kartu rerata %Performance tim.** Sekitar
15 jam. Ditolak Aulia. Alasan usulnya: peringkat dihapus klien sendiri
pada 21 November, dan peringkat 1RM berdiri di atas angka yang di Excel
tidak pernah diukur. Setelah Aulia menegaskan pilihan A, peringkat tetap
dibangun utuh, dengan keterangan asal data di layar (D-27).

**C. Hanya halaman kekuatan dan pemilih %1RM.** Sekitar 5 jam, tanpa angka
acuan baru sama sekali, paling terpakai harian. Ditolak: demo sempro
kehilangan layar yang paling menjelaskan gunanya sistem ini.

---

## 7. Keputusan

### Dari klien dan Aulia

| # | Keputusan | Sumber |
| --- | --- | --- |
| K-25 | **K-5 dibalik.** Benchmark, %Performance, dan peringkat kembali masuk cakupan | Klien lewat Aulia, 27 Nov 2026 |
| K-26 | Warna dipotong dengan **ambang persen terhadap benchmark**, bukan di 100% | Aulia, 27 Nov 2026 |
| K-27 | Cakupan penuh seperti brief, peringkat ikut | Aulia, 27 Nov 2026 |

### Keputusan rancangan saya, bisa dikoreksi

| # | Keputusan | Alasan |
| --- | --- | --- |
| D-25 | Heatmap berisi **item**, bukan kelompok biomotor | Satu warna untuk tiga item Muscle Endurance berarti merata-ratakan lintas item. Itu %Overall lewat pintu belakang. Aturan "maksimal 6 metrik" di brief diterapkan ke kartu angka, bukan ke heatmap |
| D-26 | Tujuh item 1RM **abu-abu "belum ada acuan"**, tidak ditebak | Excel klien tidak memuat benchmark 1RM. Menebaknya berarti memasukkan angka karangan ke naskah tesis |
| D-27 | Halaman kekuatan memuat **keterangan tetap di layar**: sebagian angka 1RM historis adalah turunan persentase, bukan pengukuran | Temuan paling penting di `docs/temuan-excel-klien.md`. Peringkat tetap utuh (K-27); keterangannya yang mencegah penguji menemukannya lebih dulu |
| D-28 | Satu benchmark dipakai untuk putra dan putri, **ditandai di layar** | Excel hanya punya satu angka per item. Hanya T Test terpisah (10 dan 11). Filter putra-putri tetap ada supaya efeknya terlihat |
| D-29 | BMI punya aturan warna sendiri dan **tidak masuk** rerata %Performance | BMI bukan "makin tinggi makin baik". Ia punya pita 18,7–23,8, bukan sasaran |
| D-30 | Ambang warna, ambang asimetri, dan ambang catatan otomatis **ditandai di layar sebagai belum berujukan** | Preseden K-14: ambang readiness −1,0 dan −1,5 diperlakukan begitu. Angka ini masuk naskah tesis |
| D-31 | Nilai yang tidak ada **tidak dihitung sebagai nol**; selnya kosong dan ditandai | Preseden K-17 dan `baselineUkuran()`. Nol berarti "diukur dan hasilnya nol" |
| D-32 | Benchmark disimpan lewat seeder terpisah yang **hanya mengisi yang masih `null`** | `TestItemSeeder` sengaja tidak menimpa baris yang ada, supaya nilai yang diisi operator tidak hilang |

### Keputusan dari peninjauan pembangun, 27 November 2026

Peninjau mengajukan sepuluh pertanyaan. Satu dijawab kode yang sudah ada
(D-41), sembilan sisanya diputuskan di sini.

| # | Keputusan | Alasan |
| --- | --- | --- |
| D-33 | Item bilateral jadi **dua subkolom** (Kanan, Kiri), **tidak dirata-rata**, dan tiap sisi menyumbang **satu suku sendiri** ke rerata atlet | K-19 sudah memutuskan item bilateral tidak dirata-rata, dan asimetri justru yang mau ditangkap (9.8). Merata-ratakan sisi di satu tempat dan memisahkannya di tempat lain membuat dua layar berselisih atas angka yang sama. Akibatnya heatmap punya **13 kolom** (12 nilai dari 10 item, plus BMI), dan kartu rerata berbunyi "12 nilai dari 10 item" |
| D-34 | **"Di atas benchmark"** = atlet yang rerata %Perf-nya ≥ 100%. **"Perlu perhatian"** = jumlah **atlet**, warnanya diambil dari **sel terburuknya**. BMI tidak masuk keduanya | Mencacah atlet, bukan sel: pelatih memanggil orang, bukan sel. Warna terburuk mengikuti preseden K-11 — atlet yang reratanya aman tapi satu itemnya merah tetap harus muncul. BMI di luar karena ia tidak punya %Perf (D-29) |
| D-35 | Baris = **seluruh atlet aktif** yang boleh dilihat, termasuk yang tidak ikut sesi terpilih (barisnya "belum diuji"). Penyebut kartu **hanya** atlet yang punya ≥ 1 nilai, dan kartunya menyebut angka itu | Atlet yang tidak ikut tes adalah informasi, bukan kekosongan; pelatih perlu melihat siapa yang terlewat. Tapi ia tidak boleh menarik rerata ke bawah, jadi penyebut kartu berbeda dari jumlah baris — karena itu kartunya wajib menyebutnya |
| D-36 | `gender` kosong → item itu jadi **"belum ada acuan"** untuk atlet itu dan tidak masuk reratanya | Hanya T Test yang punya dua angka (10 dan 11). Memilih `target_l` diam-diam memberi atlet bergender tidak diketahui patokan 10% lebih berat, lalu menyuntikkannya ke rerata tim |
| D-37 | Hak akses memakai **ability yang sudah ada**: `TestResultPolicy::viewTeam` untuk membuka halaman, `AthletePolicy::view` untuk menyaring baris. Tidak ada ability baru | Pelatih teknik sudah melihat data tes per atlet di halaman detail. Memberinya aturan berbeda di layar baru berarti dua jawaban untuk pertanyaan yang sama. Masuk daftar konfirmasi klien (14.7), bukan diputus sendiri secara permanen |
| D-38 | Di profilnya sendiri, **atlet tidak melihat garis rerata tim** — hanya garisnya sendiri dan benchmark. Pelatih melihat ketiganya | Tidak ada satu layar pun hari ini yang memberi atlet angka tentang atlet lain. Rerata 22 orang plus nilainya sendiri adalah satu langkah menuju menebak yang lain. Arah yang hati-hati, dan bisa dibuka lagi kalau klien mau |
| D-39 | Berat sesi itu kosong → atlet **tetap muncul** di tabel beban %1RM (beban tidak butuh berat), **tidak diperingkat** di tabel peringkat, ditulis di bawah baris berperingkat, dan **tidak masuk `n`**. Posisi kosong → keranjang **"Tanpa posisi"** | Beban = 1RM × persen, jadi berat tidak relevan di sana; menyembunyikannya justru menghilangkan atlet dari layar yang dipakai melatih. `n` harus berarti "berapa yang benar-benar diperingkat". Keranjang "Tanpa posisi" mengikuti `BiomotorController::perPosisi()` |
| D-40 | Catatan otomatis membandingkan **dua sesi terakhir yang atlet itu punya nilainya** untuk item itu. **Tidak ada pemilih sesi** di halaman detail | Pemilih sesi menambah parameter query ke halaman yang jumlah query-nya dijaga test. Sesi pembandingnya disebut namanya di teks catatan ("dari Tes 2"), jadi tidak ada yang kabur |
| D-41 | BMI memakai **`App\Support\Tests\Bmi::category()` yang sudah ada**, bukan ambang baru | Lihat 9.4. Ini jawaban kode, bukan keputusan baru |

---

## 8. Model data

Tidak ada tabel baru. Tidak ada kolom baru. Kolom `target_l` dan `target_p`
pada `test_items` sudah ada sejak P3 dan masih `null` untuk 16 dari 17 item
aktif.

### 8.1 Nilai benchmark yang diisi

Sumber: `docs/temuan-excel-klien.md` bagian "Benchmark yang terbaca di
file", dibaca langsung dari file klien 21 November 2026. `target_l` dan
`target_p` diisi **nilai yang sama** (D-28).

| Item | Nilai | Satuan sistem | Catatan |
| --- | --- | --- | --- |
| Sit and reach | 28 | cm | |
| 1 Leg Balance | **60** | detik | Excel menulis 1 (menit). Sistem menyimpan detik, jadi dikali 60 |
| Vertical jump | 70 | cm | |
| Sprint 20 m | 2,8 | detik | makin kecil makin baik |
| Push up 1 menit | 60 | repetisi | |
| Sit up 2 menit | 105 | repetisi | |
| 1 Leg Squat 1 menit | 30 | repetisi | |
| RAST 6 × 35 m | 700 | watt | |
| Bleep test | 55 | ml/kg/menit | |
| Y-Shaped Test | 2 | detik | item nonaktif; lihat catatan di bawah |
| T Test | 10 / 11 | detik | **sudah terisi** di `TestItemSeeder`, L 10 dan P 11 |

Tujuh item 1RM (Squat, Deadlift, Hip Thrust, Leg Extension, Leg Curl,
Bench Press, Lat Pull Down) tetap `null`. BMI bukan item tes; pitanya di
9.4.

**Y-Shaped Test tidak mengubah layar mana pun.** Nilainya diisi supaya
impor historis nanti (P7) punya acuannya, dan itu saja. Item nonaktif tidak
masuk heatmap, dan sparkline di dasbor Biomotor serta halaman detail
**tetap seperti sekarang**: diskalakan terhadap rentang item itu sendiri,
bukan terhadap benchmark. **K-21 tidak dibalik.** Pembangun yang menyentuh
sparkline di luar cakupan ini akan memecahkan test yang menjaganya.

Catatan mekanis: `TestItemSeeder::items()` mengetikkan kolom target sebagai
`int|null`. Benchmark 2,8 butuh `float|null`. Kolom basis datanya sudah
`decimal(8,2)`, jadi hanya tanda tangan PHP-nya yang perlu dilebarkan.

---

## 9. Rumus

### 9.1 %Performance satu nilai

Arah ikut `higher_is_better`, supaya **persen yang lebih besar selalu
berarti lebih baik** di seluruh sistem (preseden K-16):

```
higher_is_better = true   →  %Perf = nilai / benchmark
higher_is_better = false  →  %Perf = benchmark / nilai
```

Pembalikan untuk item "makin kecil makin baik" itu **disengaja dan beda
dari Excel.** Excel memakai `nilai / benchmark` untuk semua item; pada
Sprint 20 m dan Y-Shaped Test itu membuat atlet yang lebih lambat tampil
dengan persen lebih tinggi, lalu ikut dirata-ratakan ke %Overall.
Pembangun **wajib mencatat selisih ini**: angka %Performance sistem akan
berbeda dari angka di file klien untuk dua item itu.

- Benchmark `null` → tidak dihitung; sel abu-abu "belum ada acuan" (D-26).
- Nilai `null` → sel kosong "belum diuji" (D-31).
- Benchmark nol, atau nilai nol pada item "makin kecil makin baik" →
  tidak dihitung (pembagian nol).

Tanpa pembulatan di perhitungan; pembulatan hanya saat tampil, satu
desimal, koma sebagai pemisah desimal.

### 9.2 Ambang warna (K-26, D-30)

```
hijau  : %Perf ≥ 90%
kuning : 75% ≤ %Perf < 90%
merah  : %Perf < 75%
```

Alasan 90 dan 75, bukan 100: benchmark Excel adalah **sasaran cita-cita,
bukan patokan wajar.** Dibandingkan rentang nilai nyata yang terbaca di
file:

| Item | Benchmark | Nilai nyata | %Perf nyata | Yang mencapai benchmark |
| --- | --- | --- | --- | --- |
| Sprint 20 m | 2,8 detik | 2,99–3,87 | 72–94% | **tidak ada** |
| Y-Shaped Test | 2 detik | 2,14–2,79 | 72–93% | **tidak ada** |
| Vertical jump | 70 cm | 42–74 | 60–106% | satu atau dua |
| Sit and reach | 28 cm | 18–33 | 64–118% | sebagian |
| 1 Leg Balance | 60 detik | 1,2–60 | 2–100% | satu |

Dengan potongan di 100%, empat dari lima item ini merah hampir seluruhnya
(anti-goal 1). Dengan 90 dan 75, warnanya menyebar dan yang paling jauh
benar-benar menonjol.

**Dua angka ini belum berujukan** dan wajib tertulis begitu di layar
(D-30), persis seperti ambang readiness −1,0 dan −1,5.

Catatan untuk pembangun: 1 Leg Balance tetap akan hampir seluruhnya merah.
Itu bukan kesalahan ambang — 0,02 menit (1,2 detik) berdiri satu kaki
tidak masuk akal sebagai hasil pengukuran, dan kemungkinan masalah satuan
di file sumber. Masuk daftar konfirmasi klien, bukan diperbaiki diam-diam.

### 9.3 Rerata %Performance tim (kartu angka)

```
%Perf atlet = rerata %Perf seluruh NILAI yang atlet itu punya
%Perf tim   = rerata %Perf atlet, hanya atlet yang punya ≥ 1 nilai
```

"Nilai", bukan "item": item bilateral menyumbang dua suku, satu per sisi
(D-33). Dengan sepuluh item berbenchmark yang dua di antaranya bilateral,
kartunya berbunyi **"12 nilai dari 10 item"**.

Bobot sama untuk semua nilai (non-goal: pembobotan). **Tiap nilai dihitung
sekali** — di Excel, %Overall Test 3 menghitung RAST dua kali (`FE4` muncul
dua kali di `GQ4`); bug itu tidak direproduksi. BMI tidak masuk (D-29).

Kartu ini **wajib** menyebut dari berapa nilai dan berapa atlet ia
dihitung, di kartunya sendiri, bukan di catatan kaki (anti-goal 2). Angka
atlet di kartu **berbeda** dari jumlah baris tabel, karena atlet yang tidak
ikut sesi itu tetap punya baris tapi tidak punya nilai (D-35).

### 9.3.1 Dua kartu sisanya (D-34)

```
"Di atas benchmark"  = jumlah atlet yang rerata %Perf-nya >= 100%
"Perlu perhatian"    = jumlah atlet per warna, warnanya diambil
                       dari SEL TERBURUK atlet itu
```

Keduanya mencacah **atlet**, bukan sel: pelatih memanggil orang. Warna
terburuk mengikuti K-11. BMI tidak masuk keduanya (D-29), dan itu ditulis
di layar.

### 9.4 BMI (D-29)

Kolom BMI **memanggil `App\Support\Tests\Bmi::category()` yang sudah ada**
dan mewarnai hasilnya. Tidak ada ambang baru ditulis di kode halaman ini
(D-41).

```
hijau : kategori NORMAL
merah : kategori lain
```

Ini bukan hal sepele. `Bmi` memakai `18,7 <= bmi < 23,9`, bukan
`<= 23,8` seperti yang tertulis di naskah awal dokumen ini — karena file
klien hanya memberi 18,6 / 18,7 / 23,8 / 23,9 dan tidak ada BMI dua desimal
yang jatuh di celahnya. Kalau halaman ini menulis ambangnya sendiri, BMI
23,85 jadi **NORMAL di layar antropometri dan merah di heatmap**, atas
angka yang sama yang tersimpan satu kali. Itu persis kegagalan yang
menghancurkan klaim pokok instrumen ini. Satu tempat memutuskan kategori
BMI, dan tempat itu `Bmi`.

Tanpa kuning: kategori, bukan jarak ke sasaran. Kolom BMI memakai BMI pada
sesi tes yang sedang dipilih.

### 9.5 Kekuatan relatif

```
kekuatan relatif = nilai 1RM ÷ berat badan pada SESI TES ITU
```

Berat badan diambil dari `anthropometrics` sesi yang sama. Berat sesi itu
tidak ada → **tidak dihitung**, barisnya ditandai. Memakai berat dari sesi
lain menghasilkan angka yang terlihat benar tapi salah — aturan yang sama
dengan RAST (K-17).

Dua desimal saat tampil, ditulis "× berat badan".

### 9.6 Peringkat (K-27)

Per **gerakan** dan per **posisi**, dua tabel terpisah. Tidak ada peringkat
gabungan lintas gerakan (non-goal).

- Diurutkan atas kekuatan relatif, dengan kolom nilai mentah di sebelahnya.
- Hanya atlet yang punya nilai untuk gerakan itu di sesi itu; `n` ditulis.
- Nilai sama → peringkat sama, peringkat berikutnya melompat (1, 2, 2, 4).
- Peringkat per posisi dihitung **di dalam posisi**, bukan dipotong dari
  peringkat keseluruhan.
- Halaman memuat keterangan tetap D-27.

Atlet yang **berat sesi itu belum diisi** (9.5) tidak bisa diperingkat.
Ia ditulis di bawah baris berperingkat dengan alasannya, dan **tidak masuk
`n`** — `n` berarti "berapa yang benar-benar diperingkat" (D-39). Atlet
tanpa posisi masuk keranjang **"Tanpa posisi"**, seperti
`BiomotorController::perPosisi()`.

### 9.7 Pemilih %1RM

Pelatih memilih persen; tabel menampilkan beban tiap atlet.

```
beban = 1RM × persen
```

Pilihan persen: 95, 90, 85, 80, 75, 70, 65, 60, 55, 50 — sama dengan kolom
Y sampai AK sheet `1 RM` klien. Default 70%.

Satu desimal, **tanpa pembulatan ke kelipatan piringan**. Pembulatan ke
2,5 kg adalah keputusan melatih, bukan keputusan sistem, dan angka ini
dikutip di naskah.

Dikerjakan tanpa JavaScript yang menghitung: persen adalah parameter
query, server yang menghitung. Alasannya CSP, dan supaya pilihan pelatih
bisa ditautkan.

### 9.8 Asimetri kanan-kiri (D-30)

Tiga item bilateral: 1 Leg Balance, 1 Leg Squat 1 menit, 1RM Leg Extension.

```
asimetri = |kanan − kiri| ÷ maks(kanan, kiri) × 100%
ditandai bila asimetri ≥ 10%
```

Hanya ketika **kedua sisi ada di sesi yang sama**. Satu sisi saja →
batangnya digambar, penandanya tidak. Pembagi adalah sisi yang lebih besar,
supaya hasilnya tidak bergantung sisi mana yang disebut dulu.

Ambang 10% belum berujukan dan ditandai di layar.

### 9.9 Catatan otomatis

Per item, membandingkan **dua sesi terakhir yang atlet itu punya nilainya**
untuk item itu — bukan dua sesi terakhir menurut kalender, dan bukan sesi
terpilih: halaman detail **tidak mendapat pemilih sesi** (D-40).

```
perubahan = (nilai baru − nilai lama) ÷ nilai lama × 100%
```

Kata ikut arah item: pada "makin kecil makin baik", angka yang mengecil
ditulis "membaik". Contoh keluaran: "Vertical jump turun 12% dari Tes 2".

- Hanya bila |perubahan| ≥ 5% (ambang, ditandai).
- Paling banyak lima catatan, yang memburuk lebih dulu, diurutkan besarnya.
- **Tidak pernah membandingkan antar item.** Tiap catatan satu item.
- Nilai lama nol → tidak ada catatan (pembagian nol).

---

## 10. Tiga halaman

### 10.1 Ringkasan tim — `/dasbor/ringkasan-tim`

```
Ringkasan tim
[Sesi: Tes 4 ▾] [Posisi: semua ▾] [Putra/putri: semua ▾]

┌ Rerata %Performance tim ─┐  ┌ Di atas benchmark ─┐
│ 84,2%                    │  │ 1 dari 22 atlet    │
│ 12 nilai dari 10 item,   │  └────────────────────┘
│ 22 atlet                 │
└──────────────────────────┘
┌ Perlu perhatian ─────────┐
│ 6 atlet merah, 9 kuning  │
└──────────────────────────┘
  Ambang 90% dan 75% belum berujukan. BMI tidak masuk ketiga kartu.

              Balance      Endurance        Strength
        BMI  Flex  Ka Ki  VJ  Spr  TT  PU  SU  Ka Ki  RAST  Bleep
  A01    ●    ●    ●  ●   ●   ●    ●   ●   ●   ●  ●    ●     ●
  A02    ●    ●    ●  ●   ●   ●    ●   ●   ●   ●  ●    ●     ●
  A21    —    —    —  —   —   —    —   —   —   —  —    —     —   belum diuji
  ...
  Kekuatan (7 item 1RM): belum ada acuan
```

- Satu baris per **seluruh atlet aktif** yang boleh dilihat, termasuk yang
  tidak ikut sesi terpilih — barisnya "belum diuji" (D-35). Pelatih perlu
  melihat siapa yang terlewat.
- **13 kolom**: 12 nilai dari 10 item, plus BMI. 1 Leg Balance dan 1 Leg
  Squat masing-masing dua subkolom Kanan dan Kiri, tidak dirata-rata
  (D-33).
- Tiap sel: warna **dan** teks persennya. Judul kolom dikelompokkan per
  biomotor untuk dibaca, tapi tiap kolom tetap satu nilai (D-25).
- Kolom "Kekuatan" tidak ada; disebut sekali di bawah tabel (D-26).
- Kode atlet menuju halaman profilnya.
- Kartu "di atas benchmark" kemungkinan besar berisi 0 atau 1 dengan
  benchmark sekarang. Itu jujur, bukan bug; kartu "perlu perhatian" yang
  memberi pelatih angka yang bisa ditindaki.
- Filter masuk query string supaya bisa ditautkan, dan **mengubah kartu
  maupun tabel** — bukan tabel saja.
- Di bawah 768 px: tabel jadi satu kartu per atlet, 13 titik warna
  bernama, tanpa geser ke samping.

### 10.2 Profil atlet

Masuk ke halaman detail atlet yang sudah ada (`/atlet/{athlete}/detail`),
sebagai bagian baru. **Grafik progres Tes 1–4 sudah ada di halaman itu dan
tidak dibangun ulang.**

Tambahannya: radar, batang kanan-kiri tiga item bilateral dengan penanda
asimetri, dan kotak catatan otomatis.

**Radar.** Dua belas sumbu, sama dengan kolom heatmap tanpa BMI (D-33),
urutannya tetap untuk semua atlet supaya bentuknya bisa dibandingkan
sekilas. Skala 0–120% supaya yang di atas benchmark terlihat. Sumbu tanpa
nilai jadi **putus, bukan nol** (D-31). Sesinya adalah **sesi terakhir yang
atlet itu punya nilainya**, dan namanya ditulis di atas radar — halaman ini
tidak mendapat pemilih sesi (D-40).

Garis yang digambar bergantung siapa yang melihat (D-38):

| Pembaca | Garis |
| --- | --- |
| Pelatih | atlet, benchmark (100%), rerata tim |
| Atlet, profilnya sendiri | atlet, benchmark (100%) |

Atlet tidak melihat rerata tim karena tidak ada satu layar pun hari ini
yang memberi atlet angka tentang atlet lain. Rerata tim yang dihitung dari
atlet **yang boleh dilihat pembacanya** juga tidak menyelesaikan ini: bagi
atlet, himpunan itu berisi satu orang — dirinya — sehingga garis "rerata
tim" jadi persis garisnya sendiri dan membingungkan. Rerata tim untuk
pelatih dihitung dari seluruh atlet aktif yang punya nilai di sesi itu, dan
jumlahnya ditulis.

Radar wajib punya padanan teks: tiap sumbu dan tiap garis yang digambar
terbaca pembaca layar, seperti `<title>` pada sparkline Biomotor. Teksnya
mengikuti garis yang benar-benar digambar — bukan menyebut rerata tim pada
layar atlet.

### 10.3 Kekuatan — `/dasbor/kekuatan`

```
Kekuatan
[Sesi: Tes 4 ▾] [Posisi: semua ▾] [Putra/putri: semua ▾]

  Sebagian angka 1RM pada data historis adalah turunan persentase
  dari satu atlet, bukan hasil pengukuran masing-masing atlet.

Beban latihan pada [70% ▾] dari 1RM
          Squat  Deadlift  Hip Thrust  Leg Ext K/Ki  ...
  A01     77,0   94,5      105,0       42,0 / 38,5
  ...

1RM Squat — peringkat              1RM Squat — per posisi
  1. A07  1,82 × BB  (110,0 kg)      Smash   1. A07  1,82 × BB
  2. A03  1,74 × BB  (103,2 kg)      Umpan   1. A12  1,66 × BB
  ...  n = 19                        Tekong  1. A05  1,58 × BB
```

Tujuh gerakan; Leg Extension dua sisi. Keterangan D-27 di atas, bukan di
bawah. Di bawah 768 px tabel beban jadi satu kartu per atlet.

---

## 11. Hak akses

Ketiga halaman memuat **data per atlet**, jadi aturannya sama dengan
halaman detail atlet, bukan dengan dasbor Biomotor:

**Tidak ada ability baru** (D-37). Membuka halaman memakai
`TestResultPolicy::viewTeam`; menyaring baris memakai `AthletePolicy::view`.

- Daftar atlet dibangun dari **Policy `view` pada Athlete**, disaring di
  **query**, bukan di Blade. Heatmap yang disaring di tampilan tetap
  mengirim baris yang tidak boleh dilihat ke HTML.
- Peran manajemen menerima **403** (CB-4: manajemen tidak melihat data per
  atlet). Test wajib mengirim badan permintaan yang tidak sah, supaya
  kebocoran muncul sebagai 422 dan terlihat.
- Peran atlet menerima 403 di ringkasan tim dan kekuatan; profil hanya
  dirinya sendiri, tanpa garis rerata tim (D-38).
- Pelatih teknik lolos, sama seperti ia sudah lolos di halaman detail
  atlet. Masuk daftar konfirmasi klien (14.7), karena halaman kekuatan
  memuat resep beban latihan, bukan hanya bacaan.
- D-1 tidak tersentuh: tidak ada data keluhan di ketiga halaman ini.

**Peringatan yang dibawa dari `BiomotorController::perPosisi()`:** agregat
per posisi di sana aman **justru karena** manajemen menerima 403 dan
penindasan saling melengkapi tidak pernah dibangun. Tabel peringkat per
posisi di halaman kekuatan mewarisi peringatan yang sama. Kalau suatu saat
halaman itu dibuka untuk manajemen, penindasan saling melengkapi harus
dibangun lebih dulu — bukan sesudahnya.

Nav hanya menampilkan tautan yang perannya berhak.

---

## 12. Jumlah query

Jumlah query **tetap**, berapa pun banyaknya atlet, item, dan sesi: satu
untuk item, satu untuk sesi, satu untuk atlet (sudah tersaring Policy),
satu untuk hasil tes sesi itu, satu untuk antropometri sesi itu. Pola dan
penjagaannya sama dengan
`AthleteDetailTest::test_jumlah_query_tetap_berapa_pun_data`.

---

## 13. Yang diserahkan ke pembangun

- Nama kelas, berkas, dan rute, mengikuti pola yang sudah ada.
- Letak persis kelas hitung %Performance. Usul: `app/Support/Benchmark/`,
  sejajar `app/Support/Biomotor/`.
- Bentuk HTML heatmap (tabel dengan `scope`, atau grid dengan `role`),
  selama tiap sel punya teks dan bukan hanya warna.
- Pustaka radar: tidak ada. Digambar sebagai SVG sendiri, seperti
  `Sparkline`.
- Urutan kolom heatmap. Usul: mengikuti `test_items.order`.

## 14. Yang masih menunggu klien

1. **Benchmark tujuh item 1RM.** Tanpa ini kolom Kekuatan di heatmap kosong
   permanen.
2. **Benchmark terpisah putra dan putri.** Satu angka untuk keduanya
   dipakai sementara (D-28).
3. **Satuan 1 Leg Balance.** 0,02 menit tidak masuk akal sebagai
   pengukuran; kemungkinan masalah di file sumber.
4. **Ambang 90% dan 75%** (K-26), **10%** asimetri, **5%** catatan
   otomatis — ketiganya belum berujukan dan masuk naskah tesis.
5. **Asal angka 1RM** di sheet `1 RM` (temuan paling penting 21 November).
6. Apakah %Performance di naskah tesis sudah ditulis memakai rumus Excel.
   Untuk Sprint 20 m dan Y-Shaped Test, angka sistem akan **berbeda** (9.1).
7. **Apakah pelatih teknik boleh membuka halaman kekuatan**, yang memuat
   resep beban latihan per atlet dan peringkat, bukan hanya bacaan tim.
   Sementara: boleh, mengikuti hak yang sudah ia punya di halaman detail
   atlet (D-37).
8. **Apakah atlet boleh melihat rerata tim** di radar profilnya sendiri.
   Sementara: tidak (D-38).
9. **Bagaimana memperlakukan atlet yang `gender`-nya belum diisi** pada T
   Test, satu-satunya item dengan benchmark terpisah. Sementara: itemnya
   jadi "belum ada acuan" untuk atlet itu (D-36).
