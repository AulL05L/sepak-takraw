# PeakLab — keputusan developer selama rilis sempro

Cabang `rilis-sempro`, dikumpulkan 26 November 2026. Sistem pemantauan atlet PPLM
Sepaktakraw DKI Jakarta.

**Status: 473 tes lulus. Peninjauan seluruh cabang: nol temuan Critical, verdict siap demo.**

Tiap butir di bawah adalah keputusan yang **diambil developer sendiri** saat mengerjakan,
tanpa menunggu jawaban, supaya pengerjaan tidak berhenti. Formatnya:
**apa yang diputuskan — alasannya — apa ruginya kalau keputusan itu salah.**

Kalau ada yang tidak sesuai maksud lu atau maksud klien, tiap butir ditulis supaya
bisa dibalik tanpa membongkar yang lain. Yang perlu ditanyakan ke klien ada di bagian bawah.

---

## Daftar keputusan

- Ruling: `laravel/boost` TIDAK dipasang untuk rilis ini, meski CLAUDE.md memintanya. Dua subagent
  menanyakannya. Alasan: Boost adalah alat bantu agen saat pengembangan, bukan dependensi runtime;
  skill web-workflow proyek ini melarang memasang paket tanpa izin Aulia; dan API Laravel 13 sudah
  diverifikasi dengan membaca `vendor/laravel/framework` langsung, yang memenuhi maksud yang sama.
  Dicatat sebagai pengecualian resmi, disampaikan ke Aulia di akhir rilis, bukan sekarang.
  — Kalau salah, biayanya satu `composer require --dev` yang bisa dijalankan kapan saja.
- Ruling ⚠️1: BUKAN gap. `#[Fillable]` di `ReadinessEntry` memuat kelima belas kolom yang
  ditulis controller, termasuk `status_tanpa_keluhan`, `rule_version`, `filled_by_user_id`,
  dan `filled_by_self`.
- Ruling ⚠️2: BUKAN gap. `RuleVersion::current()` membuat versi 1 dari setting `readiness.*`
  saat tabelnya kosong, jadi `rule_version === 1` di test deterministik, bukan kebetulan.
- Ruling untuk Task 6: orkestrasi penyimpanan entri (susun jawaban, skor, baseline, z, dua status,
  tulis entri) saat ini ada di `ReadinessController::store` dengan 12 variabel dalam `use (...)`.
  Task 6 butuh jalur yang sama persis dengan `filled_by_self = false`. Task 6 WAJIB mengekstraknya
  ke satu kelas aksi `App\Actions\Readiness\RecordReadinessEntry` dan memakai ulang dari kedua
  controller, bukan menyalin 40 baris. — Kalau salah, biayanya satu refactor kecil; kalau dibiarkan,
  dua salinan rumus yang harus diubah bersamaan selamanya.
- Ruling ⚠️ Task 6: `EntryTest.php:80` assertTrue dan `OnBehalfTest.php:62` assertFalse sudah
  mengunci kedua nilai `filled_by_self`; `AuditLog::record()` hanya menulis context yang
  diberikan pemanggil (tidak ada pencatatan atribut model otomatis), dan `AuditLog` memblokir
  updating/deleting lewat `booted()`. Jadi tiga dari enam ⚠️ bukan gap.
- Ruling Task 6: Important 1 diperbaiki di akarnya dengan cast `athlete_id => integer` di User,
  bukan dengan melunakkan `===` jadi `==`. — Perbandingan longgar menyembunyikan masalah tipe
  ketimbang menutupnya. — Kalau salah, biayanya satu baris cast yang tidak perlu.
- Ruling Task 6: Important 3 (test rollback audit dan cabang catch UniqueConstraintViolationException)
  DITUNDA, sejalan dengan penundaan serupa di Task 5. — Keduanya jalur balapan/gagal yang butuh
  mocking, sementara tenggat sempro dekat dan jalur normalnya sudah tertutup test. — Kalau salah,
  yang hilang adalah bukti atomisitas audit, bukan kebenaran nilai readiness.
- Ruling Task 6: Minor 3 dinaikkan jadi wajib — rute GET on-behalf memuat status readiness atlet
  lain dan belum punya satu pun test peran. — Lubang otorisasi pada rute baca lebih mahal daripada
  satu test. — Kalau salah, biayanya satu test berlebih.
- Ruling Task 7: atlet pemilik BOLEH menerima keluhannya sendiri lewat `viewComplaints`. — Itu data
  miliknya sendiri; menyembunyikannya dari pemiliknya tidak melindungi siapa pun dan membuat layar
  riwayat atlet tidak bisa menampilkan apa yang ia tulis sendiri. — Kalau salah, satu baris policy.
- Ruling ⚠️ Task 7: ketiga kekhawatiran peninjau BUKAN gap. (a) `Role` hanya punya empat case dan
  `managesAthletes()` hanya PelatihFisik — tidak ada peran kelima yang ikut lolos. (b) Base
  `Controller` memakai trait `AuthorizesRequests`. (c) PALING PENTING: di `ReadinessScorer`, kata
  `complaint` hanya muncul di `statuses()`; `score()`, `baseline()` dan `zScore()` tidak pernah
  menerima sinyal keluhan. Jadi `score` dan `z_score` di payload pelatih teknik bukan jalur
  inferensi keluhan, dan D-1 utuh.
- Ruling Task 8: Important 1 dan 2 diperbaiki. Tes lama tidak membuktikan urutan sama sekali
  (membalik orderBy tetap lulus) dan tidak meng-assert satu pun angka turunan. — Perintah ini
  menulis ulang data yang dipertahankan di sidang; tes yang lulus dengan urutan terbalik bukan tes.
  — Kalau salah, biayanya dua tes tambahan.
- Ruling Task 8: Minor 1 dan 2 dinaikkan jadi wajib (assert setting di tes dry-run, `flushMemo()`
  ke `finally`). — Keduanya lubang yang persis seharusnya ditutup tes dry-run, dan satu baris.
- Ruling Task 8: lock untuk run bersamaan dan konsistensi entri sesudah `--to` DITUNDA, cukup
  didokumentasikan di docblock. — Satu operator menjalankan perintah ini manual beberapa kali
  setahun; lock adalah kerumitan untuk masalah yang tidak ada. — Kalau salah, dua run bersamaan
  bisa menulis versi kembar.
- Ruling ⚠️ Task 9: BUKAN gap. `config/database.php:40` memakai `env('DB_FOREIGN_KEYS', true)`,
  jadi foreign key SQLite aktif di test dan cascade benar-benar teruji. Urutan migrasi benar:
  athletes (2026_11_21_000001) jauh sebelum training (2026_11_23_000002).
- Ruling Task 10 (concern 1): definisi "28 hari data" = baris keikutsertaan tertua atlet, status
  apa pun, pada D-27 atau lebih awal. DITERIMA. — Yang dipertanyakan ACWR adalah apakah ada jendela
  pengamatan 28 hari, bukan apakah atletnya berlatih; atlet yang sakit tiga minggu tetap punya data
  dan bebannya nol itu bermakna. Syarat "ada latihan" justru menghilangkan ACWR tepat saat atlet
  pulih dan angkanya paling dibutuhkan. — Kalau salah, ACWR muncul lebih awal daripada seharusnya.
- Ruling Task 10 (concern 2): mengembalikan angka tanpa pembulatan benar; pembulatan urusan tampilan.
- Ruling ⚠️ Task 10: BUKAN gap. Tidak ada SoftDeletes di TrainingSession/SessionParticipation,
  dan kolom `attendance` NOT NULL dengan cast enum, jadi tidak ada jalur null di filter.
  Kekhawatiran peninjau soal join vs whereHas hanya berlaku bila ada SoftDeletes — tidak ada.
- CACAT RENCANA ditemukan di brief Task 11: dua dari enam tesnya menguji kolom `load_au` di
  `session_participations`, padahal brief Task 9 tidak pernah menyuruh membuat kolom itu dan
  skemanya hanya punya `attendance` dan `rpe`.
- Ruling Task 11: kolom `load_au` DITAMBAHKAN lewat migrasi di Task 11, nullable, diisi
  `duration_minutes * rpe` saat simpan dan dihitung ulang setiap sesi atau partisipasi disimpan.
  — Dua dari enam tes brief menyebutnya dengan nama, jadi membuangnya berarti menghapus sepertiga
  cakupan tugas ini; dan dasbor Task 17-18 bisa menjumlahkan satu kolom tersimpan alih-alih
  menghitung ulang tiap baris. Risiko satu-satunya adalah angka basi bila durasi sesi diubah
  belakangan, dan itu ditutup dengan menghitung ulang saat simpan. — Kalau salah, biayanya satu
  kolom turunan yang tidak terpakai; LoadCalculator tetap sumber kebenarannya.
- Ruling Task 11: `load_au` TIDAK menggantikan LoadCalculator. Agregat dasbor boleh membaca kolom,
  tetapi monotony, strain dan ACWR tetap dihitung LoadCalculator supaya rumusnya satu tempat.
- Ruling Task 11: bawaan `Hadir` DIPERBAIKI, dinilai cacat tingkat tinggi. Create tanpa radio
  terpilih (server tetap required); edit menampilkan "Belum dicatat" tanpa pilihan dan tidak wajib,
  baris dilewati bila tidak ada attendance. — Pelatih yang hanya membetulkan durasi sesi lama akan
  menyimpan kehadiran yang tidak pernah diamati untuk tiap atlet yang diaktifkan setelahnya, tidak
  terlihat dan tidak bisa dibedakan dari catatan asli. Kehadiran yang dikarang lebih buruk daripada
  yang kosong. — Kalau salah, biayanya 24 ketukan per sesi.
- Ruling Task 11: hook `saved` wajib punya test yang gagal bila hook dihapus, dan `wasRecentlyCreated`
  diganti `wasChanged` saja. — Celah itu kena di seeder dan test, dan Task 21 akan menulis seeder demo.
- Ruling Task 11: `rpe` tidak ditimpa bila kiriman kosong sementara baris sudah bernilai. — Atlet
  yang mengisi RPE saat formulir pelatih terbuka akan kehilangan datanya tanpa tahu.
- Ruling Task 11: pencegah kirim ganda DITUNDA ke review akhir. — Pelatih melihat daftar sesi tepat
  setelah menyimpan sehingga duplikat kelihatan, dan constraint unik (tanggal, label) salah karena
  sehari memang boleh dua sesi. — Kalau salah, dua ketukan di ponsel menggandakan beban harian.
- Ruling ⚠️ Task 11: token CSS dan kelas `sp-*` yang diragukan peninjau SEMUANYA ada di app.css
  (10 kemunculan). `User::athlete_id` sudah di-cast integer sejak fix Task 6, jadi perbandingan
  `===` di `updateRpe` tidak akan menolak atlet yang sah.
- TEMUAN LINTAS-TUGAS (gua sendiri, bukan dari peninjau): `config/app.php:81` memakai
  `env('APP_LOCALE', 'en')`, `.env.example` menyetel `APP_LOCALE=en`, dan TIDAK ADA direktori
  `lang/`. Jadi setiap pesan validasi yang tidak ditulis tangan muncul dalam BAHASA INGGRIS di
  aplikasi yang seluruhnya berbahasa Indonesia, dan itu akan terlihat di demo sempro.
- Ruling: perbaikan locale DITUNDA ke gelombang perbaikan review akhir, sebagai langkah tersendiri:
  tulis `lang/id/validation.php` dengan tangan (paket laravel-lang dilarang oleh batasan "tanpa
  paket baru") dan setel `APP_LOCALE=id` di config beserta `.env.example`. — Ini lintas-tugas, bukan
  milik Task 11, dan menyelipkannya sekarang akan mengaburkan diff tugas ini. — Kalau lupa, demo
  menampilkan pesan validasi Inggris di layar Indonesia. HARUS dikerjakan sebelum sempro.
- Ruling Task 11 (temuan baru peninjau): akibat perbaikan butir 3, pelatih tidak bisa lagi
  mengosongkan RPE yang sudah terisi lewat formulir ini — memilih "Belum ada" diam-diam tidak
  berbuat apa-apa. DITERIMA untuk sekarang, TAPI kontrol yang diam-diam diabaikan harus diberi
  keterangan. Masuk gelombang perbaikan review akhir: tambah teks bantuan singkat bahwa RPE yang
  sudah diisi atlet tidak bisa dihapus dari formulir pelatih. — Menimpa RPE atlet lebih berbahaya
  daripada tidak bisa menghapusnya; tapi kontrol yang tidak berefek tanpa penjelasan membuat
  pelatih mengira sistemnya rusak.
- Ruling Task 12 (concern 2): BERES oleh gua sendiri. Implementer memakai Node 20.12.2 dari PATH,
  padahal proyek ini sudah diset memakai Node 22.22.2 dari
  `/c/laragon/bin/nodejs/node-v22.22.2-win-x64`. `npm run build` berhasil dengan Node itu
  (app-DMFDq1s-.css, 50,14 kB), dan `public/build` digitignore (.gitignore:17), jadi tidak ada
  yang perlu di-commit. CSS terkompilasi sekarang sudah memuat min-height 44px.
- CARRY-FORWARD pertanyaan klien (tambah ke T-6): batas kategori BMI dibaca bersambung, NORMAL
  adalah `< 23.9` bukan `<= 23.8`, sehingga 23,85 masuk NORMAL. Excel klien hanya menyebut 23,8 dan
  23,9, jadi celah di antaranya adalah tafsir developer. Harus dikonfirmasi sebelum pengambilan data.
- Ruling ⚠️ Task 12: BUKAN gap. `Role::managesAthletes()` = PelatihFisik saja dan
  `viewsAthleteRoster()` = PelatihFisik + PelatihTeknik, jadi pemetaan peran benar. Dan
  `AthleteController::destroy` hanya menyetel `is_active = false`, TIDAK PERNAH menghapus keras,
  jadi `cascadeOnDelete` pada `athlete_id` bukan ancaman bagi data penelitian.
- Ruling Task 12: gelombang pembenahan POLA dikirim sekarang, bukan nanti, karena Task 13-16
  menambahkan belasan butir tes yang semuanya mencontek pola tugas ini. Enam butir: satukan
  penyaringan kepemilikan/`cocokkan()`, pecah layar sesi tes per butir, aturan atlet nonaktif,
  test pembulatan lewat model, dua test dipertajam, dan `authorize()` sebelum `cocokkan()`.
  — Duplikasi yang dibiarkan sekarang akan disalin belasan kali. — Kalau salah, biayanya satu
  refactor kecil pada satu butir tes.
- Ruling Task 12: atlet nonaktif DITOLAK saat membuat baris pengukuran baru, tetapi baris yang
  sudah ada TETAP BOLEH disunting. — Mengukur atlet yang sudah keluar skuad hampir pasti salah
  pilih dan daftarnya memang tidak menampilkannya; sebaliknya atlet yang keluar bulan depan tidak
  membatalkan pengukuran bulan ini, dan datanya tetap milik penelitian.
- Ruling: Task 12 diterima TANPA peninjauan penuh keempat untuk putaran ketiga. — Putaran itu punya
  RED sungguhan untuk tiga tes, satu-satunya perubahan pada tes lama adalah argumen bag yang
  memang konsekuensi langsung perubahannya, dan tes kontrak BUTIR adalah cakupan baru, bukan
  pelonggaran. Tenggat sempro 30 November 2026 membuat satu putaran peninjauan tambahan untuk
  perubahan sebersih ini tidak sepadan. — Kalau salah, yang terlewat adalah cacat pada pemisahan
  error bag, dan itu akan ketangkap begitu butir kedua masuk di Task 15.
- Ruling Task 13: arah item LU BENAR, instruksi gua salah. Spec 8.1 memang hanya menandai tiga item
  "rendah baik" (Sprint 20 m, T Test, Y-Shaped). Kalimat "kira-kira separuh item" di dispatch gua
  berasal dari konteks kanvas desain, bukan dari 8.1. Tidak ada yang perlu diubah.
- Ruling Task 13: satuan 1 Leg Balance DETIK sudah benar dan memang keputusan lama
  (docs/temuan-excel-klien.md: Excel menyimpan menit, sistem menyimpan detik, impor historis dikali
  60). Diminta dicatat di docblock seeder supaya pengimpor berikutnya tidak memasukkan 0,02 sebagai
  0,02 detik dan merusak seluruh seri balance.
- Ruling Task 13: kolom `is_bilateral` DITERIMA. Spec 8.1 sendiri menulis "epley (bilateral)" untuk
  1RM Leg Extension, jadi `calc_type` memang tidak bisa menanggung dua dimensi sekaligus.
- Ruling Task 13: penolakan produksi di TestItemSeeder DIHAPUS. — 18 item tes adalah data acuan,
  bukan data demo; menolaknya di produksi berarti deploy baru punya master kosong dan layar input
  tes tidak bisa dipakai, dan orangnya baru tahu saat pelatih mencoba menginput. Seeder sudah
  idempoten lewat `name` unik, dan itulah syarat yang membuatnya pantas jalan di produksi.
- Ruling: pemindahan `ReadinessSettingsSeeder` ke atas penjagaan produksi masuk GELOMBANG PERBAIKAN
  REVIEW AKHIR bersama perbaikan locale, bukan putaran tersendiri sekarang. — Satu baris, dan
  mengirim satu putaran lagi ke agen Task 13 lebih mahal daripada menggabungnya. — Kalau lupa,
  deploy produksi pertama tidak bisa menghitung readiness sama sekali.
- Ruling ⚠️ Task 13: BUKAN gap. Trait `BelongsToTestSession` dan factory TestSession/Athlete memang
  ada (dibuat di Task 12 dan putaran pembenahannya), dan suite 257 lulus membuktikannya.
- Ruling Task 14: TETAP 0,0333, bukan r/30. — Excel klien adalah sumber data penelitian ini, dan
  keputusan proyek sejak awal adalah mengambil Excel apa adanya lalu mengonfirmasi, bukan
  membetulkannya sendiri. Mengganti ke r/30 membuat angka sistem tidak cocok dengan angka Excel
  yang sudah dipakai klien, dan itulah yang akan dipertanyakan di sidang. Selisihnya: pada 10
  repetisi, 100 kg memberi 133,3 vs 133,33. — Kalau salah, satu konstanta `EpleyCalculator::KONSTANTA`
  plus angka harapan tes. Diminta dicatat di docblock supaya tidak "dibetulkan" orang berikutnya.
- CARRY-FORWARD pertanyaan klien (tambah ke T-6): konstanta Epley 0,0333 vs rumus kanonik r/30.
- Ruling Task 14: kelas bantu `Masukan` DIPERTAHANKAN. Peninjau menilainya menghilangkan duplikasi
  nyata di lima kalkulator, dan satu aturan "apa itu angka" lebih aman daripada lima. Bukan
  indirection kosong.
- Ruling Task 14 (Important): kebocoran kontrak "tidak pernah melempar" DIPERBAIKI. Di PHP 8
  pembagian dengan `0.0` melempar DivisionByZeroError, dan waktu di bawah ~1e-103 membuat
  `$detik ** 3` underflow jadi 0.0, jadi RAST melempar. — Itu satu-satunya kontrak yang tugas ini
  janjikan, dan tujuannya supaya pelatih di pinggir lapangan tidak melihat halaman 500.
  Diperbaiki dengan batas waktu minimum yang masuk akal secara fisik, bukan 1e-103.
- Ruling Task 14: `is_finite()` pada hasil bleep dan Epley diwajibkan. — INF yang masuk database
  atau layar lebih buruk daripada null, karena ia terlihat seperti hasil hitungan.
- Ruling Task 14: batas KEWAJARAN nilai (reps 500 → 1412 kg) DITUNDA ke validasi formulir di
  Task 15. Kalkulator hanya memeriksa kesahihan, bukan kewajaran; diminta dicatat satu kalimat di
  docblock. — Kalkulator murni tidak tahu konteks olahraga; formulirlah yang tahu.
- Ruling: Task 14 diterima TANPA peninjauan terbatas untuk putaran ini. — Putaran ini tidak
  menyentuh satu pun jalur aritmetika; hanya menambah guard di depannya, dan ketiga tes baru punya
  RED yang teramati (DivisionByZeroError dan "INF is null"), yang merupakan bukti terkuat yang bisa
  diberikan sebuah tes guard. Tenggat sempro 30 November membuat putaran tambahan tidak sepadan.
  — Kalau salah, yang terlewat adalah guard yang terlalu ketat, dan itu akan muncul sebagai input
  sah yang ditolak di layar input Task 15.
- Ruling Task 15: hitung ulang RAST saat `weight_kg` BERUBAH diwajibkan, termasuk baris yang sudah
  terisi. — Instruksi gua yang lama ("jangan sentuh baris yang sudah punya angka") gua tulis untuk
  mencegah menimpa angka yang DIISI PELATIH. RAST `value` tidak pernah diisi tangan; ia selalu
  turunan dari berat dan waktu. Jadi kalau berat salah ketik lalu dikoreksi, angka RAST lama diam-diam
  salah selamanya sampai ada yang kebetulan menyimpan ulang layar tes — dan itu angka yang masuk
  naskah skripsi. Menghitungnya ulang bukan menimpa pekerjaan orang, melainkan membetulkannya.
  Perubahan `height_cm` saja tidak memicu apa pun. Audit `context` harus membedakan "baru terisi"
  dari "dihitung ulang karena berat berubah". — Kalau salah, biayanya audit yang lebih berisik.
- Ruling Task 15: tes 403 untuk manajemen dan atlet DIPERBAIKI. Peninjau benar bahwa badan `[]`
  lolos validasi karena `hasil` nullable, sehingga tes itu tetap hijau walau `authorize()` dihapus.
- Ruling: Task 15 diterima TANPA peninjauan terbatas untuk putaran ini. — Bukti mutasinya ada untuk
  kedua perubahan perilaku (gerbang dan authorize), angka 705,07 gua verifikasi sendiri dengan
  tangan, dan kedua tes lama yang diubah memang tes yang menegaskan perilaku lama yang gua ganti
  secara sadar. — Kalau salah, yang terlewat ada di jalur hitung ulang, dan seeder demo Task 21
  akan melewatinya.
- Ruling ⚠️ Task 16 (gua verifikasi sendiri): perubahan `.gitignore` (+`!tests/fixtures/*.csv`) AMAN.
  Gua uji dengan `git check-ignore`: Excel klien di root, `data-atlet.csv` di root,
  `database/data/asli.csv`, dan `database/data/*.xlsx` SEMUANYA tetap diabaikan. Yang jadi bisa
  di-commit hanya `tests/fixtures/*.csv`, dan itu memang harus karena fixture-nya buatan.
  Perlindungan terhadap data atlet asli utuh.
- Ruling Task 16: angka "cocok" DIPISAH antara rumus nyata dan identitas. — Item Single dan
  Bilateral kalkulatornya identitas (value = m1) dan fixture mengisi nilai_excel = m1, jadi
  "cocok" di baris itu hanya berarti satu kolom sama dengan dirinya sendiri. Baris itu ikut
  menggelembungkan Total. Kalau Total itu masuk naskah sebagai "sistem mereproduksi N nilai klien",
  itu menyesatkan, dan justru pertanyaan yang paling mungkin ditanyakan penguji. Bukti rumus nyata
  hanya RAST, Bleep, Epley, dan BMI.
- Ruling Task 16: `dibandingkan` = 0 atau `dilewati` dominan WAJIB jadi peringatan + kode keluar 1.
  — Verifikasi yang tidak membandingkan apa pun adalah kegagalan, bukan keberhasilan; sekarang
  kegagalan parsing massal terlihat seperti sukses dengan kode keluar 0.
- Ruling Task 16: desimal koma yang jadi null harus jadi baris DITOLAK, bukan dilewati. — Baris
  yang tidak bisa dibaca bukan baris yang boleh dilewati.
- Ruling Task 16: konversi balance dicocokkan dari sumber yang stabil (unit master/konstanta
  bersama), bukan string nama. Plus pernyataan jujur bahwa karena m1 dan nilai_excel sama-sama
  dikali 60, perintah TIDAK memverifikasi satuan sistem.
- Ruling Task 16: cakupan harus menyebut kategori BMI, extra RAST, DAN bahwa perintah ini tidak
  bisa jadi bukti soal konstanta Epley.
- KOREKSI ARITMETIKA GUA: selisih Epley `r/30` vs `0,0333` pada 80 kg × 1 rep adalah ~0,0027,
  BUKAN 0,0067 seperti yang gua tulis di dispatch peninjauan. Peninjau yang benar. Selisihnya baru
  melewati toleransi 0,01 kalau beban × repetisi di atas ~300.
- Ruling: Task 16 diterima TANPA peninjauan terbatas untuk putaran ini. — Delapan tes punya RED
  teramati, dan seluruh perubahan ada di lapisan keluaran dan validasi masukan; tidak ada satu pun
  jalur tulis ke basis data yang disentuh (perintah ini memang tidak pernah menulis). — Kalau salah,
  yang terlewat adalah pesan atau pecahan angka di laporan, bukan data.
- Ruling Task 17 (concern 1): penempatan "belum ada baseline" di antara "belum isi" dan hijau
  DITERIMA. — "Belum isi" bisa ditindaklanjuti (kejar atletnya), "belum ada baseline" tidak bisa
  (hanya perlu menunggu riwayat cukup), jadi yang bisa ditindaklanjuti pantas lebih atas. Keduanya
  tetap di atas hijau karena keduanya ketidaktahuan, dan ketidaktahuan lebih layak diperhatikan
  daripada yang sudah diketahui aman.
- Ruling Task 17 (concern 2): tanggal tampil bahasa Inggris karena locale `en`. Itu persis butir 1
  daftar gelombang perbaikan akhir, dan laporan ini mengonfirmasi dampaknya terlihat di layar, bukan
  hanya di pesan validasi. Tetap ditangani di gelombang akhir, bukan di sini.
- Ruling ⚠️ Task 17 (gua verifikasi sendiri, ketiganya BUKAN gap):
  (a) `status_tanpa_keluhan` adalah `string(30)` NOT NULL di migrasi, jadi tidak mungkin null dan
      pelatih teknik tidak akan pernah melihat atlet yang sudah mengisi sebagai "Belum mengisi".
  (b) `ReadinessStatus::label()` memang mengembalikan 'Belum ada baseline'.
  (c) `score(Collection $answers)` hanya menerima jawaban kuesioner — tidak ada parameter keluhan,
      dan kata `complaint` di ReadinessScorer hanya muncul di `statuses()`. Jadi angka skor yang
      ditampilkan ke pelatih teknik bukan jalur inferensi keluhan. Ini konsisten dengan ruling
      Task 7.
- Ruling Task 17: tes jumlah query DIPERBAIKI. — Semua atlet di tes itu Hijau, tanpa partisipasi
  dan tanpa keluhan, sehingga `with('session')` yang hilang atau query per atlet di cabang beban
  maupun keluhan tidak mengubah angka 3 vs 24. Klaim "5 query dengan beban" juga tidak teruji.
  Harus dijalankan juga sebagai pelatih teknik, karena `pemilik()` dievaluasi per atlet hanya untuk
  peran itu dan di situlah N+1 paling mungkin menyelip.
- Ruling Task 17: dua `assertSee` yang selalu lolos DIPERBAIKI (kartu ringkasan selalu memuat teks
  "Belum ada baseline" dan "Belum mengisi", ada barisnya atau tidak), plus satu tes urutan kelima
  kelompok dalam satu assert, plus tes pemisahan antar atlet untuk `dailyLoadsForMany` — tanpa itu,
  menukar beban dua atlet tidak akan tertangkap.
- Ruling: Task 17 diterima TANPA peninjauan terbatas. — Nol kode produksi berubah, dan keempat uji
  mutasi memerahkan tes yang tepat satu per satu. Itu bukti terkuat yang bisa diberikan untuk
  putaran yang isinya hanya tes.
- Ruling Task 18 (concern 1 implementer, gua naikkan jadi wajib): selisih antar sesi WAJIB dihitung
  BERPASANGAN, yaitu hanya dari atlet yang punya nilai di kedua sesi. — Kalau dua atlet tercepat
  absen di sesi terakhir, rerata sprint tim naik dan layar menulis `memburuk` padahal tidak ada satu
  pun atlet yang melambat; sebaliknya dua atlet terlambat yang absen membuatnya menulis `membaik`.
  Angka itu bukan perubahan kondisi tim, melainkan tercampur perubahan komposisi, dan itu pertanyaan
  pertama yang akan diajukan pembimbing tentang grafik yang menunjukkan perbaikan.
  Rerata tim yang ditampilkan TETAP rerata semua atlet aktif di sesi terakhir — itu pertanyaan
  berbeda dan sah ("di mana posisi tim sekarang"). Kedua jumlah orang ditampilkan dan dibedakan.
  Kurang dari dua atlet berpasangan berarti tidak ada chip perubahan sama sekali.
  — Kalau salah, biayanya chip yang lebih sering kosong.
- Ruling Task 18: sumbu x tanpa batas DITUNDA (demo hanya 4 sesi). Akses manajemen 403 TETAP,
  konsisten dengan Task 17; dicatat sebagai pertanyaan konfirmasi klien, bukan perubahan sekarang.
- Ruling ⚠️ Task 18 (gua verifikasi sendiri dengan `git diff d71091c..d6fc3cb`): tujuh tes yang
  disunting AMAN. Tidak ada kelas assertion yang hilang;
  `test_hanya_sprint_membaik_tidak_memunculkan_kata_memburuk` masih ada (hanya berpindah posisi di
  berkas, itu sebabnya muncul sebagai pasangan -/+), dan assertion `sebelumnya` serta `selisih`
  masih terpasang dengan angka yang diperbarui karena ada atlet kedua. 73 assertion di berkas itu.
- Ruling Task 18 (Important 2 peninjau): sparkline masih memplot `perSesi` (rerata semua atlet
  hadir), sehingga di skenario perangkap TITIK NAIK seolah membaik sementara chip di kartu yang sama
  bilang `tetap` — dua pernyataan bertentangan di satu kartu. Gua TIDAK meminta deret berpasangan,
  karena pemasangan didefinisikan antar dua sesi sehingga deret berpasangan lintas empat sesi tidak
  punya arti tunggal. Yang diwajibkan: tampilkan n per sesi di daftar nilai DAN di `<title>` SVG,
  plus satu kalimat bahwa garis memakai semua atlet hadir sementara chip hanya yang ikut kedua sesi.
  — Pembaca jadi bisa melihat sendiri perubahan komposisi, dan itu cukup untuk jujur.
- Ruling Task 18: tes query harus menegaskan ANGKA MUTLAK (3) dan fixture-nya diperkaya (jumlah item
  berbeda antar pengukuran, item bilateral, nilai null, atlet nonaktif, item nonaktif). — Fixture
  lama memakai tiga item yang sama di kedua pengukuran, jadi query per item muncul sama banyak di
  keduanya dan assertSame tetap lolos; klaim "3 query" tidak dibuktikan tes mana pun.
- Ruling Task 18: jumlah pasangan bilateral ditampilkan PER SISI, bukan `min()` lintas sisi. —
  Kanan 5 pasang dan kiri 0 kini menampilkan chip kanan dengan kalimat "dihitung dari 0 atlet",
  angka yang tidak berhubungan dengan chip yang ditampilkan.
- Ruling: Task 18 diterima TANPA peninjauan terbatas untuk putaran ini. — Ketiga butir punya RED
  atau uji mutasi yang teramati, dan uji mutasi query itu persis kelemahan yang peninjau temukan.
- BUG yang gua konfirmasi sendiri (concern 2 implementer): tinggi batang readiness dipatok `skor/5`.
  `ReadinessQuestion::normalise()` TIDAK menskalakan ulang ke 1-5 — ia hanya membalik arah di dalam
  skala pertanyaannya (`($scale_max + $scale_min) - $value`). Migrasi memberi default 1 dan 5, tapi
  keduanya kolom yang bisa diatur, dan `ReadinessQuestionnaireRequest` mengizinkan scale_min 0-9
  dengan scale_max sampai 10. Jadi kuesioner berskala 1-10 membuat skor 8 dirender sebagai batang
  160%, dan seluruh grafik readiness atlet itu salah tanpa ada yang menyadarinya.
- Ruling Task 19: rentang skala WAJIB diturunkan dari kuesioner entri itu sendiri (rata-rata
  scale_min sampai rata-rata scale_max dari pertanyaannya), bukan angka mati. Sekalian diputuskan
  apakah batang diukur dari nol atau dari batas bawah kuesioner — gua condong batas bawah, karena
  pada skala 1-5 skor 1 adalah nilai TERBURUK yang mungkin, bukan 20% dari baik.
- Ruling Task 19: logika pemutus garis pada celah DIEKSTRAK ke `Sparkline` sebagai method publik,
  bukan disalin dari BiomotorController. — Salinan kedua logika gambar akan menyimpang begitu salah
  satu diperbaiki, dan itu cara grafik berakhir berbohong. Tes Task 18 harus lulus tanpa diedit.
- Ruling Task 19: locale `id` yang dipaksa per halaman DIBIARKAN sekarang, tapi harus DIHAPUS saat
  `APP_LOCALE=id` dipasang global di gelombang akhir, supaya tidak ada dua mekanisme.
- KOREKSI DUGAAN GUA: sebelum perbaikan, batang skala 1-10 TIDAK melewati 100% seperti yang gua
  tulis (160%), melainkan DIJEPIT ke 100%. Jadi gejalanya bukan batang meluber, melainkan semua
  hari terlihat maksimal — sama salahnya, dan tes barunya menangkapnya.
- Ruling ⚠️ Task 19: kekhawatiran peninjau soal `score` sebagai saluran inferensi keluhan BUKAN gap,
  sudah gua verifikasi dua kali sebelumnya: `score(Collection $answers)` hanya menerima jawaban
  kuesioner, dan kata `complaint` di ReadinessScorer hanya muncul di `statuses()`.
- CARRY-FORWARD pertanyaan klien: pelatih teknik DITOLAK (403) di layar ringkasan sesuai brief,
  padahal ia pengguna dasbor yang sah di layar lain. Layak dikonfirmasi, tapi tidak diubah sekarang.
- Ruling Task 20 (CRITICAL): penyamaran kelompok kecil DIBATALKAN oleh differencing. Titik terakhir
  tren adalah rerata skuad HARI INI lengkap dengan n dan dua desimal (di `<title>` SVG dan daftar
  "Nilai per hari"), sementara rerata per posisi hari ini juga tampil dengan jumlah pengisinya. Maka
  `rerata_skuad × n − Σ(rerata_posisi × n_posisi)` memberi jumlah skor posisi yang tertutup; untuk
  posisi berisi satu orang itu SKOR ORANG TERSEBUT, galat pembulatan hanya ±0,06 pada n≈12. Dan
  kondisinya normal: pagi hari saat satu posisi baru terisi satu-dua orang. Tes kelompok-satu-dan-dua
  tidak menangkapnya karena di tes itu DUA posisi tertutup sekaligus sehingga hasilnya tercampur.
  Ini membatalkan satu-satunya alasan layar ini ada.
  PERBAIKAN: tren berakhir di hari KEMARIN (hanya hari yang sudah selesai), sehingga rerata skuad
  hari ini tidak diterbitkan dan tidak ada pasangan untuk dikurangkan. Itu juga lebih jujur —
  rerata "hari ini" yang masih diisi orang bukan angka yang selesai.
- Ruling Task 20 (Important 1): gerbang hitungan status memakai `$aktif` (terdaftar), bukan jumlah
  yang mengisi, sehingga skuad 24 dengan SATU pengisi menampilkan "Merah 1" — distribusi satu orang,
  cacat yang sama yang sudah dihindari dengan benar di rerata posisi. Ganti ke jumlah entri hari ini.
- Ruling Task 20 (Important 2): agregat langsung bisa dibedakan antar-muat-ulang. Bagian skornya
  selesai oleh perbaikan Critical; sisanya sifat bawaan, dan setelah gerbang diperbaiki bucket baru
  tampil pada >=3 pengisi. Diminta DITULIS sebagai keterbatasan di laporan, bersama catatan bahwa
  k=3 lemah terhadap orang dalam (dua atlet yang tahu skornya sendiri bisa menghitung yang ketiga).
  Keduanya untuk bagian keterbatasan naskah tesis.
- Ruling Task 20 (Minor 1 dinaikkan): `assertStringNotContainsString('A01'..'A24')` pada HTML penuh
  bisa kebetulan cocok dengan token CSRF acak (~0,4% per respons). Tes yang gagal acak lebih buruk
  daripada tidak ada tes, karena orang mulai mengabaikannya. Buang `_token` sebelum memeriksa.
- Ruling Task 21: skuad demo harus 24 ATLET AKTIF, bukan 22. — Implementer menonaktifkan A23/A24
  supaya "belum isi" tepat dua; logikanya konsisten tapi skuad PPLM yang sebenarnya 24 orang, dan
  saat demo orang akan menghitung lalu bertanya kenapa 22 — jawabannya justru menarik perhatian ke
  data yang dibuat-buat. Pasangan "belum isi" harus atlet BERRIWAYAT LENGKAP yang tidak mengisi hari
  ini, bukan atlet tanpa riwayat.
- Ruling Task 21: tambahkan satu atlet NONAKTIF (A25) yang PUNYA DATA. — Aturan "atlet nonaktif
  tidak ikut hitungan dan rerata" adalah salah satu hal yang paling mudah rusak diam-diam, dan
  sekarang tidak ada satu pun data demo yang melatihnya. Dengan A25 berdata, keempat dasbor
  membuktikan sendiri angkanya tidak menggelembung.
- Ruling Task 21: `DemoDataSeeder` DIHAPUS dari rantai `DatabaseSeeder`; pemanggilannya eksplisit
  `--class=DemoDataSeeder` sesuai brief. — `db:seed` dijalankan orang tanpa banyak berpikir,
  termasuk saat menyiapkan basis data untuk data atlet sungguhan. Penjaga "tolak bila sudah ada data
  bukan-demo" melindungi arah yang salah: yang berbahaya adalah basis data KOSONG yang dimaksudkan
  untuk data asli, lalu terisi atlet palsu, dan orangnya baru sadar setelah menginput data asli di
  atasnya. TestItemSeeder tetap di rantai karena 18 item tes adalah data acuan; data demo bukan.
- Ruling Task 21 (paling mendesak, gua verifikasi tanggalnya sendiri): seeder melewati hari Minggu,
  dan **29 November 2026 jatuh hari MINGGU** — hari "uji alur dan latihan demo" di jadwal rencana
  (28 November Sabtu). Jadi bila seeder dijalankan hari Minggu, tidak ada sesi latihan hari ini dan
  bagian beban serta "belum isi RPE" di dasbor KOSONG, tepat saat demo dilatih atau dijalankan.
  Tes selamat hanya karena `setTestNow` kebetulan hari kerja. WAJIB: selalu ada sesi untuk hari ini,
  hari apa pun. — Demo yang kosong jauh lebih buruk daripada jadwal latihan yang tidak sempurna.
- Ruling Task 21: penjaga pencampuran harus memeriksa juga `Athlete` berkode bukan `A\d{2}` dan
  `User` ber-athlete_id non-demo. — Sekarang hanya tiga tabel entri yang diperiksa, sehingga atlet
  sungguhan yang BARU didaftarkan dan belum punya entri lolos, lalu 25 atlet palsu masuk di
  sebelahnya. Itu persis skenario yang penjaga ini ada untuk mencegah, dan yang paling mungkin
  terjadi: basis data baru, atlet asli sudah diinput, data readiness belum.
- Ruling Task 21: tes `db:seed` polos nol entri WAJIB (kewajiban brief yang terlewat) — itu
  satu-satunya bukti data demo tidak menyelinap ke basis data untuk data asli.
- Ruling Task 21: tes paritas penilai harus membandingkan `baseline_mean`, `baseline_sd`, dan
  `z_score` tersimpan. — Kolom-kolom itulah yang dibuka penyelia di samping statusnya.
- Ruling Task 21: tanggal lahir digeser ke ~2008-2011. — Rentang 2003-2008 memberi usia 18-23 di
  November 2026, padahal ini skuad pelajar; usia keliru di data demo terbaca sebagai developer yang
  tidak paham konteks programnya.
- PERMINTAAN KLIEN BARU (dari pengguna, 25 November 2026): nama programnya **PeakLab**.
  Nama lama "AMS Sepaktakraw" tersebar di 29 berkas tampilan (judul halaman tiap layar, merek di
  kepala halaman panjang dan pendek, kicker di layar masuk).
- Ruling: ganti nama DITANGANI DI SATU TEMPAT, bukan cari-ganti. `APP_NAME=PeakLab` di
  `.env.example` dan default `config/app.php`, lalu semua `@section('title', ...)` memakai
  `config('app.name')` alih-alih teks mati. Merek di kepala halaman jadi "PeakLab" untuk kedua
  bentuk (7 huruf, muat di 360px, jadi tidak perlu singkatan lagi). Layar masuk tetap menyebut
  "PPLM Sepaktakraw DKI Jakarta" sebagai keterangan skuad, karena di demo itu justru memperjelas
  sistem ini untuk siapa. — Kalau nanti nama berubah lagi, biayanya satu baris, bukan 29 berkas.
  — Kalau salah, nama di judul tab tidak sesuai keinginan klien dan diperbaiki satu baris.
- Ruling: dokumen desain dan temuan Excel yang sudah ada TIDAK diganti namanya, hanya ditambah satu
  baris di spec bahwa nama produknya PeakLab. — Dokumen-dokumen itu sudah beredar ke klien dengan
  nama lama; mengganti isinya belakangan membuat dua versi dokumen yang sama beredar.
- Ruling (Important 1, peninjauan akhir): ANONIMITAS RINGKASAN TERTEMBUS LINTAS DUA HARI, dan
  diperbaiki dengan SUPPRESSION KOMPLEMENTER. Perbaikan "tren berakhir kemarin" hanya menutup
  pengurangan dalam satu kali muat. Layar masih menerbitkan dua hal yang saling melengkapi dengan
  jeda sehari: rerata per posisi hari D dengan jumlah pengisinya (hari ini), dan rerata skuad hari D
  dengan n (besok, di blok "Nilai per hari"). Penyerang mencatat hari ini, kembali besok, lalu
  menghitung Sigma skuad dikurangi Sigma posisi yang terlihat = jumlah skor kelompok yang ditutup.
  Gua pertimbangkan tiga opsi dan menolak dua: (a) membuang `n` dari tren TIDAK cukup, karena n hari
  D bisa dipulihkan dari jumlah `mengisi` per posisi yang tercetak hari itu; (b) menyembunyikan
  `mengisi` kelompok yang ditutup TIDAK cukup, karena jumlahnya bisa dihitung dari n skuad dikurangi
  jumlah pengisi posisi lain. Yang dipakai: bila ADA SATU kelompok yang ditutup pada suatu hari,
  TUTUP SELURUH rerata per posisi hari itu — sehingga Sigma posisi tidak diketahui dan totalnya tidak
  bisa diurai. — Ini data anak di bawah umur. — Kalau salah, biayanya layar yang lebih sering kosong
  pada pagi hari saat baru sedikit atlet mengisi.
- Ruling (Important 2): jumlah desimal DISATUKAN di satu helper. Satu nilai tersimpan kini tampil
  `622,45 W` di layar isian dan `622,4 W` di dua dasbor. — Klaim utama instrumen ini adalah
  mereproduksi angka klien; dua layar yang menampilkan angka berbeda untuk nilai yang sama adalah
  pertanyaan pertama pembimbing yang menaruh keduanya berdampingan.
- Ruling (Important 3): penjaga atlet nonaktif DITAMBAHKAN di `StoreTrainingSessionRequest`.
  Aturannya ditegakkan di antropometri dan hasil tes tapi terlupa di sesi latihan, sehingga baris
  kehadiran dan `load_au` bisa lahir untuk atlet nonaktif lalu tidak terlihat di `/dasbor` yang
  menyaring `is_active`, tapi diam-diam ikut di detail atlet. Satu closure.
- Ruling (Important 4): ambang kelompok kecil DIPASANG SEKARANG di `BiomotorController::perPosisi`.
  Aman hari ini hanya karena manajemen 403 di layar itu, padahal bagian 10 spec menjanjikan akses
  itu kepada mereka di rilis berikutnya — saat 403 dilepas, aturannya langsung jebol. Dipasang
  selagi alasannya masih segar.
- Ruling (Important 5): pesan "data contoh sudah ada, dilewati" HARUS mencetak tanggal penanda, dan
  prosedur demo adalah seed ulang pada pagi hari demo. — Data contoh dipatok ke tanggal seeding;
  kalau diseed hari ini lalu demo berjalan 29 November, seluruh skuad tampil "belum mengisi" dan
  tidak ada sesi latihan hari ini, tepat di depan penguji.
- Ruling: Minor 8 peninjauan akhir DINAIKKAN jadi wajib — `VerifyExcelFormulas` membulatkan tinggi
  ke integer sebelum menghitung BMI, sehingga tinggi 170,5 cm dilaporkan "beda" karena pembulatan
  perintah itu sendiri, bukan karena rumus. — Alat yang gunanya mencari salah rumus justru
  membunyikan alarm palsu, dan itu merusak nilai buktinya untuk tesis.
- Ruling: Minor 12 (kehadiran `sakit` terbaca pelatih teknik di layar sesi latihan) DIBIARKAN.
  Bagian 10 spec mengizinkannya, jadi bukan pelanggaran D-1. — Tapi gua catat sebagai pintu yang
  dibiarkan terbuka di samping pintu yang dikunci rapat, dan itu masuk daftar pertanyaan klien.
- Ruling: Important 3 dan 4 serta Minor 6, 7, 9, 10, 11 boleh menyusul menurut peninjau, TAPI gua
  masukkan 3, 4, 9 dan 10 ke gelombang ini juga karena masing-masing satu sampai tiga baris dan
  mengirim gelombang kedua lebih mahal daripada mengerjakannya sekarang.
- KOREKSI DIAGNOSIS GUA: diagnosis gua soal kegagalan seeder demo KURANG LUAS. Basis data dev
  ternyata juga punya kuesioner AKTIF berisi DUA pertanyaan, dan galat A13 TETAP muncul setelah
  penjagaan kuesioner-kosong dipasang — penyebab sebenarnya kisi skor dua pertanyaan terlalu kasar
  untuk mencapai pita z kuning. Implementer memperbaikinya dengan membuat seeder SELALU menerbitkan
  kuesioner tujuh pertanyaannya sendiri, diuji lewat data provider untuk sisa nol-pertanyaan DAN
  dua-pertanyaan, keduanya menjalankan `DatabaseSeeder` lebih dulu, dan dibuktikan merah sebelum
  perbaikan. Penjagaan kuesioner-kosong tetap dipasang di model (`active()` menyaring,
  `publish()` menolak) karena ia menutup bahaya kedua di `tinggiBatang`.
- Ruling (temuan baru 1): ambang di `/dasbor/biomotor` KOSMETIK sebagai kontrol privasi — rerata tim
  dan jumlah atlet terbit bersamaan dengan rerata per posisi, jadi bisa dipecah dalam satu kali muat.
  Gua TIDAK implementasikan penutupan saling melengkapi di sana sekarang: layar itu 403 bagi
  manajemen, dan pelatih memang berhak melihat nilai individu. Yang diperbaiki adalah DOCBLOCK-nya,
  karena ia menjanjikan aturannya tidak akan jebol saat manajemen diberi akses — dan janji itu belum
  ditepati. Komentar yang menjanjikan lebih dari yang dikerjakan lebih berbahaya daripada tidak ada
  komentar, karena orang berikutnya melepas 403 itu dengan percaya diri. — Kalau salah, biayanya
  satu layar yang menahan angka lebih sering daripada perlu.
- Ruling (temuan baru 2): gerbang GAGAL perintah verifikasi harus memperingatkan bila ada item yang
  `dibandingkan` nol padahal barisnya ada. — Alat ini bukti untuk naskah tesis; "lulus" yang tidak
  membandingkan apa pun pada satu item adalah kegagalan termahal di alat ini.
- Ruling (temuan baru 3): `lang/id/pagination.php` ditambahkan. Tidak muncul dengan data contoh
  (ambang paginasi tidak tercapai), tapi D1 belum tertutup selama satu jalur masih berbahasa Inggris.
- Ruling: sisa kosmetik yang peninjau sebut (baris kuesioner aktif-tanpa-soal di basis data lama
  masih berlabel "Aktif" di /kuesioner padahal formulir bilang tidak ada yang aktif) DIBIARKAN.
  Hanya terjadi pada basis data yang sudah punya sisa itu, dan seeder demo kini mengarsipkannya.
- Ruling: lubang teoretis posisi di luar `Athlete::POSITIONS` DIBIARKAN — hanya bisa dibuat lewat
  SQL langsung karena FormRequest memakai `Rule::in`.
- Ruling: gerbang per item MENAIKKAN kode keluar jadi gagal, bukan hanya memperingatkan. — Alat ini
  bukti untuk naskah tesis; laporan yang terbaca lulus padahal satu item tidak pernah diperiksa
  adalah kegagalan termahalnya. Risikonya perintah lebih sering gagal pada CSV yang satu itemnya
  kosong, dan itu memang keadaan yang pantas dihentikan.


### Cabang `p8-benchmark`: heatmap, profil atlet, dan kekuatan (27 November 2026)

Dicatat dari bagian 7 spesifikasi `docs/superpowers/specs/2026-11-27-benchmark-heatmap-kekuatan-design.md`.
K-25 sampai K-27 datang dari klien lewat Aulia; D-33 sampai D-41 diputuskan developer saat peninjauan
pembangun. Alasannya disalin dari spesifikasi, tidak ditambah.

- K-25: **K-5 dibalik.** Benchmark, %Performance, dan peringkat kembali masuk cakupan — Sumber:
  Klien lewat Aulia, 27 Nov 2026.
- K-26: Warna dipotong dengan **ambang persen terhadap benchmark**, bukan di 100% — Sumber: Aulia,
  27 Nov 2026.
- K-27: Cakupan penuh seperti brief, peringkat ikut — Sumber: Aulia, 27 Nov 2026.
- D-33: Item bilateral jadi **dua subkolom** (Kanan, Kiri), **tidak dirata-rata**, dan tiap sisi
  menyumbang **satu suku sendiri** ke rerata atlet — Alasan: K-19 sudah memutuskan item bilateral
  tidak dirata-rata, dan asimetri justru yang mau ditangkap (9.8). Merata-ratakan sisi di satu
  tempat dan memisahkannya di tempat lain membuat dua layar berselisih atas angka yang sama.
  Akibatnya heatmap punya **13 kolom** (12 nilai dari 10 item, plus BMI), dan kartu rerata berbunyi
  "12 nilai dari 10 item"
- D-34: **"Di atas benchmark"** = atlet yang rerata %Perf-nya ≥ 100%. **"Perlu perhatian"** = jumlah
  **atlet**, warnanya diambil dari **sel terburuknya**. BMI tidak masuk keduanya — Alasan: Mencacah
  atlet, bukan sel: pelatih memanggil orang, bukan sel. Warna terburuk mengikuti preseden K-11 —
  atlet yang reratanya aman tapi satu itemnya merah tetap harus muncul. BMI di luar karena ia tidak
  punya %Perf (D-29)
- D-35: Baris = **seluruh atlet aktif** yang boleh dilihat, termasuk yang tidak ikut sesi terpilih
  (barisnya "belum diuji"). Penyebut kartu **hanya** atlet yang punya ≥ 1 nilai, dan kartunya
  menyebut angka itu — Alasan: Atlet yang tidak ikut tes adalah informasi, bukan kekosongan; pelatih
  perlu melihat siapa yang terlewat. Tapi ia tidak boleh menarik rerata ke bawah, jadi penyebut
  kartu berbeda dari jumlah baris — karena itu kartunya wajib menyebutnya
- D-36: `gender` kosong → item itu jadi **"belum ada acuan"** untuk atlet itu dan tidak masuk
  reratanya — Alasan: Hanya T Test yang punya dua angka (10 dan 11). Memilih `target_l` diam-diam
  memberi atlet bergender tidak diketahui patokan 10% lebih berat, lalu menyuntikkannya ke rerata
  tim
- D-37: Hak akses memakai **ability yang sudah ada**: `TestResultPolicy::viewTeam` untuk membuka
  halaman, `AthletePolicy::view` untuk menyaring baris. Tidak ada ability baru — Alasan: Pelatih
  teknik sudah melihat data tes per atlet di halaman detail. Memberinya aturan berbeda di layar baru
  berarti dua jawaban untuk pertanyaan yang sama. Masuk daftar konfirmasi klien (14.7), bukan
  diputus sendiri secara permanen
- D-38: Di profilnya sendiri, **atlet tidak melihat garis rerata tim** — hanya garisnya sendiri dan
  benchmark. Pelatih melihat ketiganya — Alasan: Tidak ada satu layar pun hari ini yang memberi
  atlet angka tentang atlet lain. Rerata 22 orang plus nilainya sendiri adalah satu langkah menuju
  menebak yang lain. Arah yang hati-hati, dan bisa dibuka lagi kalau klien mau
- D-39: Berat sesi itu kosong → atlet **tetap muncul** di tabel beban %1RM (beban tidak butuh
  berat), **tidak diperingkat** di tabel peringkat, ditulis di bawah baris berperingkat, dan **tidak
  masuk `n`**. Posisi kosong → keranjang **"Tanpa posisi"** — Alasan: Beban = 1RM × persen, jadi
  berat tidak relevan di sana; menyembunyikannya justru menghilangkan atlet dari layar yang dipakai
  melatih. `n` harus berarti "berapa yang benar-benar diperingkat". Keranjang "Tanpa posisi"
  mengikuti `BiomotorController::perPosisi()`
- D-40: Catatan otomatis membandingkan **dua sesi terakhir yang atlet itu punya nilainya** untuk
  item itu. **Tidak ada pemilih sesi** di halaman detail — Alasan: Pemilih sesi menambah parameter
  query ke halaman yang jumlah query-nya dijaga test. Sesi pembandingnya disebut namanya di teks
  catatan ("dari Tes 2"), jadi tidak ada yang kabur
- D-41: BMI memakai **`App\Support\Tests\Bmi::category()` yang sudah ada**, bukan ambang baru —
  Alasan: Lihat 9.4. Ini jawaban kode, bukan keputusan baru

### Keputusan yang muncul saat pengerjaan, bukan saat perancangan

Enam di bawah ini tidak ada di dokumen desain. Semuanya lahir setelah layarnya
benar-benar dibuka dengan data, dan semuanya mengubah apa yang dilihat pelatih.
D-42, D-45, D-46, dan D-47 memperbaiki kesalahan di dokumen desain itu sendiri.

- D-42: Kartu **"Perlu perhatian"** menampilkan **tiga atlet dengan sel merah terbanyak** beserta
  jumlahnya (seri ditampilkan semua), dengan baris pendukung berisi jumlah sel merah dari total sel
  yang punya nilai — Alasan: D-34 semula menetapkan warna atlet diambil dari sel terburuknya,
  meniru K-11. K-11 jalan untuk readiness karena di sana hanya ada enam sinyal; dengan dua belas
  nilai per atlet, "punya minimal satu sel merah" jenuh menjadi semua orang. Kartunya berbunyi
  "21 atlet merah, 0 kuning" dengan 49 test hijau — memenuhi spec dan tidak memberi tahu apa pun.
  Tidak ada ambang baru diperkenalkan; ini pengurutan atas angka yang sudah ada
- D-43: Radar memperlakukan sumbu sebagai **siklus**, bukan garis: tepi dari sumbu terakhir ke
  sumbu pertama tetap digambar bila keduanya punya nilai — Alasan: `Sparkline::ruas()` linear
  karena garis punya ujung. Radar tidak: sumbu 12 dan sumbu 1 bertetangga di layar. Dengan
  semantik linear, atlet yang hanya kehilangan satu sumbu tampil dengan dua bukaan — yang asli dan
  yang palsu — padahal membandingkan bentuk antar atlet adalah guna urutan sumbu yang tetap.
  `Sparkline::ruas()` tidak diubah
- D-44: Kekuatan relatif ditampilkan **tiga desimal**, bukan dua — Alasan: dengan dua desimal,
  A05 (1,453974) dan A07 (1,445017) sama-sama tercetak "1,45" pada peringkat 10 dan 11, tepat di
  bawah kalimat halaman itu sendiri "Nilai sama berperingkat sama". Mengurutkan atas nilai yang
  sudah dibulatkan ditolak: itu membuat peringkat bergantung pada presisi tampilan
- D-45: Tabel peringkat menampilkan kolom **BB (berat badan)** di samping rasio dan 1RM — Alasan:
  halaman mencetak "1,814 × BB" dan menulis "Kekuatan relatif = 1RM ÷ berat badan", tetapi
  penyebutnya tidak ada di layar mana pun, sehingga angka pokok halaman itu tidak bisa dihitung
  ulang dengan tangan. Mock di dokumen desain bagian 10.3 ikut menghilangkannya
- D-46: 1RM di tabel peringkat ditampilkan **dua desimal**, presisi simpannya — Alasan: dengan satu
  desimal, hitung ulang dari angka yang tampil meleset sampai ±0,0009, persis sebesar desimal
  ketiga pada rasio. Diuji di 160 baris: dengan satu desimal banyak yang meleset, dengan dua
  desimal nol. Tabel beban %1RM tetap satu desimal — itu resep angkatan, bukan bukti
- D-47: Judul tabel dan cacah atlet **menyebut penyaring** ketika penyaring aktif — Alasan: dengan
  `?posisi=smash`, halaman menulis "Semua posisi n = 7" di sebelah tabel "Smash n = 7" berisi baris
  yang sama, dan "24 atlet aktif" untuk jumlah yang sudah disaring. Peringkatnya benar; kalimatnya
  yang menyatakan lebih dari yang benar. Kata cakupan kini berasal dari satu tempat
  (`KonteksSesi`), supaya kesalahan ini tidak bisa muncul lagi diam-diam

---

## Perlu dikonfirmasi ke Ka Naufal sebelum pengambilan data

Empat hal di bawah **masuk naskah tesis**, jadi angkanya tidak boleh dianggap final
sebelum ada jawaban.

1. **Ambang warna readiness.** Angka z yang dipakai sekarang (kuning −1,0 dan merah −1,5)
   adalah usulan developer, belum ada rujukan literatur. Selama belum dikonfirmasi, setiap
   layar yang menampilkan warna memberi tanda bahwa ambangnya masih sementara.
2. **Batas kategori BMI.** Excel klien hanya menyebut 23,8 (normal) dan 23,9 (tinggi).
   Nilai di antaranya, misalnya 23,85, dibaca sebagai normal.
3. **Konstanta Epley untuk 1RM.** Excel klien memakai `beban × (1 + 0,0333 × repetisi)`,
   sedangkan rumus Epley baku adalah `beban × (1 + repetisi/30)`. Sistem mengikuti Excel klien
   supaya angkanya cocok dengan yang sudah dipakai. Selisihnya muncul di desimal kedua.
4. **Definisi "28 hari data" untuk rasio beban akut-kronis.** Dihitung dari keikutsertaan
   tertua atlet, status apa pun, bukan dari latihan pertamanya.

Dua hal lain yang sifatnya hak akses, bukan angka:

5. **Pelatih teknik tidak bisa membuka layar Ringkasan manajemen**, padahal ia pengguna
   dasbor yang sah di layar lain. Ini mengikuti rencana, tapi layak ditanyakan.
6. **Pelatih teknik bisa melihat status kehadiran "sakit"** di layar sesi latihan. Rancangan
   mengizinkannya, jadi bukan pelanggaran aturan privasi keluhan — tetapi itu menyampaikan
   sinyal kesehatan yang serupa dengan yang disembunyikan susah payah di layar lain.


---

## Perlu dikonfirmasi ke klien: benchmark, heatmap, dan kekuatan

Sembilan hal dari bagian 14 spesifikasi benchmark. Nomor 4 sampai 6 menyangkut angka yang
**masuk naskah tesis**, jadi tidak boleh dianggap final sebelum ada jawaban. Ini daftar terpisah dari
enam butir di atas; nomornya mengikuti spesifikasi.

1. **Benchmark tujuh item 1RM.** Tanpa ini kolom Kekuatan di heatmap kosong permanen.
2. **Benchmark terpisah putra dan putri.** Terjawab 26 Desember 2026: Excel klien memang memisahkannya,
   D-28 salah baca. Seeder sudah dibetulkan; database lama perlu diubah barisnya langsung.
3. **Satuan 1 Leg Balance.** 0,02 menit tidak masuk akal sebagai pengukuran; kemungkinan masalah di
   file sumber.
4. **Ambang 90% dan 75%** (K-26), **10%** asimetri, **5%** catatan otomatis. Ketiganya belum
   berujukan dan masuk naskah tesis.
5. **Asal angka 1RM** di sheet `1 RM`. Dicabut 26 Desember 2026: temuan 21 November salah baca,
   angkanya hasil tes tiap atlet.
6. Apakah %Performance di naskah tesis sudah ditulis memakai rumus Excel. Untuk Sprint 20 m dan
   Y-Shaped Test, angka sistem akan **berbeda** (9.1).
7. **Apakah pelatih teknik boleh membuka halaman kekuatan**, yang memuat resep beban latihan per atlet
   dan peringkat, bukan hanya bacaan tim. Sementara: boleh, mengikuti hak yang sudah ia punya di
   halaman detail atlet (D-37).
8. **Apakah atlet boleh melihat rerata tim** di radar profilnya sendiri. Sementara: tidak (D-38).
9. **Bagaimana memperlakukan atlet yang `gender`-nya belum diisi** pada T Test, satu-satunya item
   dengan benchmark terpisah. Sementara: itemnya jadi "belum ada acuan" untuk atlet itu (D-36).

---

## Keterbatasan yang sudah diketahui, untuk bagian keterbatasan naskah

1. **Agregat langsung bisa dibedakan antar-muat-ulang.** Dua kali membuka layar ringkasan
   berselang satu pengisi baru memberi selisih yang bisa dihitung.
2. **Ambang tiga orang lemah terhadap orang dalam.** Dua atlet yang tahu skornya sendiri
   bisa menghitung skor orang ketiga di kelompoknya.
3. **Homogenitas status.** Bila ketiga pengisi yang terlihat semuanya hijau, pengisi di
   posisi yang angkanya ditahan juga hijau. Itu kebocoran sifat, bukan kebocoran angka.

Ketiganya juga ada di `docs/catatan-operator-dan-batasan.md`.

---

## Catatan untuk operator basis data

Tiga jebakan yang bisa menghilangkan data penelitian, rinciannya di
`docs/catatan-operator-dan-batasan.md`:

a. Memperbaiki daftar item tes di seeder **tidak** mengubah basis data yang sudah terisi,
   karena seeder tidak pernah menimpa baris yang ada. Perbaiki barisnya langsung.
b. **Jangan** menghapus item tes lalu menjalankan seeder ulang: hasil tes menempel pada
   item lewat relasi berjenjang, jadi menghapus item ikut menghapus seluruh hasilnya.
c. Mengganti nama item di seeder akan membuat baris baru di samping yang lama, karena
   pencocokannya memakai nama.

---

## Sebelum demo

- **Seed ulang data contoh pada pagi hari demo.** Data contoh dipatok ke tanggal seeding;
  kalau basis data diseed beberapa hari sebelumnya, seluruh skuad akan tampil "belum mengisi"
  dan tidak ada sesi latihan hari ini. Perintahnya: `php artisan db:seed --class=DemoDataSeeder`
  (perintah ini sengaja tidak ikut `db:seed` biasa).
- **Jalankan seeder benchmark di basis data yang sudah ada:** `php artisan db:seed --class=TestItemBenchmarkSeeder`.
  Idempoten dan aman diulang: hanya mengisi benchmark yang masih kosong. Di basis data baru
  seeder ini sudah ikut `DatabaseSeeder`, tetapi di basis data lama yang belum pernah menjalankannya
  heatmap kehilangan seluruh dua belas kolom nilai, tiga kartu ringkasan menulis "belum ada data", dan
  catatan kaki menyebut "Kekuatan (16 item 1RM)" dengan `Sit and reach` ikut terhitung sebagai item 1RM.
- Berkas `.env` di mesin pengembangan sudah disetel `APP_NAME=PeakLab` dan `APP_LOCALE=id`.
