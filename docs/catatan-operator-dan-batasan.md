# Catatan Operator dan Batasan yang Dinyatakan — PeakLab

Diperbarui: 25 November 2026 · untuk demo sempro akhir November 2026

Dokumen ini dua hal sekaligus:

1. **Catatan operator** — jebakan yang bisa menghilangkan data kalau langkahnya salah. Dibaca sebelum menyentuh seeder atau master item di basis data yang sudah berisi data.
2. **Batasan yang dinyatakan** — tiga keterbatasan privasi ringkasan manajemen, ditulis supaya bisa dikutip naskah tesis dan dijawab di depan penguji tanpa mengarang.

---

## 1. Catatan operator

### 1.1 Memperbaiki data `TestItemSeeder` TIDAK sampai ke basis data yang sudah ada

`TestItemSeeder` idempoten dengan cara mencari baris berdasarkan **nama** dan hanya membuat yang belum ada. Baris yang sudah ada **tidak pernah ditimpa** — itu memang dikehendaki, supaya perubahan operator (mengaktifkan lagi Y-Shaped, mengisi target) tidak tertimpa seeder.

Akibatnya: mengoreksi satuan, tipe hitung, arah `higher_is_better`, atau target di berkas seeder **tidak mengubah apa pun** di basis data yang sudah diseed. Baris itu harus diperbarui langsung (lewat layar master item kalau ada, atau `php artisan tinker` / SQL `UPDATE` pada `test_items`).

### 1.2 JANGAN hapus item tes lalu seed ulang

`test_results.test_item_id` memakai `cascadeOnDelete`. **Menghapus satu item tes menghapus seluruh hasil tes untuk item itu, dari semua atlet dan semua sesi**, tanpa konfirmasi dan tanpa cara mengembalikannya.

"Hapus lalu seed ulang" adalah cara yang terasa paling cepat untuk memperbaiki baris item yang salah (lihat 1.1). Jangan dipakai. Perbarui barisnya di tempat.

Untuk menyingkirkan item dari layar, nonaktifkan (`is_active = false`): riwayatnya tetap utuh dan tetap tampil sebagai item lama.

### 1.3 Mengganti nama item di seeder membuat baris BARU di samping yang lama

Karena pencocokan idempoten memakai nama (1.1), mengubah `'Sprint 20 m'` menjadi `'Sprint 20 meter'` di seeder lalu menjalankannya akan **menambah** item kedua, bukan mengganti nama yang pertama. Hasil tes lama tetap menempel pada baris lama, dan dua item mirip muncul berdampingan di dasbor.

Ganti namanya langsung di basis data, bukan lewat seeder.

### 1.4 RPE yang sudah diisi atlet tidak bisa dikosongkan dari layar pelatih

Pada formulir sesi latihan, memilih **"Belum ada"** pada RPE seorang atlet **tidak menghapus** RPE yang sudah atlet itu isi — nilainya dibiarkan apa adanya. Untuk mengoreksi, pilih angka yang benar, atau minta atlet mengubahnya sendiri. Keterangan ini juga tertulis di layar formulirnya.

### 1.5 Data contoh demo dipaku ke hari ia diseed

`DemoDataSeeder` menyimpan penanda `demo.data_contoh`, dan dijalankan ulang ia hanya melewatkan (sambil mencetak tanggal penandanya). Seluruh tanggalnya relatif terhadap hari pembuatan, jadi data minggu lalu memperlihatkan seluruh atlet "belum mengisi" dan tanpa sesi latihan hari ini.

**Seed ulang pada pagi hari demo, di basis data bersih:**

```sh
php artisan migrate:fresh --seed            # basis data bersih + akun login
php artisan db:seed --class=DemoDataSeeder  # data contoh sepuluh minggu
```

Jangan jalankan `migrate:fresh` pada basis data yang berisi data atlet sungguhan.

---

## 2. Batasan yang dinyatakan (boleh dikutip)

Ketiga butir ini tentang ringkasan manajemen `/ringkasan`, yang menerbitkan angka tingkat kelompok dengan ambang **k = 3**: setiap rerata atau hitungan hanya tampil bila dihitung dari sedikitnya tiga atlet yang mengisi, dan bila satu posisi saja jatuh di bawah ambang, seluruh rerata posisi hari itu ditahan.

1. **Agregat langsung dapat dibedakan antar-muat-ulang.** Dua pemuatan berurutan yang berselisih satu pengisi baru memperlihatkan satu bucket status naik satu. Ini sifat bawaan agregat yang diperbarui langsung; ia hanya dikurangi, bukan dihilangkan, dengan menampilkan hitungan status baru setelah sedikitnya tiga atlet mengisi.

2. **Ambang k = 3 lemah terhadap orang dalam.** Dua atlet yang mengetahui skornya sendiri dapat menghitung skor atlet ketiga dari rerata kelompok tiga orang. Perlindungan ini menghalangi pembaca luar seperti manajemen, bukan sesama anggota kelompok.

3. **Homogenitas status.** Bila ketiga pengisi yang statusnya terlihat semuanya hijau, pengisi di posisi yang tertutup juga hijau. Yang bocor adalah **atributnya** (kategori warna), bukan **skornya**, dan hanya ketika seluruh status yang terlihat seragam. Karena itu ini tidak memblokir rilis: ambang k melindungi angka, dan kebocoran atribut pada keadaan seragam adalah batas yang diketahui dari penutupan berbasis k mana pun. Menutupnya butuh mekanisme lain (mis. derau terkalibrasi), yang akan mengubah angka yang masuk naskah tesis, dan itu tidak boleh terjadi tanpa persetujuan klien.
