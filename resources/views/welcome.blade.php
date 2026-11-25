@extends('layouts.app')

@section('title', config('app.name'))

@section('content')
    <div class="mx-auto max-w-xl">
        <span class="sp-kicker">PPLM Sepaktakraw DKI Jakarta</span>
        <h1 class="sp-judul mt-1">Athlete Monitoring System</h1>
        <p class="sp-redup mt-2">
            Pemantauan kesiapan harian, beban latihan, dan tes fisik atlet. Akses hanya untuk atlet,
            pelatih, dan manajemen yang sudah dibuatkan akun.
        </p>

        <div class="mt-6">
            <a href="/login" class="sp-tombol sp-tombol-utama">Masuk</a>
        </div>

        <p class="sp-bantuan mt-8">
            Identitas atlet disimpan sebagai kode, tanpa nama asli.
        </p>
    </div>
@endsection
