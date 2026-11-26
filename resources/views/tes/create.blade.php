@extends('layouts.app')

@section('title', 'Sesi tes baru · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Sesi tes</span>
    <h1 class="sp-judul mt-1">Buat sesi tes</h1>

    @include('tes._form')
@endsection
