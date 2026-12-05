<!DOCTYPE html>
{{--
    Tata letak laporan cetak: kertas A4 putih tanpa menu. Di layar tampil
    sebagai pratinjau kertas dengan bilah alat (kembali, cetak atau simpan
    PDF, unduh Excel); saat dicetak bilah alat hilang dan hanya kertasnya
    yang keluar. PDF dibuat lewat "Simpan sebagai PDF" di dialog cetak
    peramban, jadi tidak perlu paket pembuat PDF di server.
--}}
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="sp-cetak-badan">
    <div class="sp-cetak-alat" role="toolbar" aria-label="Alat laporan">
        <a href="@yield('kembali', '/')" class="sp-tombol sp-tombol-garis">&larr; Kembali</a>
        <span class="sp-cetak-alat-judul">@yield('judul-alat')</span>
        @yield('pindah-laporan')
        <span class="sp-cetak-alat-aksi">
            @yield('alat-tambahan')
            <button type="button" class="sp-tombol sp-tombol-utama" data-cetak>Cetak / Simpan PDF</button>
        </span>
    </div>

    <main class="sp-kertas">
        @yield('content')
    </main>
</body>
</html>
