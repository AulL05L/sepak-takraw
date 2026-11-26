@extends('layouts.app')

@section('title', 'Sesi berakhir · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-xl">
        <h1 class="sp-judul">Sesi Anda sudah berakhir</h1>

        {{--
            Yang paling penting di layar ini bukan penyebabnya, melainkan nasib
            isian yang barusan diketik: pelatih yang baru mengisi kehadiran 24
            atlet perlu tahu secepatnya bahwa isian itu tidak terkirim.
        --}}
        <p class="sp-redup mt-3">
            Demi keamanan, sesi berakhir setelah lama tidak dipakai. Isian yang barusan Anda
            kirim <strong>tidak tersimpan</strong>.
        </p>
        <p class="sp-bantuan mt-3">
            Masuk lagi, lalu ulangi pengisiannya.
        </p>

        <div class="mt-6">
            <a href="/login" class="sp-tombol sp-tombol-utama">Masuk lagi</a>
        </div>
    </div>
@endsection
