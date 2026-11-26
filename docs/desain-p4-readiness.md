# Desain Sistem P4 — Readiness Harian

Paket: **P4 Readiness** · Rilis: Sempro · Estimasi 10 jam · Jadwal sprint hari 2–3 (23–24 November 2026)
Status per 22 November 2026: **bagian yang tidak bergantung pada isi kuesioner sudah dibangun.** Sisanya menunggu bagian "Pertanyaan yang memblokir".

| Bagian rancangan | Status |
| --- | --- |
| Timezone `Asia/Jakarta` (bagian 6 dan 10) | Selesai |
| Tabel `settings` dan `audit_logs` (bagian 10) | Selesai, ambang sudah diseed |
| Kuesioner berversi dan mesin status K-2 | Selesai, 23 test |
| Peringatan baseline saat menerbitkan versi baru | Selesai, tampil di halaman draft |
| Entri harian, skor, baseline, z-score, status warna (K-1, K-3, K-4, K-5) | Belum, menunggu T-1 dan T-2 |
| Pemisahan Resource untuk kolom keluhan (K-6) | Belum, menyusul bersama entri |
| `filled_by_user_id` (K-7) | Belum, kolomnya ada di rancangan entri |
Sumber: Claude Doc "Rencana Pengerjaan AMS Sepaktakraw", docs/brief-p1-fondasi.md, docs/laporan-audit.md.

---

## 1. Kebutuhan

### Fungsional

| Kode | Kebutuhan |
| --- | --- |
| F-1 | Atlet mengisi kuesioner readiness sekali sehari dari HP |
| F-2 | Pelatih fisik mengatur isi pertanyaan lewat menu admin; tiap perubahan membuat versi baru |
| F-3 | Kuesioner dikunci selama pengambilan data, bebas diubah sebelumnya |
| F-4 | Sistem menghitung skor harian, baseline pribadi, z-score, dan status warna |
| F-5 | Pelatih fisik boleh mengisi atas nama atlet yang tidak punya HP |
| F-6 | Atlet mencatat keluhan dan catatan keluhan (opsional) |
| F-7 | Pelatih teknik melihat status warna **tanpa** keluhan dan catatan keluhan |
| F-8 | Manajemen melihat ringkasan tim, tanpa data per individu yang sensitif |

### Non-fungsional

| Aspek | Target | Dari mana |
| --- | --- | --- |
| Waktu isi form | Di bawah 1 menit pada layar 360 px | Gerbang paket di dokumen rencana |
| Volume | 24 atlet × 1 entri/hari ≈ **24 tulis/hari**, ~8.760 baris/tahun | Excel klien, 24 atlet |
| Puncak beban | ~24 request dalam jendela 30 menit setelah latihan ≈ **0,013 rps** | Perkiraan |
| Ketersediaan | Tidak kritis. Entri boleh terlambat; tidak ada SLA | Alat penelitian, bukan sistem produksi |
| Reproduksibilitas | Status yang dilihat pelatih pada tanggal X harus bisa ditampilkan ulang persis, berbulan-bulan kemudian | Data dipakai di naskah tesis |
| Privasi | Keluhan dan catatan keluhan = data kesehatan. Bocor ke peran lain dinilai **Tinggi** | docs/laporan-audit.md, kriteria risiko |

**Konsekuensi penting dari angka volume.** 24 tulis per hari berarti **tidak ada masalah skala di paket ini**. Tidak perlu cache, antrean, denormalisasi, read replica, atau index yang rumit. Satu instance MySQL dan perhitungan sinkron saat menyimpan sudah lebih dari cukup; baseline 28 hari paling banyak membaca 28 baris. Anggaran kerumitan paket ini dibelanjakan untuk tiga hal lain: **kebenaran rumus, reproduksibilitas untuk tesis, dan privasi data kesehatan.** Setiap keputusan di bawah dinilai dari ketiganya, bukan dari performa.

### Batasan

- Laravel 13, PHP 8.3, Blade dan Tailwind. Tanpa SPA, tanpa paket baru tanpa izin.
- Dikerjakan satu orang dalam 10 jam, dengan demo sempro akhir November.
- Peran dan Policy sudah ada dari P1.

---

## 2. Rancangan tingkat tinggi

```
            ATLET (HP, 360px)              PELATIH FISIK                PELATIH TEKNIK      MANAJEMEN
                  │                              │                            │                │
                  │ POST /readiness              │ CRUD /kuesioner            │ GET status     │ GET ringkasan
                  │ (sekali sehari)              │ POST /readiness/{atlet}    │                │
                  ▼                              ▼                            ▼                ▼
         ┌────────────────────────────────────────────────────────────────────────────────────────┐
         │                              ReadinessPolicy  +  FormRequest                           │
         │   satu-satunya tempat yang memutuskan siapa boleh apa, termasuk akses kolom keluhan    │
         └───────────────────────────────┬────────────────────────────────────────────────────────┘
                                         │
                      ┌──────────────────┴───────────────────┐
                      ▼                                      ▼
            ┌───────────────────┐                  ┌─────────────────────┐
            │ StoreReadiness    │                  │ ReadinessResource   │
            │ Action            │                  │ (penuh)             │
            │                   │                  │ ReadinessSummary    │
            │ 1 skor mentah     │                  │ Resource (tanpa     │
            │ 2 baseline 28 hr  │◀── baca 28 baris │  keluhan)           │
            │ 3 z-score         │                  └─────────────────────┘
            │ 4 status warna    │                             ▲
            │ 5 SIMPAN SNAPSHOT │                             │
            └─────────┬─────────┘                             │
                      │ tulis                                 │ baca
                      ▼                                       │
         ┌────────────────────────────────────────────────────┴──────────┐
         │  readiness_questionnaires ─< readiness_questions              │
         │               │                        │                      │
         │               └──< readiness_entries ──┴──< readiness_answers │
         │                          │                                    │
         │                          └──> audit_logs (siapa mengubah apa) │
         └───────────────────────────────────────────────────────────────┘
```

Aliran datanya sengaja lurus: satu POST menghitung semuanya dan menyimpan hasilnya. Tidak ada job antrean, tidak ada perhitungan saat membaca.

---

## 3. Keputusan rancangan dan trade-off

Tujuh keputusan. Yang pertama tiga adalah inti paket ini; sisanya penting tapi lebih kecil.

### K-1. Snapshot saat menulis, bukan hitung saat membaca

Kolom `score`, `baseline_mean`, `baseline_sd`, `baseline_n`, `z_score`, `status`, dan `rule_version` **disimpan di baris entri**, dihitung sekali saat POST.

| | Snapshot saat tulis (dipilih) | Hitung saat baca |
| --- | --- | --- |
| Reproduksibilitas | Status yang dilihat pelatih 3 Maret tetap bisa ditampilkan persis | Berubah diam-diam kalau ada entri susulan atau ambang diubah |
| Biaya baca | Satu SELECT | Hitung ulang 28 baris per atlet per tampilan |
| Entri susulan | Tidak memperbaiki baris lama secara otomatis | Otomatis konsisten |
| Ganti aturan | Butuh perintah hitung ulang eksplisit | Otomatis |

**Alasan memilih snapshot:** ini alat penelitian. Kalau penguji bertanya "kenapa tanggal itu merah", jawabannya harus angka yang tersimpan, bukan hasil hitung ulang yang mungkin sudah berbeda. Kelemahannya nyata dan ditangani dengan sengaja:

```
php artisan readiness:recompute --from=2026-12-01 --to=2026-12-31 [--dry-run]
```

Perintah ini menaikkan `rule_version` pada baris yang disentuh dan mencatat ke `audit_logs`. **Tidak pernah ada hitung ulang diam-diam.**

### K-2. Baseline terikat pada versi kuesioner, dan kunci adalah pengaman utamanya

Ini masalah paling halus di paket ini, dan paling mudah terlewat.

Baseline adalah rerata dan simpangan baku skor atlet itu sendiri selama 28 hari terakhir. Kalau pertanyaannya berubah di tengah jalan — satu pertanyaan ditambah, skala diubah dari 1–5 ke 1–10, arah dibalik — maka **skor sebelum dan sesudah perubahan bukan besaran yang sama.** Membandingkannya menghasilkan z-score yang kelihatan meyakinkan tapi tidak berarti apa-apa. Ini jenis kesalahan yang lolos ke naskah tesis tanpa ada yang sadar.

Tiga pilihan:

| Pilihan | Akibat |
| --- | --- |
| Baseline melintasi versi apa adanya | Paling sederhana, dan **salah**. Perubahan satu pertanyaan menggeser rerata, lalu z-score ikut bergeser tanpa ada perubahan kondisi atlet |
| Baseline direset tiap ganti versi | Benar, tapi atlet kehilangan status warna selama 14 hari ke depan |
| Baseline dihitung per pasangan (atlet, questionnaire_id) | Sama amannya dengan reset, tapi versi lama tetap bisa dibaca dan dibandingkan sendiri |

**Dipilih yang ketiga**, dengan kunci sebagai pengaman utama: `readiness_questionnaires.locked_at`. Setelah dikunci, versi itu tidak bisa diubah sama sekali — perubahan apa pun membuat versi baru. Pengambilan data tesis berjalan di atas satu versi terkunci, jadi skenario "baseline putus di tengah jalan" **tidak boleh pernah terjadi di masa pengambilan data**, dan ini sesuai keputusan klien: bebas diubah sampai sempro, dikunci selama pengambilan data.

Kalau pelatih tetap menerbitkan versi baru saat pengambilan data berjalan, layar konfirmasi wajib menyebut akibatnya dengan kalimat lugas:

> Versi baru membuat baseline tiap atlet dihitung dari nol. Status warna tidak tersedia sampai terkumpul 14 entri baru, sekitar dua minggu.

Diagram status versi kuesioner:

```
   [draft] ──terbitkan──> [aktif] ──kunci──> [terkunci]
      │                      │                    │
      │ boleh diubah         │ boleh diubah       │ TIDAK boleh diubah
      │ bebas                │ (buat versi baru)  │ sama sekali
      │                      │                    │
      └──hapus──> (hilang)   └────────────────────┴──> versi baru = [draft]

   Entri selalu menyimpan questionnaire_id versi yang dipakai saat mengisi,
   jadi data lama tidak pernah tertimpa oleh perubahan pertanyaan.
```

### K-3. Jendela baseline tidak memasukkan hari ini

Baseline untuk entri tanggal D dihitung dari entri pada rentang **[D−28, D−1]**, bukan [D−27, D].

Alasannya langsung: kalau skor hari ini ikut masuk ke baseline-nya sendiri, skor buruk akan menaikkan simpangan baku dan menarik rerata ke arahnya sendiri, sehingga z-score mengecil dan **justru meredam sinyal yang ingin ditangkap**. Pada n kecil efeknya besar: dengan 14 entri, satu nilai ekstrem menggeser rerata sekitar 7% dari jaraknya sendiri.

Syarat minimum 14 entri dalam jendela itu. Di bawah itu **tidak ada status warna** — statusnya `belum_ada_baseline`, ditampilkan abu-abu.

Ini keputusan keselamatan, bukan kosmetik: menampilkan hijau saat belum ada pembanding adalah berbohong kepada pelatih. Abu-abu memaksa pelatih memakai penilaiannya sendiri selama dua minggu pertama, yang memang satu-satunya informasi yang tersedia.

### K-4. Simpangan baku nol

Atlet yang menjawab sama persis 14 hari berturut-turut menghasilkan `sd = 0`, dan z menjadi pembagian dengan nol. Ini bukan kasus teoretis: pada skala 1–5 dengan atlet yang rajin dan kondisinya stabil, deretan nilai identik sangat mungkin.

Aturan: kalau `sd < 0,1` (pada skala 1–5), pakai `0,1` sebagai lantai. Dengan begitu z tetap berhingga, dan perubahan satu setengah poin skala tetap menghasilkan z yang besar — yang memang maksudnya. Nilai lantai disimpan di tabel `settings`, bukan di kode.

### K-5. Status warna = yang terburuk dari tiga sinyal

"Status warna terburuk" di dokumen rencana perlu didefinisikan tegas sebelum ditulis jadi kode. Usulan:

| Sinyal | Hijau | Kuning | Merah |
| --- | --- | --- | --- |
| z-score skor keseluruhan | z > −1,0 | −1,5 < z ≤ −1,0 | z ≤ −1,5 |
| Pertanyaan tunggal paling rendah | di atas `scale_min` + 1 | tepat `scale_min` + 1 | tepat di `scale_min` |
| Keluhan | tidak ada | ada, tanpa catatan | ada, dengan catatan |

Status akhir = **yang paling buruk** di antara ketiganya. Dengan aturan ini, atlet yang skor rata-ratanya aman tapi menandai nyeri hebat pada satu pertanyaan tetap muncul merah — yang memang tujuan pemantauan harian.

Angka ambang (−1,0 dan −1,5) adalah **usulan, bukan dari klien.** Semuanya disimpan di `settings` dan ikut tercatat di `rule_version`, jadi bisa diubah tanpa deploy dan perubahannya tetap terlacak. Lihat pertanyaan terbuka T-2.

### K-6. Dua Resource terpisah untuk kolom keluhan, bukan satu Resource bercabang

Pelatih teknik tidak boleh menerima `complaint` dan `complaint_note`, **termasuk lewat endpoint JSON untuk grafik.** Ini temuan kelas A02 di aturan audit, dan karena isinya data kesehatan, tingkat risikonya naik satu tingkat.

| | Dua Resource terpisah (dipilih) | Satu Resource dengan `when()` |
| --- | --- | --- |
| Kebocoran karena lupa | Kolomnya memang tidak ada di kelasnya | Satu `when()` salah ketik langsung membocorkan |
| Mudah diuji | Assert nama kelas yang dipakai, plus assert isi JSON | Harus menguji tiap cabang |
| Duplikasi | Ada sedikit | Tidak ada |

`ReadinessEntryResource` memuat semuanya; `ReadinessStatusResource` hanya `entry_date`, `score`, `z_score`, dan `status`. Controller memilih berdasarkan Policy, bukan berdasarkan `if` peran yang tersebar.

Uji wajib, ditulis sebelum kodenya:

```php
public function test_json_pelatih_teknik_tidak_memuat_keluhan(): void
{
    $response = $this->actingAs($pelatihTeknik)->getJson("/api/readiness/{$athlete->id}/series");

    $response->assertOk();
    $response->assertJsonMissingPath('data.0.complaint');
    $response->assertJsonMissingPath('data.0.complaint_note');
    $this->assertStringNotContainsString('nyeri', $response->getContent());
}
```

Ditambah satu aturan operasional: **keluhan tidak pernah masuk log.** Exception yang membawa model entri harus di-`report` tanpa atributnya.

### K-7. Simpan siapa yang mengisi

Dokumen rencana belum punya kolom ini, tapi F-5 mengizinkan pelatih mengisi atas nama atlet. Untuk data penelitian, "siapa yang menjawab" adalah bagian dari data: jawaban yang diisikan pelatih berdasarkan ingatan atlet tidak setara dengan jawaban yang diketik atlet sendiri.

Tambahan kolom `filled_by_user_id` dan `filled_by_self` (boolean turunan). Penguji tesis bisa bertanya berapa persen entri diisi sendiri, dan jawabannya harus ada.

---

## 4. Model data

Perubahan dari dokumen rencana ditandai **tebal**.

```
readiness_questionnaires
  id, version (int, unique), title, is_active (bool), locked_at (nullable),
  created_by, timestamps
      │ 1..n
      ▼
readiness_questions
  id, questionnaire_id, order, text, scale_min, scale_max,
  higher_is_better (bool), timestamps
      │                                   │
      │ dirujuk                           │ 1..n
      ▼                                   ▼
readiness_entries                    readiness_answers
  id                                   id
  athlete_id        ─── unik ───┐      entry_id
  entry_date        ─── bersama ┘      question_id
  questionnaire_id                     value (int)
  complaint (bool)                     timestamps
  complaint_note (text, null)
  score (decimal 4,2)
  baseline_mean (decimal 4,2, null)
  baseline_sd (decimal 4,2, null)
  baseline_n (int)
  z_score (decimal 5,2, null)
  status (enum)
  rule_version (int)
  **filled_by_user_id**
  **filled_by_self (bool)**
  timestamps
```

Indeks: `readiness_entries` unik `(athlete_id, entry_date)`; indeks `(athlete_id, questionnaire_id, entry_date)` melayani kueri baseline; indeks `(entry_date, status)` melayani dashboard tim.

Kolom `status` memakai enum PHP `ReadinessStatus`: `hijau`, `kuning`, `merah`, `belum_ada_baseline`.

**Kueri baseline**, satu-satunya kueri yang perlu diperhatikan:

```sql
SELECT score FROM readiness_entries
WHERE athlete_id = ? AND questionnaire_id = ?
  AND entry_date BETWEEN ? AND ?     -- [D-28, D-1]
```

Paling banyak 28 baris, terlayani penuh oleh indeks. Tidak perlu optimasi lain.

### Rumus skor

Jawaban pada pertanyaan yang arahnya terbalik dibalik dulu, supaya "lebih besar = lebih siap" berlaku untuk semua:

```latex
v'_i = \begin{cases} v_i & \text{higher\_is\_better} \\ (\text{scale\_max} + \text{scale\_min}) - v_i & \text{sebaliknya} \end{cases}
```

```latex
\text{skor} = \frac{1}{n}\sum_{i=1}^{n} v'_i
\qquad
z = \frac{\text{skor} - \mu_{28}}{\max(\sigma_{28},\ 0{,}1)}
```

---

## 5. Endpoint

| Method | URI | Peran | Catatan |
| --- | --- | --- | --- |
| GET | `/readiness` | atlet | Form hari ini, atau ringkasan kalau sudah mengisi |
| POST | `/readiness` | atlet | Satu per hari; mengisi dua kali → 422 |
| GET | `/readiness/riwayat` | atlet | Riwayat sendiri |
| POST | `/readiness/atlet/{athlete}` | pelatih fisik | F-5, `filled_by_self = false` |
| GET | `/readiness/atlet/{athlete}` | pelatih fisik, pelatih teknik, atlet pemilik | Resource dipilih per peran (K-6) |
| GET | `/api/readiness/atlet/{athlete}/series` | sama | JSON grafik, `throttle:60,1` |
| GET | `/kuesioner` | pelatih fisik | Daftar versi |
| POST | `/kuesioner` | pelatih fisik | Versi baru |
| PUT | `/kuesioner/{questionnaire}` | pelatih fisik | Ditolak kalau `locked_at` terisi |
| POST | `/kuesioner/{questionnaire}/kunci` | pelatih fisik | Konfirmasi dua langkah |

Semua di belakang `auth` dan `password.changed`, seperti P1. Endpoint JSON diberi `throttle` sesuai butir A07 aturan audit.

---

## 6. Keandalan

Dengan 24 tulis per hari, risikonya bukan beban, melainkan **data yang hilang atau salah waktu**.

| Risiko | Penanganan |
| --- | --- |
| **Timezone salah.** `config/app.php` saat ini `'timezone' => 'UTC'`. Atlet mengisi 06.00 WIB tersimpan sebagai tanggal **kemarin** | Set `Asia/Jakarta` sebelum baris kode P4 pertama. Ini bug yang pasti terjadi, bukan kemungkinan |
| Atlet lupa mengisi | Hari kosong tidak diisi nilai palsu. Dashboard menampilkan "belum isi" sebagai status tersendiri, dan jendela baseline memakai entri yang ada, bukan 28 hari penuh |
| Entri ganda karena tombol diklik dua kali | Unique `(athlete_id, entry_date)` di database, bukan hanya pengecekan di aplikasi |
| Entri terlambat | Boleh lewat pelatih, tercatat di `audit_logs`, dan tidak memperbaiki baris lama (K-1) |
| Kuesioner terkunci tapi perlu berubah | Versi baru dengan konfirmasi yang menyebut akibat ke baseline |
| Kehilangan data | Backup harian basis data wajib ada sebelum pengambilan data dimulai. Belum disiapkan |

Pemantauan: untuk 24 atlet, satu halaman "siapa yang belum mengisi hari ini" sudah cukup. Tidak perlu alerting.

---

## 7. Yang akan ditinjau ulang kalau sistem tumbuh

Rancangan ini sengaja dibuat untuk satu tim berisi 24 atlet. Kalau nanti dipakai lebih luas:

1. **Lebih dari ~200 atlet atau beberapa tim.** Dashboard tim yang membaca semua entri hari ini mulai terasa; saat itu baru perlu tabel ringkasan harian per tim.
2. **Perhitungan saat menyimpan.** Masih wajar sampai ratusan atlet. Setelah itu pindahkan ke queued job supaya POST dari HP tetap cepat.
3. **Baseline 28 hari tetap.** Kalau kelak ada periode kompetisi dan non-kompetisi, baseline per fase lebih masuk akal daripada satu jendela bergulir.
4. **Ambang z-score global.** Saat ini sama untuk semua atlet. Dengan data satu musim penuh, ambang per atlet akan lebih tepat.
5. **Satu kuesioner aktif.** Kalau nanti putra dan putri perlu instrumen berbeda, `is_active` harus jadi "aktif untuk kelompok mana".

---

## 8. Asumsi

Dipakai dalam rancangan ini, belum dikonfirmasi klien. Kalau salah, bagian yang terdampak disebutkan.

| # | Asumsi | Kalau salah |
| --- | --- | --- |
| A-1 | Satu entri per atlet per hari sudah cukup; tidak perlu sebelum dan sesudah latihan | Kunci unik dan seluruh rumus baseline berubah |
| A-2 | Semua pertanyaan punya bobot sama (rerata sederhana) | Perlu kolom bobot di `readiness_questions` |
| A-3 | Skala tiap pertanyaan sama di satu versi kuesioner | Skor harus dinormalkan dulu sebelum dirata-rata |
| A-4 | Keluhan satu kolom boolean plus catatan, bukan peta tubuh | Body map adalah tambahan Rp500.000 yang belum dipesan |
| A-5 | Ambang −1,0 dan −1,5 masuk akal secara keolahragaan | Hanya angka di `settings`, mudah diubah |

---

## 9. Pertanyaan yang memblokir

Dua pertanyaan pertama harus dijawab **sebelum** brief eksekusi ditulis. Sisanya bisa menyusul.

| # | Pertanyaan | Kenapa memblokir |
| --- | --- | --- |
| T-1 | **Kuesioner mana yang dipakai?** Lima indikator rancangan awal, atau instrumen baku dari literatur klien (misalnya Hooper Index)? | Menentukan jumlah pertanyaan, skala, dan arah tiap pertanyaan. Instrumen baku biasanya punya aturan skor sendiri yang menggantikan rerata sederhana di A-2 |
| T-2 | **Ambang status warna** −1,0 dan −1,5: dipakai, atau klien punya acuan dari literaturnya? | Angka ini masuk naskah tesis. Angka buatan saya tidak punya rujukan, dan itu akan ditanya penguji |
| T-3 | Pelatih boleh mengisi atas nama atlet: perlu dibatasi maksimal berapa hari ke belakang? | Tanpa batas, entri bisa diisi sebulan kemudian dan nilainya sebagai data harian hilang |
| T-4 | Atlet boleh mengubah jawabannya di hari yang sama? | Memengaruhi apakah perlu kolom riwayat perubahan |
| T-5 | Status abu-abu selama 14 hari pertama: bisa diterima, atau klien ingin status sementara dari ambang absolut? | Memengaruhi tampilan dashboard di dua minggu pertama pengambilan data |

Pertanyaan T-1 dan T-2 sudah ada di daftar konfirmasi klien di docs/temuan-excel-klien.md (butir 10); T-2 sampai T-5 baru muncul dari rancangan ini.

---

## 10. Perubahan di luar P4 yang jadi prasyarat

| Hal | Paket | Kenapa |
| --- | --- | --- |
| `config/app.php` timezone ke `Asia/Jakarta` | Sebelum P4 | Tanggal entri salah hari untuk pengisian pagi |
| Tabel `settings` | Awal P4 | Menampung ambang, jendela baseline, minimal entri, lantai simpangan baku |
| Tabel `audit_logs` | Awal P4 | Sudah tercatat kurang di P1. Entri atas nama atlet, penguncian kuesioner, dan hitung ulang semuanya butuh jejak |
| Backup basis data terjadwal | Sebelum pengambilan data | Belum ada. Data readiness tidak bisa diulang |
