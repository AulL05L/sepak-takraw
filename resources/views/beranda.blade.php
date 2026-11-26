@extends('layouts.app')

@section('title', 'Beranda · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Beranda</span>
    <h1 class="sp-judul mt-1">{{ auth()->user()->role->label() }}</h1>
    <p class="sp-redup mt-1">Modul yang sudah tersedia untuk peran ini.</p>

    <div class="mt-6 grid gap-3 sm:grid-cols-2">
        <div class="sp-kartu-angka" data-keadaan="pokok">
            <span class="sp-label">Atlet terdaftar</span>
            <span class="sp-nilai">{{ \App\Models\Athlete::where('is_active', true)->count() }}</span>
            <span class="sp-sub">aktif</span>
        </div>

        <div class="sp-kartu-angka">
            <span class="sp-label">Kuesioner</span>
            <span class="sp-nilai">
                {{ \App\Models\ReadinessQuestionnaire::active()?->version ? 'v'.\App\Models\ReadinessQuestionnaire::active()->version : '—' }}
            </span>
            <span class="sp-sub">versi aktif</span>
        </div>
    </div>

    <p class="sp-pesan mt-6">
        Readiness harian, training load, tes fisik, dan dashboard menyusul di paket P2 sampai P6.
    </p>
@endsection
