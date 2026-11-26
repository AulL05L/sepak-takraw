@extends('layouts.app')

@section('title', 'Halaman tidak ada · '.config('app.name'))

@section('content')
    {{--
        Alamat yang tidak cocok rute mana pun ditangani di luar grup web, jadi
        halaman ini tampil tanpa sesi dan menampilkan cabang tamu meski
        penggunanya sedang masuk. Rute cadangan bisa memperbaikinya, tetapi
        membuat POST ke alamat tak dikenal menjawab 405, bukan 404 — dan dua
        test keamanan memakai 404 itu untuk membuktikan rute pendaftaran dan
        pintasan pengembangan benar-benar tidak ada. Sinyal keamanan itu lebih
        berharga daripada tombol yang lebih tepat di layar ini.
    --}}
    <div class="mx-auto max-w-xl">
        <h1 class="sp-judul">Halaman ini tidak ada</h1>

        <p class="sp-redup mt-3">
            Alamatnya mungkin salah ketik, atau data yang dituju sudah dihapus.
        </p>

        <div class="mt-6">
            @auth
                <a href="{{ auth()->user()->homePath() }}" class="sp-tombol sp-tombol-utama">Kembali ke layar saya</a>
            @else
                <a href="/login" class="sp-tombol sp-tombol-utama">Masuk</a>
            @endauth
        </div>
    </div>
@endsection
