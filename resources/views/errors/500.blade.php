<!DOCTYPE html>
{{--
    Berdiri sendiri dengan sengaja: tanpa layout, tanpa @vite, tanpa auth(), dan
    tanpa satu pun kueri. Halaman ini tampil justru ketika ada yang rusak, dan
    yang paling mungkin rusak adalah basis data atau berkas aset. Halaman galat
    yang ikut gagal meninggalkan layar kosong, dan itu lebih buruk daripada
    tampilan yang sederhana. Warnanya disalin dari token --color-* supaya tetap
    satu keluarga dengan sisa aplikasi.
--}}
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>Ada yang salah · PeakLab</title>
    <style>
        body { margin: 0; min-height: 100vh; background: #000000; color: #F6EFE7;
               font-family: system-ui, -apple-system, "Segoe UI", sans-serif; line-height: 1.5;
               display: flex; align-items: center; justify-content: center; padding: 24px; }
        main { max-width: 34rem; }
        h1 { margin: 0 0 12px; font-size: 26px; line-height: 1.2; letter-spacing: -0.01em; }
        p { margin: 0 0 12px; color: #A29485; font-size: 15px; }
        a { display: inline-block; margin-top: 12px; padding: 12px 20px; min-height: 44px;
            box-sizing: border-box; background: #E65100; color: #0D0D0D; font-weight: 700;
            text-decoration: none; border-radius: 10px; }
        a:hover { background: #FF6B00; }
        a:focus-visible { outline: 3px solid #F6EFE7; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <h1>Ada yang salah di sistem</h1>
    <p>Permintaan Anda gagal diproses. Kesalahan ini tercatat di peladen, jadi tidak perlu dilaporkan ulang.</p>
    <p>Coba lagi sebentar lagi. Kalau terus terjadi, beri tahu pengembang beserta jam kejadiannya.</p>
    <a href="/">Kembali ke halaman depan</a>
</main>
</body>
</html>
