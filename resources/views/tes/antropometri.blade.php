@extends('layouts.app')

@section('title', 'Pengukuran tubuh · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Pengukuran tubuh &middot; {{ $sesi->label }}</span>
            <h1 class="sp-judul mt-1">{{ $baris->athlete->label }}</h1>
            @unless ($sesi->tanggal_perkiraan)
                <p class="sp-redup mt-1">{{ $sesi->test_date->translatedFormat('l, j F Y') }}</p>
            @endunless
        </div>

        @can('update', $baris)
            <a href="/tes/{{ $sesi->id }}/antropometri/{{ $baris->id }}/edit" class="sp-tombol sp-tombol-kedua sp-tombol-blok ml-auto">Ubah</a>
        @endcan
    </div>

    <section class="sp-kartu mt-6">
        <dl class="grid gap-4 sm:grid-cols-4">
            <div>
                <dt class="sp-label-isian">Tinggi</dt>
                <dd class="font-bold">{{ $baris->height_cm }} cm</dd>
            </div>
            <div>
                <dt class="sp-label-isian">Berat</dt>
                <dd class="font-bold">{{ number_format((float) $baris->weight_kg, 1, ',', '.') }} kg</dd>
            </div>
            <div>
                <dt class="sp-label-isian">BMI</dt>
                <dd class="font-bold">{{ number_format((float) $baris->bmi, 2, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="sp-label-isian">Kategori</dt>
                <dd>@include('tes._kategori')</dd>
            </div>
        </dl>
    </section>

    <div class="mt-4">
        <a href="/tes/{{ $sesi->id }}" class="sp-tombol sp-tombol-kedua sp-tombol-blok">Kembali ke sesi tes</a>
    </div>
@endsection
