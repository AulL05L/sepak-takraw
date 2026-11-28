@extends('layouts.app')

@section('title', 'Ringkasan · '.config('app.name'))

@php
    use App\Support\Biomotor\Sparkline;

    $f = fn (float $v): string => number_format($v, 2, ',', '.');
    $tutup = 'terlalu sedikit untuk ditampilkan';

    $rincian = $tren === null ? [] : array_map(
        fn ($h) => $h['label'].': '.($h['rerata'] === null ? $tutup : $f($h['rerata']).' ('.$h['n'].' atlet)'),
        $tren['hari'],
    );
    $ringkasanGrafik = $tren === null ? '' : 'Rerata skor readiness skuad 14 hari sampai kemarin, makin tinggi makin baik. '.implode('; ', $rincian).'.';
@endphp

@section('content')
    <span class="sp-kicker">Ringkasan</span>
    <h1 class="sp-judul mt-1">Kondisi skuad</h1>

    @include('dasbor._pindah-ringkasan')

    <p class="sp-bantuan">
        Gambaran skuad secara keseluruhan, {{ $tanggal->translatedFormat('l, j F Y') }}.
        Layar ini tidak memuat data per atlet. Setiap angka kelompok hanya tampil bila dihitung
        dari minimal {{ $ambang }} atlet; di bawah itu angkanya akan mengungkap seseorang,
        sehingga tertulis &quot;{{ $tutup }}&quot;.
    </p>

    @include('readiness._ambang-sementara')

    <h2 class="sp-label mt-6">Status hari ini</h2>
    @if ($total === null)
        <p class="sp-pesan mt-2">Skuad aktif {{ $aktif }} atlet: hitungan status {{ $tutup }} sampai minimal {{ $ambang }} atlet sudah mengisi hari ini.</p>
    @else
        <div class="mt-2 grid grid-cols-2 gap-3 md:grid-cols-5">
            <div class="sp-kartu-angka" data-keadaan="perhatian">
                <span class="sp-nilai">{{ $total['merah'] }}</span>
                <span class="sp-label">Merah</span>
            </div>
            <div class="sp-kartu-angka" data-keadaan="pokok">
                <span class="sp-nilai">{{ $total['kuning'] }}</span>
                <span class="sp-label">Kuning</span>
            </div>
            <div class="sp-kartu-angka" data-keadaan="aman">
                <span class="sp-nilai">{{ $total['hijau'] }}</span>
                <span class="sp-label">Hijau</span>
            </div>
            <div class="sp-kartu-angka">
                <span class="sp-nilai">{{ $total['belum_ada_baseline'] }}</span>
                <span class="sp-label">Belum ada baseline</span>
            </div>
            <div class="sp-kartu-angka col-span-2 md:col-span-1">
                <span class="sp-nilai">{{ $total['belum_isi'] }}</span>
                <span class="sp-label">Belum mengisi</span>
                <span class="sp-sub">dari {{ $total['semua'] }} atlet aktif</span>
            </div>
        </div>
    @endif

    {{-- Dua panel ini berdampingan di layar lebar supaya seluruh ringkasan
         terlihat tanpa menggulung; di layar sempit keduanya menumpuk. --}}
    <div class="sp-grid-panel mt-6">
    <section>
    <h2 class="sp-label">Rerata skor per posisi, hari ini</h2>
    <div class="sp-kartu mt-2">
        @if ($posisiDitahan)
            <p class="sp-pesan">
                Rerata seluruh posisi hari ini {{ $tutup }}, karena ada posisi yang kurang dari
                {{ $ambang }} atlet mengisi. Bila posisi lain tetap tampil, rerata skuad yang
                terbit besok pada tren bisa dikurangi dengan rerata yang tampil hari ini, dan
                nilai kelompok kecil itu terhitung kembali. Jumlah yang mengisi tetap ditampilkan:
                tanpa satu pun rerata, angka itu tidak mengungkap skor siapa pun.
            </p>
        @endif
        <div class="sp-kartu-biomotor-posisi">
            <ul>
                @foreach ($posisi as $p)
                    <li data-posisi="{{ $p['posisi'] }}">
                        <span>{{ $p['label'] }} &middot; {{ $p['aktif'] }} atlet aktif, {{ $p['mengisi'] }} mengisi</span>
                        <span>{{ $p['rerata'] === null ? $tutup.($posisiDitahan ? '' : ' (minimal '.$ambang.' atlet)') : $f($p['rerata']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
    </section>

    {{-- Jendela disebut eksplisit: halaman detail atlet memakai [D-13, D] dan
         layar ini [D-14, D-1]. Keduanya sengaja berbeda (di sini hari ini tidak
         ikut, karena masih diisi), tetapi pembaca yang membandingkan dua layar
         akan menghitung hari yang berbeda kalau jendelanya tidak tertulis. --}}
    <section>
    <h2 class="sp-label">Tren rerata skor, jendela [D&minus;14, D&minus;1]: 14 hari sampai kemarin</h2>
    <div class="sp-kartu mt-2">
        @if ($tren === null)
            <p class="sp-redup">{{ ucfirst($tutup) }} (minimal {{ $ambang }} atlet aktif).</p>
        @else
            <svg class="sp-grafik" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}" role="img"
                 aria-labelledby="tren-judul" focusable="false">
                <title id="tren-judul">{{ $ringkasanGrafik }}</title>
                <line class="sp-grafik-dasar" x1="0" y1="{{ Sparkline::TINGGI - 1 }}" x2="{{ Sparkline::LEBAR }}" y2="{{ Sparkline::TINGGI - 1 }}" />
                @foreach ($tren['ruas'] as $ruas)
                    <polyline class="sp-grafik-garis" points="{{ $ruas }}" />
                @endforeach
                @foreach ($tren['hari'] as $h)
                    @if ($h['y'] !== null)
                        <circle class="sp-grafik-titik" cx="{{ $h['x'] }}" cy="{{ $h['y'] }}" r="3" />
                    @endif
                @endforeach
            </svg>
            <p class="sp-bantuan">Titik lebih tinggi berarti skor lebih baik. Hari tanpa titik: {{ $tutup }}. Hari ini tidak ikut, karena masih diisi.</p>

            <details class="sp-kartu-biomotor-rinci">
                <summary>Nilai per hari</summary>
                <dl>
                    @foreach ($tren['hari'] as $h)
                        <div>
                            <dt>{{ $h['label'] }}</dt>
                            <dd>{{ $h['rerata'] === null ? $tutup : $f($h['rerata']).' ('.$h['n'].' atlet)' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        @endif
    </div>
    </section>
    </div>
@endsection
