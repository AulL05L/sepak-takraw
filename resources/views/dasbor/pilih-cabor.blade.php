@extends('layouts.app')

@section('title', 'Pilih cabor · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Semua cabor</span>
    <h1 class="sp-judul mt-1">{{ ucfirst($judul) }} dibaca per cabor</h1>
    <p class="sp-redup mt-2 sp-bantuan-lebar" data-bantuan-tetap>
        Tiap cabor punya item tes, target, dan posisi sendiri, jadi atlet tidak dibandingkan lintas cabor. Pilih satu cabor.
    </p>

    <div class="sp-pilih-cabor mt-6">
        @foreach (App\Support\Cabor\Cabor::daftar() as $kunci => $nama)
            <form method="POST" action="{{ route('cabor-aktif') }}">
                @csrf
                <input type="hidden" name="cabor" value="{{ $kunci }}">
                <button type="submit" class="sp-tombol sp-tombol-blok">{{ $nama }}</button>
            </form>
        @endforeach
    </div>
@endsection
