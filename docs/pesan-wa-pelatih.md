# Pesan WhatsApp ke pelatih

Teks siap tempel. Tiap blok dikirim sebagai satu pesan, jangan digabung jadi
satu dinding teks. Isi dulu `[nama]`.

Nada: ngobrol biasa, bukan surat. Kalau ragu, baca ulang sambil bayangin
ngomong langsung — kalau nggak mungkin lu ucapin, tulis ulang.

---

## A. Minta data atlet (kirim bareng file Excelnya)

**Pesan 1**

> Pagi Pak/Bu, saya [nama] yang bikin PeakLab 🙏
>
> Aplikasinya udah siap diisi data atlet yang asli nih. Tapi saya nggak mau
> ambil sendiri dari file Excel biomotor tim, soalnya pas saya lihat, sebagian
> barisnya belum lengkap — ada yang cuma ada namanya aja, belum ada posisi atau
> tanggal lahirnya. Di situ juga nggak ada kode atletnya, jadi saya nggak bisa
> mastiin baris mana punya siapa.

**Pesan 2** *(lampirkan file di sini)*

> Ini saya kirim file Excelnya Pak/Bu. Yang diisi cuma kotak kuningnya aja:
> nama, L/P, tanggal lahir, posisi, tinggi badan, sama email tiap atlet.
>
> Kalau ada yang belum pasti, dikosongin aja terus ditulis di kolom Catatan.
> Mendingan kosong daripada dikira-kira, soalnya kalau salah malah repot
> benerinnya nanti.

**Pesan 3**

> Oiya di lembar terakhir ada 3 pertanyaan singkat. Yang paling penting yang
> nomor 1: berapa atlet yang mau dimasukin ke sistem? Soalnya di dokumen
> penelitian tertulis 11 atlet, tapi di Excel biomotor ada 25 baris 🙏

---

## B. Verifikasi angka target tes fisik

Kirim setelah A, atau di hari lain. Jangan barengan — dua permintaan sekaligus
lewat WA biasanya cuma dijawab satu.

**Pesan 1**

> Pak/Bu, satu lagi yang perlu saya pastiin: angka target tiap tes.
>
> Ini angka yang dipakai sistem buat ngitung "berapa persen dari target", dan
> yang nentuin warna merah/kuning/hijau di layar. Jadi kalau angkanya meleset,
> semua warnanya ikut meleset.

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
> Kalau ada yang salah tinggal bilang yang mana aja Pak/Bu, nggak usah semuanya.

**Pesan 3**

> Terus ada 3 yang saya belum tahu:
>
> 1. Target 1RM-nya berapa ya? Yang 7 gerakan: Squat, Deadlift, Bench Press,
> Lat Pull Down, Leg Extension, Leg Curl, Hip Thrust. Ini belum ada angkanya
> sama sekali, jadi di layar Kekuatan kolom persen targetnya masih kosong.
>
> 2. Target putra sama putri bedanya cuma di T Test ya? Yang lain saya samain
> dulu buat sementara.
>
> 3. 1 Leg Balance itu satuannya menit atau detik? Di Excel ketulis 0,02 sampai
> 1,00 menit. Kalau menit berarti 0,02 itu cuma 1 detik, kayaknya ada yang
> kebalik.

**Pesan 4** *(yang ini agak sensitif, kirim kalau obrolannya udah enak)*

> Satu lagi Pak/Bu, ini saya nemu pas ngecek file Excelnya. Di sheet 1 RM,
> yang ada beban sama repetisi aslinya cuma baris paling atas. Baris di
> bawahnya itu hasil hitungan dari baris atas dikali 95%, 90%, 85%, dan
> seterusnya turun.
>
> Jadi saya mau mastiin dulu: atlet yang lain emang pernah dites 1RM, atau
> angkanya memang sengaja diturunin dari satu orang? Saya tanya karena kalau
> masuk sistem apa adanya, nanti kebaca sebagai hasil tes beneran 🙏

---

## Catatan untuk pengirim

- **Jangan kirim unduhan Excel audit dari sistem sekarang.** Isi sistem masih
  data contoh bikinan seeder: 5 sesi tes, angkanya karangan semua. Excel audit
  baru berguna setelah data tes yang asli masuk.
- Dua hal ini **jangan lewat WA**, simpan buat ketemu langsung karena butuh
  penjelasan: (a) sistem memakai konstanta Epley versi Excel mereka
  `beban x (1 + 0,0333 x rep)`, bukan rumus baku `rep/30`; (b) untuk Sprint
  20 m dan T Test, angka %Performance sistem akan berbeda dari Excel.
- Kalau pelatih jawab lisan atau voice note, tulis ulang jawabannya di
  `docs/keputusan-developer-rilis-sempro.md` beserta tanggalnya. Jawaban yang
  cuma ada di chat akan hilang.
