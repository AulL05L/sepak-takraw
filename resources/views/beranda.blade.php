@extends('layouts.app')

@section('title', 'Beranda · AMS Sepaktakraw')

@section('content')
    <h1 class="text-2xl font-semibold">Beranda</h1>

    <p class="mt-2 text-sm text-slate-600">
        Masuk sebagai {{ auth()->user()->role->label() }}.
    </p>

    <div class="mt-6 space-y-2 text-sm">
        @can('viewAny', App\Models\Athlete::class)
            <a href="/atlet" class="block text-slate-900 underline">Master atlet</a>
        @endcan

        @if (auth()->user()->role->isAtlet() && auth()->user()->athlete_id)
            <a href="/atlet/{{ auth()->user()->athlete_id }}" class="block text-slate-900 underline">Data saya</a>
        @endif
    </div>

    <p class="mt-8 rounded border border-slate-200 bg-white px-4 py-3 text-sm text-slate-500">
        Readiness harian, training load, tes fisik, dan dashboard menyusul di paket P2 sampai P6.
    </p>
@endsection
