@extends('layouts.app')

@section('title', 'Hasil tes '.$atlet->label.' · '.config('app.name'))

@php
    $bag = $errors->getBag('hasil_tes');
    $punyaGalat = $bag->any();

    // Item dikelompokkan per kelompok biomotor supaya tujuh belas item tidak
    // menjadi tujuh belas kartu selebar layar; tiap kelompok satu kartu berisi
    // ubin kecil yang mengalir beberapa per baris di layar lebar.
    $perKelompok = $butir->groupBy('biomotor');
    $terisi = $baris->count();
@endphp

@section('content')
    <a href="/tes/{{ $sesi->id }}#tab-hasil-tes-fisik" class="sp-redup">&larr; {{ $sesi->label }}</a>

    <div class="sp-tes-kepala mt-2">
        <div>
            <span class="sp-kicker">Hasil tes fisik{{ $sesi->tanggal_perkiraan ? '' : ' · '.$sesi->test_date->translatedFormat('j F Y') }}</span>
            <h1 class="sp-judul mt-1">{{ $atlet->label }}</h1>
        </div>
        <div class="sp-tes-chip">
            <span class="sp-lencana">{{ $terisi }} hasil tersimpan</span>
            @if ($berat === null)
                <span class="sp-lencana sp-lencana-kuning" title="Waktu RAST tetap bisa disimpan; nilainya dihitung otomatis begitu berat badan diisi.">▲ Berat badan belum diisi</span>
            @else
                <span class="sp-lencana">Berat {{ number_format($berat, 1, ',', '.') }} kg</span>
            @endif
        </div>
    </div>

    @if ($punyaGalat)
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($bag->all() as $galat)
                <p>{{ $galat }}</p>
            @endforeach
        </div>
    @endif

    @if ($dasbor !== null)
        @include('tes._dasbor-hasil')
    @else
        <form method="POST" action="/tes/{{ $sesi->id }}/atlet/{{ $atlet->id }}" class="mt-5 grid gap-4" data-catat-waktu>
            @csrf

        {{-- Satu grid untuk semua item; nama kelompok ditulis kecil di tiap ubin, jadi
             kelompok berisi satu item tidak memakan satu baris penuh. --}}
        <div class="sp-tes-grid">
            @foreach ($perKelompok as $kelompok => $isi)
                @foreach ($isi as $item)
                    <section class="sp-tes-item" @if ($item->isBilateral() || $item->calc_type === App\Enums\CalcType::Rast) data-lebar @endif
                             aria-labelledby="hasil-butir-{{ $item->id }}">
                        <span class="sp-tes-item-kelompok">{{ $kelompok }}</span>
                        <h2 id="hasil-butir-{{ $item->id }}" class="sp-tes-item-nama">
                            {{ $item->name }} <span class="sp-redup">{{ $item->unit }}</span>
                        </h2>
                        @if ($item->isBilateral())
                            <div class="sp-tes-sisi">
                                @foreach (['kanan' => 'Kanan', 'kiri' => 'Kiri'] as $sisi => $judul)
                                    @include('tes._hasil-grup', ['item' => $item, 'sisi' => $sisi, 'judul' => $judul])
                                @endforeach
                            </div>
                        @else
                            @include('tes._hasil-grup', ['item' => $item, 'sisi' => '', 'judul' => null])
                        @endif
                    </section>
                @endforeach
            @endforeach
        </div>

            {{-- Tombol simpan menempel di dasar layar: tujuh belas item bisa diisi tanpa menggulir balik. --}}
            <div class="sp-tes-simpan">
                <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan hasil tes</button>
            </div>
        </form>
    @endif
@endsection
