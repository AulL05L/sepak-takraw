@extends('layouts.app')

@section('title', 'Buat kuesioner · AMS Sepaktakraw')

@section('content')
    <h1 class="text-2xl font-semibold">Buat versi kuesioner</h1>

    <p class="mt-2 max-w-2xl text-sm text-slate-600">
        Versi baru dibuat sebagai draft. Draft belum dipakai atlet sampai diterbitkan.
    </p>

    <form method="POST" action="/kuesioner" class="mt-6 space-y-6">
        @include('kuesioner._form', ['questionnaire' => null])
    </form>
@endsection
