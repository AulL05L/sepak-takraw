@extends('layouts.app')

@section('title', 'Ubah kuesioner v'.$questionnaire->version.' · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Readiness</span>
    <h1 class="sp-judul mt-1">Ubah draft v{{ $questionnaire->version }}</h1>

    <p class="sp-redup mt-1 max-w-2xl">
        Menyimpan akan mengganti seluruh daftar pertanyaan draft ini. Versi yang sudah terbit tidak tersentuh.
    </p>

    <form method="POST" action="/kuesioner/{{ $questionnaire->id }}" class="mt-6 space-y-6">
        @method('PUT')
        @include('kuesioner._form')
    </form>
@endsection
