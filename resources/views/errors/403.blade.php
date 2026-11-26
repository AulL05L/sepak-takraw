@extends('layouts.app')

@section('title', 'Tidak terbuka untuk peran Anda · '.config('app.name'))

@section('content')
    {{--
        Penolakan di aplikasi ini disengaja, bukan kecelakaan: tiap peran hanya
        melihat yang ia perlukan, dan itu salah satu alasan sistemnya bisa
        dipertanggungjawabkan. Jadi halaman ini menyatakan aturannya, tidak
        meminta maaf, dan tidak pernah menampilkan pesan pengecualian apa pun.
    --}}
    <div class="mx-auto max-w-xl">
        <h1 class="sp-judul">Layar ini tidak terbuka untuk peran Anda</h1>

        @auth
            <p class="sp-redup mt-3">
                Anda masuk sebagai {{ auth()->user()->role->label() }}. Pembatasan ini disengaja:
                tiap peran hanya melihat data yang ia perlukan untuk bekerja.
            </p>
            <p class="sp-bantuan mt-3">
                Menu berisi layar yang terbuka untuk Anda. Kalau Anda merasa seharusnya bisa
                membuka layar ini, hubungi pelatih fisik yang membuatkan akun Anda.
            </p>

            <div class="mt-6">
                <a href="{{ auth()->user()->homePath() }}" class="sp-tombol sp-tombol-utama">Kembali ke layar saya</a>
            </div>
        @else
            <p class="sp-redup mt-3">
                Layar ini hanya untuk pengguna yang sudah masuk.
            </p>

            <div class="mt-6">
                <a href="/login" class="sp-tombol sp-tombol-utama">Masuk</a>
            </div>
        @endauth
    </div>
@endsection
