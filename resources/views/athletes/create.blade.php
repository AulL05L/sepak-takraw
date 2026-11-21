@extends('layouts.app')

@section('title', 'Tambah atlet · AMS Sepaktakraw')

@section('content')
    <h1 class="text-2xl font-semibold">Tambah atlet</h1>

    <form method="POST" action="/atlet" class="mt-6 max-w-2xl space-y-6">
        @include('athletes._form', ['athlete' => null])
    </form>
@endsection
