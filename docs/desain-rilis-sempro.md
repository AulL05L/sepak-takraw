# Desain Rilis Sempro — AMS Sepaktakraw

Tanggal: 22 November 2026 · Target demo: akhir November 2026
Cakupan: paket P2, P3, P4 (sisa), P5, P6 · sekitar 35 jam dalam 8 hari
Status: **sudah ditinjau, menunggu persetujuan Aulia.** Belum ada kode dari dokumen ini.

**Nama produk: PeakLab.** Nama itu diberikan klien dan dipakai di seluruh layar aplikasi (judul halaman dan merek di kepala halaman, lewat `config('app.name')`). Judul dokumen-dokumen yang sudah beredar ke klien, termasuk dokumen ini dan temuan Excel, sengaja TIDAK diganti: mengganti nama di dokumen yang sudah terkirim akan membuat dua versi dokumen yang sama beredar bersamaan. Layar masuk tetap menyebut PPLM Sepaktakraw DKI Jakarta sebagai keterangan skuad.

Dokumen ini menggantikan bagian "versi sempro" di Claude Doc "Rencana Pengerjaan AMS Sepaktakraw" pada tiga titik yang disebut di bagian Keputusan. Selebihnya rencana itu tetap berlaku.

---

## 1. Maksud dan alasannya

Ka Naufal memakai aplikasi ini sebagai **instrumen penelitian tesis S2 Ilmu Keolahragaan**, objeknya atlet PPLM Sepaktakraw DKI Jakarta. Di seminar proposal akhir November ia duduk di depan penguji dengan laptop Aulia dan sekitar sepuluh menit.

Yang harus bisa ia tunjukkan, kata Aulia: **keseluruhan — input fisik atlet, monitoring fisik atlet, dan readiness.**

Itu mengubah satu hal dari rencana lama. Rencana lama memangkas versi sempro dengan menunda tipe hitung `rast`, `bleep`, dan `epley` ke versi final. Tapi ketiganya justru yang membuat Excel klien terasa berkapasitas penuh: RAST power, VO2max, estimasi 1RM. Demo tanpa ketiganya akan terlihat seperti versi sederhana dari berkas yang sudah ia punya.

Karena ini instrumen penelitian, bukan aplikasi produk, **angka yang tampil harus bisa dihitung ulang dengan tangan dan hasilnya sama.** Penguji akan bertanya dari mana sebuah angka berasal. "Dihitung aplikasi" bukan jawaban.

---

## 2. Goals

1. Empat modul berjalan utuh dari input sampai tampil: antropometri, tes fisik, training load, readiness.
2. Tes fisik memuat **lima tipe hitung** (`single`, `bilateral`, `rast`, `bleep`, `epley`) dan **17 item aktif** dari sembilan kelompok biomotor Excel klien, plus 1 item nonaktif. Daftar persisnya di bagian 8.1.
3. Dua dasbor pelatih: **Hari Ini** (readiness tim) dan **Biomotor** (fisik tim).
4. Demo berjalan dari laptop dengan data contoh tersamar 4 minggu, tanpa error.
5. Tiap angka turunan punya unit test yang membandingkannya dengan hasil Excel atau hitungan manual.

## 3. Non-goals

Di luar rilis ini, sudah ada paketnya sendiri:

- Impor historis Excel (P7), ekspor CSV dan Excel (P9), laporan cetak (P10), dashboard per posisi lengkap (P8).
- Body map nyeri otot dan rekomendasi recovery — tambahan berbayar yang belum dipesan klien.
- Hosting dan deploy. Sempro didemokan dari laptop.
- **Layar admin untuk ambang readiness.** Ambang diubah lewat seeder atau `tinker` sampai setelah sempro. Layar pengaturan berikut validasi, Policy, dan jejak auditnya sekitar 2–3 jam, dan dalam 35 jam tanpa slack itu harus memangkas yang lain. K-14 tetap dipenuhi lewat label di layar readiness.
- Benchmark, %Performance, pembobotan, dan peringkat — **dihapus atas permintaan klien** (K-5). **Dibalik oleh K-25, 27 Nov 2026**: benchmark dan %Performance kembali, lihat docs/superpowers/specs/2026-11-27-benchmark-heatmap-kekuatan-design.md.

## 4. Anti-goals

Hal yang membuat rilis ini gagal meski secara teknis jalan:

1. **Dasbor menampilkan hijau saat belum ada baseline.** Sebelum 14 entri tidak ada pembanding; hijau di situ adalah kebohongan ke pelatih.
2. **Angka yang tidak bisa direproduksi manual.** Kalau penguji tidak bisa mengecek satu angka dengan kalkulator, instrumennya tidak bisa dipertahankan.
3. **Catatan keluhan atau data kesehatan terlihat pelatih teknik**, termasuk lewat endpoint JSON grafik, atau tercatat di log.
4. **Nama asli atlet muncul di mana pun** di dalam repo.
5. **Demo rusak di depan penguji** karena satu data tidak lengkap — misalnya RAST tanpa berat badan sesi itu.
6. **Angka ambang tanpa rujukan masuk ke naskah tesis** tanpa ada yang sadar bahwa itu usulan developer.

---

## 5. Batasan

| Batasan | Akibatnya pada rancangan |
| --- | --- |
| 8 hari, ~35 jam, satu orang, tanpa slack | Tidak ada waktu untuk menulis ulang. Pola yang sudah ada di P1 dipakai lagi apa adanya |
| Laravel 13, PHP 8.3, tanpa paket runtime baru tanpa izin | Grafik digambar sebagai SVG inline, bukan Chart.js |
| CSP `script-src 'self'` | Tidak ada handler inline. Interaksi pakai `data-*` plus listener di `resources/js/app.js` |
| PHP dan Node harus biner Laragon | Semua perintah memakai path lengkap sampai PATH mesin dibereskan |
| T-1 (instrumen kuesioner) dan T-2 (ambang z) belum dijawab klien | Dibangun dengan nilai sementara yang **ditandai di layar**, ditukar lewat tabel `settings` dan menu admin tanpa ubah kode |
| 24 atlet, 5 sesi tes, 1 entri/hari | Tidak ada masalah skala. Tidak perlu cache, antrean, atau paginasi |
| Timezone `Asia/Jakarta` | Sudah dipasang. Tanggal entri memakai hari WIB |

---

## 6. Approaches

Tiga cara dipertimbangkan pada 22 November 2026.

**A. Urutan rencana jalan terus, ambang diisi angka sementara.** ← **dipilih**
P4 dibangun penuh sekarang karena hanya dua hal yang butuh jawaban klien, dan keduanya data, bukan kode: teks pertanyaan (lewat menu admin yang sudah jadi) dan angka ambang (satu baris di `settings`). Kelima tipe hitung masuk. Sekitar 35 jam.
Trade-off: padat, tanpa slack, tapi tidak ada hari yang menganggur menunggu klien dan keempat modul utuh berikut rumus turunannya.

**B. Sama, tapi item tesnya dipangkas.**
Tanya klien dulu mana dari 12 item yang benar-benar masuk tesis. Kalau tujuh, P3 turun dari 9 jam ke 5.
Trade-off: hemat 4 jam, tapi menambah satu lagi hal yang menunggu jawaban klien, dan pertanyaan itu sudah lama belum dijawab. **Disimpan sebagai katup**: kalau 26 November meleset, pangkas item di sini.

**C. Semua layar ada, rumus turunan menyusul setelah sempro.**
Sekitar 22 jam. **Ditolak**: monotony, strain, fatigue index, dan z-score baseline adalah isi tesisnya. Demo yang layarnya lengkap tapi angkanya kosong justru mengundang pertanyaan yang tidak bisa dijawab.

---

## 7. Keputusan yang sudah diambil

### Dari Aulia dan klien

| # | Keputusan | Sumber |
| --- | --- | --- |
| K-1 | `rast`, `bleep`, `epley` **naik ke sempro**, tidak lagi ditunda ke versi final | Aulia, 22 Nov 2026 — mengubah rencana lama |
| K-2 | Urutan paket tetap: P4 → P5 → P2+P3 → P6 | Aulia, 22 Nov 2026 |
| K-3 | Item agility diganti ke **T Test**, target 10 detik putra dan 11 detik putri | Klien, 21 Nov 2026 |
| K-4 | Data Excel diambil apa adanya dulu, termasuk kolom 1RM yang bermasalah | Aulia, 21 Nov 2026 |
| K-5 | Tanpa benchmark, %Performance, pembobotan, dan peringkat. **Dibalik oleh K-25 (27 Nov 2026)** | Klien, 21 Nov 2026 |

### Keputusan rancangan saya, bisa dikoreksi

| # | Keputusan | Alasan |
| --- | --- | --- |
| K-6 | Y-Shaped Test dan T Test jadi **dua item terpisah** di `test_items`, yang lama `is_active = false` | 2,2 detik dan 10 detik bukan besaran yang sama. Satu item akan menampilkan lonjakan seolah performa jatuh |
| K-7 | Readiness memakai **snapshot saat menulis**: skor, baseline, z, status, dan `rule_version` disimpan di baris entri | Status yang dilihat pelatih tanggal tertentu harus bisa ditampilkan ulang persis, berbulan kemudian |
| K-8 | Jendela baseline **[D−28, D−1]**, tidak termasuk hari ini, minimal 14 entri | Skor hari ini yang ikut jadi pembandingnya sendiri meredam sinyal yang mau ditangkap |
| K-9 | Di bawah 14 entri statusnya `belum_ada_baseline`, **abu-abu, bukan hijau** | Anti-goal nomor 1 |
| K-10 | Simpangan baku di bawah 0,1 dianggap 0,1 | Atlet yang menjawab sama 14 hari berturut-turut membuat z jadi pembagian nol |
| K-11 | Status warna = **yang terburuk dari tiga sinyal**: z keseluruhan, pertanyaan tunggal terendah, dan keluhan | Atlet yang skor reratanya aman tapi menandai nyeri hebat tetap harus muncul merah |
| K-12 | Kolom keluhan dilayani **dua API Resource terpisah**, bukan satu Resource bercabang | Satu kondisi salah ketik di Resource bercabang langsung membocorkan data kesehatan |
| K-13 | Entri readiness menyimpan `filled_by_user_id` dan `filled_by_self` | Jawaban yang diisikan pelatih dari ingatan atlet tidak setara dengan jawaban atlet sendiri. Penguji bisa menanyakan proporsinya |
| K-14 | Ambang `z_yellow` −1,0 dan `z_red` −1,5 dipakai sementara, **ditandai di layar** sebagai belum berujukan | Angka ini masuk naskah tesis. Tidak boleh lewat diam-diam |
| K-15 | Kuesioner sementara memakai lima indikator rancangan awal, ditandai di layar | Strukturnya sudah berbasis data; menukar isinya nanti tidak butuh ubah kode |
| K-16 | Batang grafik selalu berarti "makin tinggi makin baik"; arah per item disesuaikan | Enam dari 12 item membaik saat angkanya mengecil. Tanpa penyesuaian, sebaris kartu tidak terbaca sekali lihat |
| K-17 | RAST tanpa berat badan sesi itu **tidak dihitung**, barisnya ditandai | Memakai berat sesi lain menghasilkan angka yang terlihat benar tapi salah. Di Excel ini tidak terlihat karena rumusnya tetap mengeluarkan angka |
| K-18 | Satu grafik satu item | Satuan tiap item berbeda dan tidak bisa berbagi sumbu setelah %Performance dihapus |
| K-19 | Tujuh item 1RM dipisah; item bilateral digambar dua garis, bukan dirata-rata | Lihat 8.1 |
| K-20 | Tabel `rule_versions` menyimpan snapshot ambang per versi | Lihat bagian 8 |
| K-21 | Sparkline di dasbor Biomotor adalah **rerata tim per item**, diskalakan terhadap rentang item itu sendiri lintas sesi | Tidak ada perbandingan antar atlet maupun antar item di satu grafik, jadi normalisasi per item aman. Memakai `target_l`/`target_p` ditolak: itu benchmark lewat pintu belakang, yang dihapus K-5 |
| K-22 | Berat badan yang diinput belakangan **memicu hitung ulang otomatis** baris RAST sesi itu lewat observer pada `Anthropometric`, dan layar input menandai baris yang masih tertunda | Tanpa keduanya, angka RAST diam-diam kosong sampai demo. Anti-goal 5 menyebut kasus ini persis |
| K-23 | Layar admin ambang tidak masuk rilis ini | Lihat Non-goals |
| K-24 | Unit test memakai input buatan; verifikasi terhadap Excel asli dijalankan lokal, hasilnya dicatat, datanya tidak masuk repo | Lihat bagian 9 |

---

## 8. Model data

Yang sudah ada: `users`, `athletes`, `consents`, `settings`, `audit_logs`, `readiness_questionnaires`, `readiness_questions`.

### P4 — readiness (sisa)

```
readiness_entries
  id, athlete_id, entry_date, questionnaire_id,
  complaint (bool), complaint_note (text null),
  score (decimal 4,2),
  baseline_mean (decimal 4,2 null), baseline_sd (decimal 4,2 null), baseline_n (int),
  z_score (decimal 5,2 null),
  status (enum: hijau, kuning, merah, belum_ada_baseline),
  status_tanpa_keluhan (enum sama),   -- D-1, disajikan ke pelatih teknik dan manajemen
  rule_version (int),
  filled_by_user_id, filled_by_self (bool),
  timestamps
  UNIQUE (athlete_id, entry_date)
  INDEX (athlete_id, questionnaire_id, entry_date)
  INDEX (entry_date, status)

readiness_answers
  id, entry_id, question_id, value (int), timestamps
```

### P2 — antropometri

```
test_sessions
  id, label, test_date, timestamps

anthropometrics
  id, athlete_id, test_session_id, height_cm, weight_kg, bmi (decimal 4,1), timestamps
  UNIQUE (athlete_id, test_session_id)
```

### P3 — tes fisik

```
test_items
  id, biomotor, name, unit, calc_type (enum lima nilai),
  higher_is_better (bool), target_l (null), target_p (null),
  is_active (bool), order, timestamps

test_results
  id, test_session_id, athlete_id, test_item_id,
  side (string, default ''),            -- 'kanan', 'kiri', atau '' untuk non-bilateral
  inputs (json), value (decimal 8,2 null), extra (json null),
  timestamps
  UNIQUE (test_session_id, athlete_id, test_item_id, side)
```

`side` memakai string kosong, bukan `NULL`, karena MySQL dan SQLite menganggap dua `NULL` berbeda sehingga kunci unik tidak akan mencegah baris ganda pada item non-bilateral.

### 8.1 Daftar item tes

Diambil dari Excel klien. BMI tidak ada di sini; ia hidup di `anthropometrics`.

| # | Biomotor | Item | `calc_type` | Satuan | Arah |
| --- | --- | --- | --- | --- | --- |
| 1 | Flexibility | Sit and reach | single | cm | tinggi baik |
| 2 | Balance | 1 Leg Balance | bilateral | detik | tinggi baik |
| 3 | Leg Power | Vertical jump | single | cm | tinggi baik |
| 4 | Speed | Sprint 20 m | single | detik | rendah baik |
| 5 | Agility | T Test | single | detik | rendah baik |
| 6 | Muscle Endurance | Push up 1 menit | single | repetisi | tinggi baik |
| 7 | Muscle Endurance | Sit up 2 menit | single | repetisi | tinggi baik |
| 8 | Muscle Endurance | 1 Leg Squat 1 menit | bilateral | repetisi | tinggi baik |
| 9 | Anaerobic Endurance | RAST 6 × 35 m | rast | watt | tinggi baik |
| 10 | Aerobic Endurance | Bleep test | bleep | ml/kg/menit | tinggi baik |
| 11 | Strength | 1RM Squat | epley | kg | tinggi baik |
| 12 | Strength | 1RM Deadlift | epley | kg | tinggi baik |
| 13 | Strength | 1RM Hip Thrust | epley | kg | tinggi baik |
| 14 | Strength | 1RM Leg Extension | epley (bilateral) | kg | tinggi baik |
| 15 | Strength | 1RM Leg Curl | epley | kg | tinggi baik |
| 16 | Strength | 1RM Bench Press | epley | kg | tinggi baik |
| 17 | Strength | 1RM Lat Pull Down | epley | kg | tinggi baik |
| — | Agility | Y-Shaped Test | single | detik | rendah baik · `is_active = false` |

Tujuh item 1RM dipisah, bukan satu item dengan delapan sub-nilai, supaya aturan "satu grafik satu item" (K-18) tetap berlaku: squat 85 kg dan bench press 67 kg tidak berbagi sumbu meski satuannya sama kilogram.

Item bilateral menyimpan dua baris, `side` `kanan` dan `kiri`. Di grafik progres keduanya digambar sebagai **dua garis**, bukan dirata-rata: selisih kanan dan kiri justru sering jadi temuannya.

### Riwayat aturan perhitungan

```
rule_versions
  id, version (int unique), settings (json), note, created_by, created_at
```

`rule_version` di baris entri menunjuk ke sini. Tanpa tabel ini, mengubah `readiness.z_red` dari −1,5 ke angka berujukan membuat status lama tidak bisa lagi **dijelaskan**, padahal justru itu alasan K-7 ada. Satu baris baru dibuat tiap kali ambang readiness berubah, berisi snapshot seluruh kunci `readiness.*` saat itu.

### P5 — training load

```
training_sessions
  id, session_date, type, planned_minutes, created_by, timestamps

session_participations
  id, session_id, athlete_id,
  attendance (enum: hadir, sakit, izin, alfa),
  duration_min (null), rpe (tinyint null), load_au (int null),
  timestamps
  UNIQUE (session_id, athlete_id)
```

---

## 9. Rumus

Semuanya sudah diverifikasi terhadap Excel klien sel per sel; lihat `docs/temuan-excel-klien.md`.

```latex
\text{BMI} = \frac{\text{berat}}{(\text{tinggi}/100)^2}
\qquad \text{Rendah} < 18{,}7 \le \text{Normal} \le 23{,}8 < \text{Tinggi}
```

```latex
P_i = \frac{\text{berat} \times 35^2}{t_i^{3}}
\qquad
\text{FI} = \frac{P_{\max} - P_{\min}}{\sum_{i=1}^{6} t_i}
```

```latex
\text{VO}_2\text{max} = 3{,}46 \times \left(L + \frac{S}{L \times 0{,}4325 + 7{,}0048}\right) + 12{,}2
```

```latex
\text{1RM} = \text{beban} \times (1 + 0{,}0333 \times \text{repetisi})
```

```latex
v'_i = \begin{cases} v_i & \text{higher\_is\_better} \\ (\text{skala}_{\max} + \text{skala}_{\min}) - v_i & \text{sebaliknya} \end{cases}
\qquad
\text{skor} = \frac{1}{n}\sum v'_i
\qquad
z = \frac{\text{skor} - \mu_{28}}{\max(\sigma_{28},\ 0{,}1)}
```

```latex
\text{beban} = \text{durasi} \times \text{RPE}
\qquad
\text{monotony} = \frac{\overline{\text{beban harian}}}{\sigma_{7}}
\qquad
\text{strain} = \text{total mingguan} \times \text{monotony}
```

ACWR tampil setelah 4 minggu data; sebelum itu kolomnya berisi "belum", bukan nol.

### Kesepakatan perhitungan training load

Rumus di atas tidak menentukan sendiri apa yang terjadi pada hari tanpa latihan. Yang dipakai, mengikuti Foster:

1. **Hari tanpa sesi masuk sebagai beban 0**, dan ikut dihitung di ketujuh titik. Monotony memang mengukur keseragaman beban; mengeluarkan hari libur menghapus justru variasi yang mau diukur.
2. **Kehadiran `sakit`, `izin`, dan `alfa` juga beban 0** untuk atlet itu, meski sesinya ada.
3. **Dua sesi dalam satu hari dijumlahkan** jadi satu beban harian sebelum masuk hitungan.
4. **σ₇ memakai simpangan baku populasi** (pembagi n), bukan sampel.
5. **ACWR** = rerata beban harian 7 hari ÷ rerata beban harian 28 hari, rata-rata bergulir biasa, bukan EWMA.

Kelimanya keputusan saya, bukan dari klien. Angka monotony masuk naskah tesis, jadi ini ditanyakan ke klien sebagai T-6 — tapi tidak memblokir pembangunan, karena mengubahnya nanti hanya menyentuh satu kelas perhitungan.

Tambahan dari pembangunan Task 10, melengkapi lima kesepakatan di atas:

6. **Monotony tidak terdefinisi saat σ nol.** `monotony()` mengembalikan `null` saat simpangan baku populasi nol, dan pemanggil menampilkan "tidak terdefinisi", bukan angka. Beban yang sama persis setiap hari, termasuk tujuh hari istirahat penuh, membuat monotony tidak terdefinisi secara matematis; menampilkan INF atau angka pengganti akan dibaca sebagai temuan.
7. **Strain ikut `null`** karena mengalikan monotony.
8. **ACWR `null`** bila riwayat atlet kurang dari 28 hari atau rerata kronis nol. "28 hari data" berarti baris keikutsertaan tertua atlet, berstatus apa pun, jatuh pada D−27 atau lebih awal: yang ditanyakan adalah adanya jendela pengamatan 28 hari, bukan apakah atletnya berlatih, sehingga atlet yang sakit tetap punya data bernilai nol.
9. **Batas jendela beban** inklusif di kedua ujung dan **memasukkan** hari D: akut [D−6, D], kronis [D−27, D]. Ini berbeda dari baseline readiness yang membuang D, dan memang disengaja: beban hari ini sudah selesai terjadi dan diketahui, sedangkan baseline readiness membandingkan pengisian hari ini terhadap riwayat sebelumnya sehingga tidak boleh memuat dirinya sendiri.
10. **RPE kosong pada baris `hadir` dihitung beban 0.** Sakit, izin, dan alfa selalu 0 walau RPE terisi, karena penyaringan dilakukan pada `countsAsPresent()`, bukan pada ada-tidaknya RPE.

### Angka pembanding untuk unit test

Gerbang hari 5–6 menuntut rumus cocok dengan Excel, sementara aturan privasi melarang berkas klien masuk repo. Dua lapis:

1. **Unit test di repo** memakai input buatan dengan hasil yang dihitung tangan dan ditulis di berkas test. Ini membuktikan rumusnya benar, dan boleh di-commit.
2. **Verifikasi sekali terhadap Excel asli** dijalankan lokal lewat perintah artisan yang membaca berkas dari `database/data/` (sudah di-gitignore), mencetak lulus atau gagal per item, dan tidak menyimpan apa pun. Hasilnya dicatat sebagai satu baris di dokumen ini, bukan sebagai fixture.

### Status warna

| Sinyal | Hijau | Kuning | Merah |
| --- | --- | --- | --- |
| z skor keseluruhan | z > −1,0 | −1,5 < z ≤ −1,0 | z ≤ −1,5 |
| Pertanyaan tunggal terendah | di atas `scale_min`+1 | tepat `scale_min`+1 | tepat `scale_min` |
| Keluhan | tidak ada | ada, tanpa catatan | ada, dengan catatan |

Status akhir = yang paling buruk. Semua ambang hidup di `settings` dan ikut tercatat di `rule_version`.

---

## 10. Hak akses per modul

| Modul | Atlet | Pelatih fisik | Pelatih teknik | Manajemen |
| --- | --- | --- | --- | --- |
| Isi readiness | diri sendiri | atas nama atlet | tidak | tidak |
| Lihat readiness | diri sendiri | semua | `status_tanpa_keluhan` saja | agregat tim dan per posisi |
| Antropometri dan tes fisik | lihat diri sendiri | input dan ubah | lihat | ringkasan per posisi |
| Sesi latihan dan RPE | isi RPE sendiri | kelola semua | lihat | ringkasan tim |
| Dasbor Hari Ini | pribadi | penuh | tanpa kolom keluhan | agregat tim saja |
| Dasbor Biomotor | tidak | penuh | penuh | rerata per posisi |

Dijaga Policy per model, dipanggil `authorize()` di controller **dan** di FormRequest, mengikuti pola P1.

---

## 10.1 Isi dasbor Biomotor

Sudah digambar di kanvas desain; ini isinya dalam kata.

Setelah benchmark, %Performance, pembobotan, dan peringkat dihapus (K-5), yang tersisa untuk tingkat tim adalah **arah perubahan**, bukan skor gabungan. Tidak ada agregasi lintas satuan di mana pun — agregasi lintas satuan adalah %Performance dengan nama lain.

Tiga lapis:

1. **Kartu per item**, satu untuk tiap item aktif: rerata tim pada sesi terakhir, chip perubahan terhadap sesi sebelumnya (panah + kata "membaik" atau "memburuk", lihat K-16), dan sparkline rerata tim lintas sesi (K-21).
2. **Tabel atlet × item** untuk sesi terakhir: nilai mentah per atlet, panah perubahan per sel, dan kolom kelengkapan. Menggulir di dalam kartunya, 24 baris.
3. **Rerata per posisi** Smash, Umpan, Tekong untuk sebagian item, dengan catatan tercetak bahwa jumlah orangnya timpang (7, 3, 3) sehingga angkanya gambaran, bukan pembanding setara. Nilai tertinggi per baris ditebalkan, **tanpa nomor urut**.

## 11. Urutan pengerjaan

| Hari | Tanggal | Paket | Selesai bila |
| --- | --- | --- | --- |
| 2–3 | 23–24 Nov | P4 sisa: entri harian, skor, baseline, z, status, isi atas nama atlet | Form selesai di bawah 1 menit pada layar 360 px; unit test skor dan baseline lulus |
| 4 | 25 Nov | P5: sesi latihan, kehadiran, RPE, beban, monotony, strain | Hitungan cocok dengan contoh manual 1 minggu |
| 5–6 | 26–27 Nov | P2 dan P3: antropometri, BMI, 12 item, lima tipe hitung, grafik progres | BMI, RAST, VO2max, dan Epley cocok dengan Excel untuk 13 atlet lengkap |
| 7 | 28 Nov | P6: dasbor Hari Ini dan Biomotor, detail atlet | Urutan merah, kuning, belum isi, hijau tampil benar |
| 8 | 29 Nov | Data contoh 4 minggu, uji alur, latihan demo | Demo berjalan dari laptop tanpa error |
| 9 | 30 Nov | Cadangan | — |

Katup: kalau 26 November meleset, pangkas jumlah item tes (pendekatan B), bukan rumus turunannya.

---

## 12. Data contoh untuk demo

Seeder tersamar, bukan data lapangan:

- 24 atlet A01 sampai A24, 13 profil lengkap, sudah ada.
- 5 sesi tes dengan hasil 12 item untuk 21 atlet; 3 atlet sengaja tidak lengkap supaya keadaan "tidak ikut tes" dan "belum ada berat" ikut terlihat saat demo.
- 28 hari entri readiness untuk 20 atlet; 2 atlet sengaja baru 9 entri supaya status abu-abu muncul; 2 atlet sengaja kosong hari ini supaya "belum isi" muncul.
- 20 sesi latihan dengan kehadiran dan RPE, cukup untuk monotony dan strain, belum cukup untuk ACWR.

Angka dibuat masuk akal secara keolahragaan, tapi **tidak diambil dari atlet sungguhan.**

---

## 13. Yang diserahkan ke pembangun

- Struktur komponen Blade dan pemecahan partial.
- Cara menggambar grafik: SVG inline langsung di Blade, atau satu view component pembantu.
- Organisasi berkas test, selama tiap rumus punya unit test dan tiap peran punya feature test.
- Nama rute dan nama kelas selama mengikuti pola P1.
- Urutan kolom di tabel dan tata letak detail, selama mengikuti `docs/DESIGN.md`.

Tidak diserahkan, sudah ditetapkan di atas: rumus, ambang, aturan status, model data, hak akses, dan keenam anti-goal.

---

## 14. Yang masih menunggu klien

Tidak memblokir pekerjaan, tapi harus terjawab sebelum pengambilan data dimulai:

| # | Pertanyaan | Dampak kalau jawabannya berbeda |
| --- | --- | --- |
| T-1 | Instrumen kuesioner mana yang dipakai | Isi pertanyaan diganti lewat menu admin. Kalau instrumen baku punya aturan skor sendiri, rumus rerata sederhana diganti |
| T-2 | Ambang status warna | Satu baris di `settings` |
| T-3 | Daftar tes final untuk tesis | Jumlah baris di `test_items`. Juga katup pendekatan B |
| T-4 | Batas mundur pengisian oleh pelatih | Satu aturan validasi |
| T-5 | Kolom 1RM: placeholder atau data. **Terjawab 26 Des 2026:** data hasil tes, temuan lama salah baca | Menentukan apakah angkanya boleh dipakai di naskah |
| T-6 | Kesepakatan monotony: hari libur sebagai beban 0, σ populasi, ACWR rata-rata bergulir biasa | Angka monotony masuk naskah tesis dan perlu rujukan. Mengubahnya menyentuh satu kelas perhitungan |

---

## 15. Dua keputusan Aulia, 22 November 2026

Keduanya menyentuh model data dan diputuskan sebelum migrasi hari 2.

### D-1. Dua status per entri

K-11 membuat keluhan ikut membentuk status akhir, sementara anti-goal 3 melarang pelatih teknik tahu soal keluhan. Atlet yang z-nya aman dan jawaban terendahnya aman tapi tampil merah hanya bisa merah karena satu sebab, dan itu terbaca sekali lihat.

**Keputusan: simpan dua status.** `readiness_entries` menambah satu kolom:

```
status            -- lengkap, termasuk sinyal keluhan. Untuk pelatih fisik dan atlet sendiri.
status_tanpa_keluhan  -- hanya dari z dan pertanyaan terendah. Untuk pelatih teknik dan manajemen.
```

`ReadinessEntryResource` menyajikan `status`; `ReadinessStatusResource` menyajikan `status_tanpa_keluhan` dan tidak pernah menyentuh kolom yang lain. Feature test wajib: respons pelatih teknik tidak memuat `complaint`, `complaint_note`, maupun `status` yang lengkap.

Ini data kesehatan, yang menurut kriteria risiko proyek dinaikkan satu tingkat, jadi satu kolom tambahan sepadan.

### D-2. Manajemen melihat agregat tim dan rerata per posisi

**Keputusan: agregat tim plus rerata per posisi, tanpa baris per atlet.** Manajemen melihat hitungan tingkat tim (berapa merah, kuning, hijau, belum isi), rerata beban mingguan, dan rerata per posisi Smash, Umpan, dan Tekong. Tidak ada daftar kode atlet, tidak ada detail individu.

CB-4 dari P1 tetap berlaku: manajemen menerima 403 di master atlet.

Satu hal yang perlu disadari dan ditulis di layarnya: **Tekong hanya 3 orang.** Rerata per posisi untuk kelompok sekecil itu praktis menunjuk individu bagi siapa pun yang tahu komposisi timnya. Halaman manajemen mencantumkan jumlah orang per posisi di sebelah angkanya, supaya pembacanya sadar sedang melihat rerata dari tiga orang, bukan gambaran kelompok.
