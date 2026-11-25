@extends('layouts.app')

@section('title', 'Ubah sesi tes · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Sesi tes</span>
    <h1 class="sp-judul mt-1">Ubah sesi tes</h1>

    @include('tes._form')
@endsection
