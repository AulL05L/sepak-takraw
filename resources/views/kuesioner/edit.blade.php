@extends('layouts.app')

@section('title', 'Ubah kuesioner v'.$questionnaire->version.' · AMS Sepaktakraw')

@section('content')
    <h1 class="text-2xl font-semibold">Ubah draft v{{ $questionnaire->version }}</h1>

    <p class="mt-2 max-w-2xl text-sm text-slate-600">
        Menyimpan akan mengganti seluruh daftar pertanyaan draft ini. Versi yang sudah terbit tidak tersentuh.
    </p>

    <form method="POST" action="/kuesioner/{{ $questionnaire->id }}" class="mt-6 space-y-6">
        @method('PUT')
        @include('kuesioner._form')
    </form>
@endsection
