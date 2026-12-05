# Pesan WhatsApp ke Ka Naufal

Teks siap tempel. Tiap blok satu pesan, jangan digabung. Nadanya mengikuti gaya
chat yang sudah berjalan: panggil "ka", campur aku/saya, 🙏 dan 😊 secukupnya.

Catatan penting: lawan bicaranya **Ka Naufal**, bukan pelatih. Dia yang
meneruskan ke pelatih kalau perlu.

---

## A. Kabar progres (kirim duluan, dia nunggu ini)

> ka, izin mengabarkan 🙏 laporan cetaknya udah jadi, yang per atlet sama yang
> per tim. Arah pemulihannya juga udah masuk ka, jadi begitu atlet selesai isi
> formulir pagi, sarannya langsung muncul di HP dia, dan di dasbor pelatih
> kebaca juga atlet mana yang perlu dilihat duluan beserta arahnya.
>
> Oiya aku tambahin juga grafik tren kesiapan 14 hari di layar Hari ini ka,
> biar kelihatan polanya naik turun, nggak cuma kondisi hari itu aja 😊

---

## B. Minta data atlet (kirim bareng file Excelnya)

**Pesan 1**

> ka, sekalian mau minta tolong 🙏 aplikasinya udah siap diisi data atlet yang
> asli nih ka. Tapi aku nggak mau ambil sendiri dari file Excel biomotornya,
> soalnya pas aku cek, sebagian barisnya belum lengkap — ada yang cuma ada
> namanya aja, belum ada posisi atau tanggal lahirnya. Di situ juga nggak ada
> kode atletnya, jadi aku nggak bisa mastiin baris mana punya siapa.

**Pesan 2** *(lampirkan file Excelnya di sini)*

> Ini filenya ya ka. Yang diisi cuma kotak kuningnya aja: nama, L/P, tanggal
> lahir, posisi, tinggi badan, sama email tiap atlet.
>
> Kalau ada yang belum pasti, dikosongin aja ka terus ditulis di kolom Catatan.
> Mendingan kosong daripada dikira-kira, soalnya kalau salah malah repot
> benerinnya nanti 🙏

**Pesan 3**

> Oiya di lembar terakhir ada 3 pertanyaan singkat ka. Yang paling penting yang
> nomor 1: berapa atlet yang mau dimasukin ke sistem? Soalnya di proposal
> tertulis 11 atlet, tapi di Excel biomotor ada 25 baris 😊

---

## C. Verifikasi angka target tes fisik

Kirim setelah B dijawab, jangan barengan. Dua permintaan sekaligus biasanya
cuma kejawab satu.

**Pesan 1**

> ka, satu lagi yang perlu aku pastiin: angka target tiap tes 🙏
>
> Ini angka yang dipakai sistem buat ngitung "berapa persen dari target", dan
> yang nentuin warna merah/kuning/hijau di layar. Jadi kalau angkanya meleset,
> warnanya ikut meleset semua.

**Pesan 2**

> Yang sekarang kepakai di sistem:
>
> Sit and reach — 28 cm
> 1 Leg Balance — 60 detik
> Vertical jump — 70 cm
> Sprint 20 m — 2,8 detik
> T Test — 10 detik (putra), 11 detik (putri)
> Push up 1 menit — 60 kali
> Sit up 2 menit — 105 kali
> 1 Leg Squat 1 menit — 30 kali
> RAST 6x35 m — 700 watt
> Bleep test — VO2max 55
>
> Kalau ada yang salah tinggal bilang yang mana aja ka, nggak usah semuanya 😊

**Pesan 3**

> Terus ada 3 yang aku belum tahu ka:
>
> 1. Target 1RM-nya berapa ya ka? Yang 7 gerakan: Squat, Deadlift, Bench Press,
> Lat Pull Down, Leg Extension, Leg Curl, Hip Thrust. Ini belum ada angkanya
> sama sekali, jadi di layar Kekuatan kolom persen targetnya masih kosong.
>
> 2. Target putra sama putri bedanya cuma di T Test ya ka? Yang lain aku samain
> dulu buat sementara.
>
> 3. 1 Leg Balance satuannya menit atau detik ka? Di Excel ketulis 0,02 sampai
> 1,00 menit. Kalau menit berarti 0,02 itu cuma 1 detik, kayaknya ada yang
> kebalik 🙏

**Pesan 4** *(agak sensitif, kirim kalau obrolannya udah enak)*

> Oh iya ka, ini aku nemu pas ngecek file Excelnya. Di sheet 1 RM, yang ada
> beban sama repetisinya cuma baris paling atas. Baris di bawahnya itu hasil
> hitungan dari baris atas dikali 95%, 90%, 85%, dan seterusnya turun.
>
> Jadi aku mau mastiin dulu ka: atlet yang lain emang pernah dites 1RM, atau
> angkanya sengaja diturunin dari satu orang? Aku tanya soalnya kalau masuk
> sistem apa adanya, nanti kebaca sebagai hasil tes beneran, takutnya kepakai
> di naskah ka 🙏

---

## Catatan untuk pengirim

- **Jangan kirim unduhan Excel audit dari sistem sekarang.** Isi sistem masih
  data contoh bikinan seeder: 5 sesi tes, angkanya karangan semua. Excel audit
  baru berguna setelah data tes yang asli masuk.
- Dua hal ini **jangan lewat WA**, simpan buat ketemu atau telepon karena butuh
  penjelasan: (a) sistem memakai konstanta Epley versi Excel klien
  `beban x (1 + 0,0333 x rep)`, bukan rumus baku `rep/30`; (b) untuk Sprint
  20 m dan T Test, angka %Performance sistem akan berbeda dari Excel. Keduanya
  masuk angka naskah, jadi perlu disepakati sadar, bukan lewat chat sambil lalu.
- Revisi "jangan spesifik sepak takraw, umum PPLM DKI Jakarta saja" (Ka Naufal,
  2 Desember) **sudah beres**: tidak ada satu pun kata "takraw" di kedua PDF
  maupun di layar aplikasi.
- Kalau Ka Naufal jawab lewat voice note, tulis ulang jawabannya di
  `docs/keputusan-developer-rilis-sempro.md` beserta tanggalnya. Angka target
  masuk naskah tesis; jawaban yang cuma ada di chat akan hilang.
