@extends('layouts.app')

@section('title', 'Tambah atlet · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Master atlet</span>
    <h1 class="sp-judul mt-1">Tambah atlet</h1>

    <form method="POST" action="/atlet" class="mt-6 max-w-2xl space-y-6">
        @include('athletes._form', ['athlete' => null])
    </form>
@endsection
