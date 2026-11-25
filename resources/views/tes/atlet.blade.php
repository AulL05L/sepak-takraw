@extends('layouts.app')

@section('title', 'Hasil tes '.$atlet->code.' · '.config('app.name'))

@php
    $bag = $errors->getBag('hasil_tes');
    $punyaGalat = $bag->any();
@endphp

@section('content')
    <a href="/tes/{{ $sesi->id }}" class="sp-redup">&larr; {{ $sesi->label }}</a>
    <span class="sp-kicker mt-3 block">Hasil tes fisik &middot; {{ $sesi->test_date->translatedFormat('j F Y') }}</span>
    <h1 class="sp-judul mt-1">{{ $atlet->code }}</h1>

    @if ($berat === null)
        <p class="sp-pesan sp-pesan-ingat mt-4">
            Berat badan atlet ini belum diisi pada sesi tes ini. Waktu RAST tetap bisa disimpan; nilainya dihitung otomatis begitu antropometri diisi.
        </p>
    @else
        <p class="sp-bantuan mt-3">Berat badan pada sesi ini: {{ number_format($berat, 1, ',', '.') }} kg.</p>
    @endif

    @if ($punyaGalat)
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($bag->all() as $galat)
                <p>{{ $galat }}</p>
            @endforeach
        </div>
    @endif

    @if ($bisaUbah)
        <form method="POST" action="/tes/{{ $sesi->id }}/atlet/{{ $atlet->id }}" class="mt-6 grid gap-4">
            @csrf
    @else
        <div class="mt-6 grid gap-4">
    @endif

        @foreach ($butir as $item)
            <section class="sp-kartu" aria-labelledby="hasil-butir-{{ $item->id }}">
                <h2 id="hasil-butir-{{ $item->id }}" class="sp-kepala-bagian">{{ $item->name }} <span class="sp-redup">({{ $item->unit }})</span></h2>
                @if ($item->isBilateral())
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        @foreach (['kanan' => 'Kanan', 'kiri' => 'Kiri'] as $sisi => $judul)
                            @include('tes._hasil-grup', ['item' => $item, 'sisi' => $sisi, 'judul' => $judul])
                        @endforeach
                    </div>
                @else
                    <div class="mt-3">
                        @include('tes._hasil-grup', ['item' => $item, 'sisi' => '', 'judul' => null])
                    </div>
                @endif
            </section>
        @endforeach

    @if ($bisaUbah)
            <div>
                <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan hasil tes</button>
            </div>
        </form>
    @else
        </div>
    @endif
@endsection
