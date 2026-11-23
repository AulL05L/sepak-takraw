@extends('layouts.app')

@section('title', 'Sesi latihan baru · AMS Sepaktakraw')

@section('content')
    <span class="sp-kicker">Sesi latihan</span>
    <h1 class="sp-judul mt-1">Catat sesi baru</h1>

    @include('latihan._form', ['tanggalMaks' => $tanggal])
@endsection
