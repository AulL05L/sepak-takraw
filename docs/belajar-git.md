# Belajar git di VS Code dengan proyek PeakLab

Panduan ini menjelaskan apa yang sudah kita lakukan, kenapa, dan langkah yang
akan dipakai setiap kali sistem diubah.

## 1. Gambaran besar

Bayangkan git sebagai **buku catatan riwayat** proyek.

- **Repository (repo)**: folder proyek yang riwayatnya dicatat git. Folder
  `C:\laragon\www\sepak-takraw` adalah repo lokal di laptop.
- **GitHub**: tempat menyimpan salinan repo di internet. Repo kita:
  https://github.com/AulL05L/sepak-takraw (publik, bisa dilihat siapa saja).
- **Remote `origin`**: nama panggilan untuk alamat repo di GitHub.

Git tidak menyimpan otomatis. Kamu yang memutuskan kapan sebuah perubahan
dicatat.

## 2. Tiga tempat sebuah perubahan berada

```
  folder kerja  ──stage (+)──▶  staged  ──commit──▶  riwayat lokal  ──push/sync──▶  GitHub
  (file diedit)                 (siap)                (tercatat)                     (terkirim)
```

1. **Folder kerja**: kamu mengedit file. VS Code menampilkannya di *Changes*.
2. **Staged**: kamu memilih file mana yang ikut dicatat, dengan tombol **+**.
3. **Commit**: catatan resmi dengan pesan. Tersimpan di laptop.
4. **Push / Sync**: mengirim commit ke GitHub.

Kebalikannya, **pull** menarik commit dari GitHub ke laptop. **Sync Changes** di
VS Code melakukan pull lalu push sekaligus.

## 3. Huruf di samping nama file

| Huruf | Arti |
|---|---|
| U | Untracked: file baru yang belum pernah dicatat git |
| A | Added: file baru yang sudah di-stage |
| M | Modified: file lama yang isinya berubah |
| D | Deleted: file dihapus |

## 4. Pesan commit

Pola yang dipakai proyek ini: `jenis: penjelasan singkat`.

| Jenis | Dipakai untuk |
|---|---|
| `feat` | fitur baru |
| `fix` | perbaikan bug |
| `docs` | dokumen saja |
| `chore` | urusan rapi-rapi, misalnya `.gitignore` |
| `test` | tes saja |

Contoh: `feat: peran pengelola dan akun pelatih per cabor`.

Satu commit sebaiknya satu maksud. Lebih mudah dibaca dan lebih mudah dibatalkan
bila salah.

## 5. Branch dan pull request

- **Branch** adalah jalur kerja terpisah. `master` adalah jalur utama. Membuat
  branch `data-pplm` berarti bekerja tanpa mengganggu `master`.
- **Pull request (PR)** adalah permintaan menggabungkan branch ke `master` di
  GitHub. Di halaman PR kamu bisa memeriksa *Files changed* sebelum menggabung.
- **Merge** menggabungkan branch. Setelah itu branch boleh dihapus, karena
  isinya sudah masuk ke `master`.

Di grafik VS Code, branch terlihat sebagai garis warna lain yang memisah dari
garis `master`, lalu bergabung kembali di titik merge.

## 6. `.gitignore`: pagar untuk file yang tidak boleh ikut

File yang cocok dengan aturan di `.gitignore` tidak pernah muncul di Changes,
jadi tidak bisa ter-commit secara tidak sengaja. Di proyek ini yang dipagari:

- `.env`: sandi database dan kunci aplikasi.
- `*.sqlite`: database, termasuk data atlet.
- `*.xlsx`, `*.xls`, `*.csv`: file data klien.
- `/docs/data-pplm/`: semua data asli dari Ka Naufal, apa pun formatnya.

Karena repo publik, aturan ini penting. Sebelum commit, selalu lihat daftar
Changes. Bila ada file data atlet yang muncul, jangan di-commit, tambahkan
aturannya dulu di `.gitignore`.

## 7. Yang sudah kita lakukan (20 Desember 2026)

| Langkah | Gunanya |
|---|---|
| Membuat repo kosong di GitHub, lalu `git remote add origin` | menyambungkan repo laptop ke GitHub |
| `git push -u origin --all` | mengirim semua branch dan riwayat, dan menghubungkan tiap branch dengan pasangannya di GitHub |
| Commit 3 file docs di VS Code | latihan stage, commit, sync |
| Membuat branch `data-pplm` | bekerja terpisah dari `master` |
| Menambah `/docs/data-pplm/` ke `.gitignore` | PDF data voli pasir sempat muncul di Changes; aturan ini menutupnya |
| Commit, Publish Branch | mengirim branch baru ke GitHub |
| Pull request #1, merge, hapus branch | menggabungkan aturan ke `master` lewat jalur resmi |
| Pindah ke `master`, Sync, hapus branch lokal | menyamakan laptop dengan GitHub |

## 8. Alur kerja untuk setiap perubahan sistem

Dipakai mulai pekerjaan akses per cabor:

1. **Pastikan `master` terbaru**: pindah ke `master`, klik Sync.
2. **Buat branch** untuk pekerjaan itu, misalnya `akses-per-cabor`.
3. Perubahan dikerjakan (oleh Claude atau kamu).
4. **Periksa Changes**: file apa saja yang berubah, dan pastikan tidak ada data
   atlet.
5. **Stage dan commit** per maksud, dengan pesan sesuai pola di bagian 4.
6. **Publish Branch / Sync**.
7. **Buat pull request** di GitHub, baca *Files changed*, lalu merge.
8. **Kembali ke `master`**, Sync, hapus branch.

## 9. Bila ada yang salah

| Situasi | Yang dilakukan |
|---|---|
| Salah stage file | klik **−** di samping file di Staged Changes |
| Ingin membuang perubahan sebuah file yang belum di-commit | klik ikon panah melengkung (Discard). Hati-hati: isinya hilang |
| Pesan commit salah, belum di-push | Commit menu (⋯) lalu *Undo Last Commit*, perubahan kembali ke Staged |
| Terlanjur commit file data atlet, belum di-push | jangan push. Undo Last Commit, tambahkan aturan `.gitignore`, lalu unstage file itu |
| Terlanjur push file data atlet | jangan panik dan jangan hapus sendiri. Minta bantuan: menghapus file dari riwayat GitHub perlu langkah khusus |
| Jendela `COMMIT_EDITMSG` muncul | kamu menekan Commit tanpa pesan. Tulis pesan di baris pertama, simpan, tutup tab |
