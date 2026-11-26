@extends('layouts.app')

@section('title', 'Ubah sesi latihan · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Sesi latihan</span>
    <h1 class="sp-judul mt-1">Ubah sesi {{ $sesi->session_date->translatedFormat('j F Y') }}</h1>

    @include('latihan._form', ['tanggalMaks' => now(config('app.timezone'))->toDateString()])
@endsection
