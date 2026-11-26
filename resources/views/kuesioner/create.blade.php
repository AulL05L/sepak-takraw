@extends('layouts.app')

@section('title', 'Buat kuesioner · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Readiness</span>
    <h1 class="sp-judul mt-1">Buat versi kuesioner</h1>

    <p class="sp-redup mt-1 max-w-2xl">
        Versi baru dibuat sebagai draft. Draft belum dipakai atlet sampai diterbitkan.
    </p>

    <form method="POST" action="/kuesioner" class="mt-6 space-y-6">
        @include('kuesioner._form', ['questionnaire' => null])
    </form>
@endsection
