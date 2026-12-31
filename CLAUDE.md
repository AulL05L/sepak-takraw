<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

# Aturan kerja PeakLab

PeakLab adalah sistem pemantauan atlet. Baca `docs/konteks-peaklab.md` sebelum
mulai. Bila aturan umum sebuah skill berbeda dengan bagian ini, ikuti bagian ini.

## Dokumen yang dipakai skill

| Yang dicari skill | Di project ini |
|---|---|
| `docs/PRD.md`, `docs/briefs/` | `docs/konteks-peaklab.md` dan `docs/superpowers/specs/` |
| `docs/pertanyaan.md` | `docs/konteks-peaklab.md` bagian 7 |
| `docs/testing.md` | Folder `tests/` dan `docs/temuan-excel-klien.md` |
| `docs/security.md` | `docs/catatan-operator-dan-batasan.md` dan `tests/Feature/Security/` |

`docs/inventaris-sistem.md` sebagian sudah lama. Cocokkan dengan kode.

## Aturan data atlet

1. **Rumus dan batas warna harus punya sumber**, yaitu berkas klien, literatur di
   halaman Dasar ilmiah, atau keputusan yang tercatat. Yang belum disetujui
   ditandai sementara. Jangan mengarang angka.
2. **Kosong berarti belum dites, bukan nol.** Data kosong tidak boleh menaikkan
   atau menurunkan nilai. Target yang tidak ada di berkas dibiarkan kosong.
3. **Target mengikuti cabor dan gender.** Bila gender belum diketahui, jangan
   menebaknya.
4. **Tanggal dan angka perkiraan diberi tanda**, dan tidak ditampilkan seolah asli.
5. **Saran pemulihan hanya membantu.** Pelatih yang memutuskan. Sistem tidak
   memberi diagnosis.
6. **Jawaban kesehatan dan keluhan atlet dibatasi per peran.** Perubahan pada siapa
   yang boleh melihatnya selalu tingkat merah.

## Tingkat risiko tambahan untuk `ubah-program`

- **Kuning:** rumus, satuan, target, pembulatan, atau batas warna. Cek juga
  dasbor, laporan cetak, dan Excel yang memakai angka yang sama.
- **Merah:** item tes, impor data, tabel hasil tes, dan hak akses. Salin dulu
  berkas `database/*.sqlite` yang terkena, dengan nama
  `<nama>.sebelum-<perubahan>-<tanggal>.sqlite`.
- Jangan menghapus item tes. Semua hasil tes item itu ikut terhapus.

## Pengecualian untuk mencocokkan angka

`audit-program` boleh membaca berkas klien dan `database/pplm.sqlite` hanya bila
pemilik project meminta angkanya dicocokkan. Syaratnya:

- Hanya dibaca. Database dibuka dalam mode baca saja, dan berkas Excel tidak diubah.
- Laporan menyebut nomor baris dan sel, tanpa nama atau tanggal lahir atlet.
- Data itu tidak disalin ke kode, tes, dokumen, Git, atau layanan luar.
- Hitung ulang dari angka mentahnya, jangan hanya membandingkan hasil akhir.

`.env` tetap tidak dibaca.

## Tes dan Git

- Pakai PHP 8.3 Laragon. PHP bawaan masih 8.2:
  `/c/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe vendor/bin/phpunit --no-progress`
- Tes memakai SQLite di memori, jadi tidak menyentuh data atlet. Jalankan per
  folder bila lama. `tests/Feature/DemoSeederTest.php` paling lambat.
- Repo ini publik. Nama dan data asli atlet hanya boleh ada di database lokal atau
  produksi.
- Commit dan push dilakukan pemilik project, kecuali ia memintanya.
