@extends('layouts.app')

@section('title', 'Hari ini · '.config('app.name'))

@php
    // Pasangan warna dan teks: warna tidak pernah menjadi satu-satunya isyarat.
    $lencana = [
        'merah' => 'sp-lencana-galat',
        'kuning' => 'sp-lencana-aksen',
        'hijau' => 'sp-lencana-sukses',
        'belum_isi' => '',
        'belum_ada_baseline' => '',
    ];
@endphp

@section('content')
    <span class="sp-kicker">Dasbor Hari Ini</span>
    <h1 class="sp-judul mt-1">{{ $tanggal->translatedFormat('l, j F Y') }}</h1>
    <p class="sp-bantuan">Yang perlu perhatian ada di atas: merah, kuning, belum mengisi, belum ada baseline, lalu hijau.</p>

    @include('readiness._ambang-sementara')

    <div class="mt-6 grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="sp-kartu-angka" data-keadaan="perhatian">
            <span class="sp-nilai">{{ $total['merah'] }}</span>
            <span class="sp-label">Merah</span>
        </div>
        <div class="sp-kartu-angka" data-keadaan="pokok">
            <span class="sp-nilai">{{ $total['kuning'] }}</span>
            <span class="sp-label">Kuning</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-nilai">{{ $total['belum_isi'] }}</span>
            <span class="sp-label">Belum mengisi</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-nilai">{{ $total['belum_ada_baseline'] }}</span>
            <span class="sp-label">Belum ada baseline</span>
        </div>
        <div class="sp-kartu-angka col-span-2 md:col-span-1" data-keadaan="aman">
            <span class="sp-nilai">{{ $total['hijau'] }}</span>
            <span class="sp-label">Hijau</span>
            <span class="sp-sub">dari {{ $total['semua'] }} atlet aktif</span>
        </div>
    </div>

    @if ($baris === [])
        <p class="sp-pesan mt-6">Belum ada atlet aktif.</p>
    @else
        <ul class="sp-daftar-atlet mt-6">
            @foreach ($baris as $b)
                <li class="sp-baris-atlet" data-status="{{ $b['status'] }}">
                    <div class="sp-baris-atlet-utama">
                        <a href="/atlet/{{ $b['id'] }}" class="sp-baris-atlet-kode">{{ $b['kode'] }}</a>
                        <span class="sp-lencana {{ $lencana[$b['status']] }}">{{ $b['label'] }}</span>
                    </div>

                    <dl class="sp-baris-atlet-meta">
                        <div>
                            <dt>Skor</dt>
                            <dd>{{ $b['skor'] === null ? 'Belum ada' : number_format((float) $b['skor'], 2, ',', '.') }}</dd>
                        </div>
                        <div>
                            <dt>Beban 7 hari</dt>
                            <dd>{{ number_format($b['beban'], 0, ',', '.') }} AU</dd>
                        </div>
                    </dl>

                    @if (isset($b['keluhan']))
                        <p class="sp-baris-atlet-keluhan"><strong>Keluhan:</strong> {{ $b['keluhan'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endsection
