# Sistem Desain AMS Sepaktakraw

Diturunkan dari kanvas **"Dasbor Cabor Star Performance"** (artboard `Komponen` dan `Ponsel`), 22 November 2026.
Sumber kebenaran di repo ini: [`resources/css/app.css`](../resources/css/app.css).

> **Catatan izin.** Sistem desain ini berasal dari Star Performance milik Coach Fariz. Butir "izin Coach Fariz soal pola atau kode Star Performance" di dokumen konteks proyek masih terbuka. Aulia memutuskan memakainya pada 22 November 2026.

## Perbedaan dari proyek sebelumnya

Di Star Performance token hidup di `public/css/star.css`. Di sini token tinggal di `resources/css/app.css` yang dibangun Vite, karena:

1. Proyek ini sudah memakai Tailwind 4 dan Vite; satu pipeline lebih sedikit yang bisa rusak.
2. CSP produksi memakai `script-src 'self'` dan `style-src 'self'`. Berkas hasil build dilayani dari origin yang sama tanpa pengecualian tambahan.
3. Token ditulis di blok `@theme` Tailwind, jadi tersedia dua cara sekaligus: sebagai custom property (`var(--color-aksen)`) dan sebagai utility (`text-aksen`, `bg-kartu`, `border-garis`).

## Dua belas token resmi

| Token | Nilai | Dipakai untuk |
| --- | --- | --- |
| `--color-aksen` | `#FF6B00` | Garis atas kartu pokok, penanda nav aktif, batang grafik |
| `--color-aksen-tua` | `#E65100` | Latar tombol utama, bilah kepala, angka utama |
| `--color-latar` | `#000000` | Latar halaman dan latar isian |
| `--color-kartu` | `#0D0D0D` | Latar kartu, panel, bilah nav |
| `--color-krem` | `#1F160F` | Latar lencana aksen, alur bilah kemajuan |
| `--color-teks` | `#F6EFE7` | Teks utama |
| `--color-redup` | `#A29485` | Keterangan, kepala tabel, label |
| `--color-galat` | `#FF6B6B` | Keadaan perlu perhatian, tombol bahaya |
| `--color-sukses` | `#4ADE9B` | Teks keadaan aman |
| `--color-sukses-latar` | `#0E2A20` | Latar lencana sukses |
| `--color-nonaktif` | `#241C17` | Latar lencana netral |
| `--color-seri-lalu` / `--color-seri-kini` | `#4C7FB8` / `#E8791A` | Dua seri pada grafik perbandingan |

**Tidak ada warna baru.** Nada turunan dihitung dengan `color-mix()` dari token di atas:

| Turunan | Rumus |
| --- | --- |
| `--color-garis` | teks 14% + kartu |
| `--color-garis-samar` | teks 8% + kartu |
| `--color-aksen-latar` | aksen 16% + kartu |
| `--color-galat-latar` | galat 14% + kartu |
| `--color-sorot` | teks 5% + kartu |

## Tipografi

Tumpukan font sistem: `system-ui, -apple-system, "Segoe UI", sans-serif`. Tidak ada webfont, jadi tidak ada permintaan jaringan tambahan dan tidak ada bobot yang hilang.

| Peran | Kelas | Nilai |
| --- | --- | --- |
| Judul halaman | `.sp-judul` | 1,45rem / 800 / spasi −0,01em |
| Kepala bagian | `.sp-kepala-bagian` | 0,78rem / 700 / spasi 0,1em / kapital / redup |
| Kicker | `.sp-kicker` | 11px / 700 / spasi 0,12em / kapital / redup |
| Teks isi | bawaan `body` | 15px / tinggi baris 1,5 |
| Keterangan | `.sp-redup` | 0,875rem / redup |
| Angka utama | `.sp-angka-utama` | 1,75rem / 800 / spasi −0,02em / aksen-tua |

Radius: `--radius-sp` 7px untuk tombol, isian, dan chip; `--radius-kartu` 13px untuk kartu; 999px untuk lencana.

## Komponen

| Kelas | Catatan |
| --- | --- |
| `.sp-kartu` | Panel baku |
| `.sp-kartu-angka` | Garis 3px di sisi atas menyatakan KEADAAN lewat `data-keadaan="pokok\|aman\|perhatian"`, sehingga sebaris kartu terbaca sebelum angkanya dibaca |
| `.sp-lencana` + `-aksen` / `-sukses` / `-galat` | Pil 11px/700 |
| `.sp-tombol` + `-utama` / `-kedua` / `-bahaya` | Tiga rupa, tiga maksud. Tinggi minimal 44px |
| `.sp-tautan-bahaya` | Tautan merah untuk aksi merusak yang jarang |
| `.sp-pesan` + `-sukses` / `-galat` / `-ingat` | Kotak pemberitahuan |
| `.sp-tabel` di dalam `.sp-kartu.sp-gulung` | Tabel menggulir DI DALAM kartunya, kolomnya tidak dibuang |
| `.sp-kepala`, `.sp-nav`, `.sp-isi`, `.sp-badan` | Kerangka aplikasi |

## Yang mengikat

1. **Tidak ada yang dikurangi di layar sempit.** Navigasi jadi laci berpemicu kotak centang CSS; tabel menggulir di dalam kartunya. Tidak ada kolom atau menu yang dihapus hanya karena layarnya kecil.
2. **Sasaran sentuh 44px, isian 16px.** Di bawah 16px iOS memperbesar seluruh halaman begitu isian difokus.
3. **JavaScript peningkat, bukan syarat.** Tanpa skrip sebaris: CSP produksi menolaknya tanpa satu pun galat yang terlihat. Aturan ini dijaga `tests/Feature/Security/NoInlineHandlersTest.php`, yang memindai seluruh Blade untuk atribut `on*=`. Konfirmasi memakai atribut `data-confirm`, ditangani `resources/js/app.js`.
4. **Kertas selalu terang.** Blok `@media print` menyetel ulang seluruh token ke nilai terang; latar gelap keluar kosong dari pencetak.
5. **Oranye di bilah nav berarti satu hal:** halaman yang sedang dibuka. Tautan yang membawa keluar aplikasi diredupkan, tidak pernah beroranye.
6. **Cahaya aksen hanya pada tombol utama saat disorot dan penanda nav aktif.** Tombol bahaya tidak pernah bercahaya: ia bukan tindakan yang dianjurkan.
7. **Warna tidak pernah jadi satu-satunya penanda.** Chip perubahan membawa panah, lencana membawa kata, kartu angka membawa label.

## Yang belum dikerjakan

- Komponen grafik (`--color-seri-lalu` / `--color-seri-kini`) belum dipakai; menyusul di P3 dan P6.
- Chip perubahan (`↑ 3,42`) belum ada komponennya; menyusul bersama baseline readiness di P4.
- `/impeccable audit` belum dijalankan. Kontras sudah diikuti dari kanvas asal, tapi belum diaudit alat.
