@extends('layouts.app')

@section('title', 'Ubah pengukuran tubuh · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Pengukuran tubuh &middot; {{ $sesi->label }}</span>
    <h1 class="sp-judul mt-1">Ubah {{ $baris->athlete->label }}</h1>

    @if ($errors->antropometri->any())
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($errors->antropometri->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="/tes/{{ $sesi->id }}/antropometri/{{ $baris->id }}" class="mt-6 grid gap-4">
        @csrf
        @method('PUT')

        <section class="sp-kartu">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="height_cm" class="sp-label-isian">Tinggi (cm)</label>
                    <input type="number" id="height_cm" name="height_cm" required inputmode="numeric"
                           min="120" max="230" step="1" value="{{ old('height_cm', $baris->height_cm) }}">
                </div>
                <div>
                    <label for="weight_kg" class="sp-label-isian">Berat (kg)</label>
                    <input type="number" id="weight_kg" name="weight_kg" required inputmode="decimal"
                           min="30" max="200" step="0.1" value="{{ old('weight_kg', $baris->weight_kg) }}">
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan</button>
            <a href="/tes/{{ $sesi->id }}" class="sp-tombol sp-tombol-kedua sp-tombol-blok">Batal</a>
        </div>
    </form>
@endsection
