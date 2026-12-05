@extends('layouts.app')

@section('title', 'Ubah atlet '.$athlete->label.' · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Master atlet</span>
    <h1 class="sp-judul mt-1">Ubah {{ $athlete->label }}</h1>

    <form method="POST" action="/atlet/{{ $athlete->id }}" class="mt-6 max-w-2xl space-y-6">
        @method('PUT')
        @include('athletes._form')
    </form>
@endsection
