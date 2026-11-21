@extends('layouts.app')

@section('title', 'Ubah atlet '.$athlete->code.' · AMS Sepaktakraw')

@section('content')
    <h1 class="text-2xl font-semibold">Ubah atlet {{ $athlete->code }}</h1>

    <form method="POST" action="/atlet/{{ $athlete->id }}" class="mt-6 max-w-2xl space-y-6">
        @method('PUT')
        @include('athletes._form')
    </form>
@endsection
