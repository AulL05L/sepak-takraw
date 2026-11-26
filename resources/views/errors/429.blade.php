@extends('layouts.app')

@section('title', 'Terlalu banyak percobaan · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-xl">
        <h1 class="sp-judul">Terlalu banyak percobaan</h1>

        <p class="sp-redup mt-3">
            Percobaan masuk dan permintaan data dibatasi supaya akun tidak bisa ditebak paksa.
            Tunggu sekitar satu menit, lalu coba lagi.
        </p>

        <div class="mt-6">
            @auth
                <a href="{{ auth()->user()->homePath() }}" class="sp-tombol sp-tombol-utama">Kembali ke layar saya</a>
            @else
                <a href="/login" class="sp-tombol sp-tombol-utama">Kembali ke layar masuk</a>
            @endauth
        </div>
    </div>
@endsection
