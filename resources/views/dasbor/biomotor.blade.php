@extends('layouts.app')

@section('title', 'Biomotor · '.config('app.name'))

@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    // Kata selalu menyertai warna dan panah: panah menunjuk arah angka, kata menyatakan baik atau buruknya.
    $lencana = ['membaik' => 'sp-lencana-sukses', 'memburuk' => 'sp-lencana-galat', 'tetap' => ''];

    $namaSisi = ['' => '', 'kanan' => 'Kanan', 'kiri' => 'Kiri'];

    $aktif = array_values(array_filter($kartu, fn ($k) => $k['aktif']));
    $lama = array_values(array_filter($kartu, fn ($k) => ! $k['aktif']));
@endphp

@section('content')
    <span class="sp-kicker">Dasbor Biomotor</span>
    <h1 class="sp-judul mt-1">Kondisi fisik tim</h1>
    <p class="sp-bantuan">
        Satu kartu per item tes. Pada setiap grafik, titik yang lebih tinggi selalu berarti lebih baik,
        termasuk untuk item yang makin kecil makin baik. Angka tiap sesi tertulis di bawah grafik.
    </p>

    @if ($sesi === [])
        <p class="sp-pesan mt-6">Belum ada hasil tes dari atlet aktif.</p>
    @else
        <p class="sp-bantuan mt-2">
            Skuad punya {{ $jumlahAtlet }} atlet aktif dan {{ count($sesi) }} sesi tes
            (terakhir {{ end($sesi)['tanggal']->translatedFormat('j F Y') }}).
            Tiap rerata hanya memakai atlet yang punya nilai pada sesi itu; jumlahnya tertulis di setiap kartu.
        </p>

        <div class="sp-grid-biomotor mt-6">
            @foreach ($aktif as $k)
                @include('dasbor._kartu-biomotor', ['k' => $k])
            @endforeach
        </div>

        @if ($lama !== [])
            <h2 class="sp-kepala-bagian mt-8">Item lama</h2>
            <p class="sp-bantuan">
                Sudah tidak dipakai. Riwayatnya tetap ditampilkan dan tidak digabung dengan item penggantinya,
                karena alat ukurnya berbeda dan angkanya tidak sebanding.
            </p>
            <div class="sp-grid-biomotor mt-4">
                @foreach ($lama as $k)
                    @include('dasbor._kartu-biomotor', ['k' => $k])
                @endforeach
            </div>
        @endif
    @endif
@endsection
