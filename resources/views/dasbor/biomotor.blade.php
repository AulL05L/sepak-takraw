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
        Pada setiap grafik, titik yang lebih tinggi selalu berarti lebih baik, termasuk untuk item yang
        makin kecil makin baik. Garis memakai semua atlet yang hadir di tiap sesi; perubahan hanya
        memakai atlet yang ikut kedua sesi, dan jumlahnya tertulis di kartu masing-masing.
    </p>

    @if ($sesi === [])
        <p class="sp-pesan mt-6">Belum ada hasil tes dari atlet aktif.</p>
    @else
        <p class="sp-bantuan mt-2">
            Skuad punya {{ $jumlahAtlet }} atlet aktif dan {{ count($sesi) }} sesi tes
            (terakhir {{ end($sesi)['tanggal']->translatedFormat('j F Y') }}).
            Tiap rerata hanya memakai atlet yang punya nilai pada sesi itu; jumlahnya tertulis di setiap kartu.
        </p>

        {{--
            Ringkasan seluruh item lebih dulu.

            Tanpa ini layar setinggi hampir empat ribu piksel: tujuh belas kartu
            yang masing-masing setinggi enam ratus piksel, dan pertanyaan
            "kondisi fisik tim bagaimana" baru terjawab setelah menggulung empat
            layar. Tabel ini memakai angka yang sama persis dengan kartunya,
            termasuk arah perubahan yang dihitung berpasangan, jadi tidak ada
            angka baru yang diperkenalkan di sini. Kartunya tetap di bawah untuk
            item yang ingin dilihat lebih dalam.
        --}}
        <h2 class="sp-kepala-bagian sp-hanya-lebar mt-6">Seluruh item, sesi terakhir</h2>
        <table class="sp-tabel-ringkas mt-3">
            <thead>
                <tr>
                    <th scope="col">Item</th>
                    <th scope="col">Rerata</th>
                    <th scope="col">Sejak sesi sebelumnya</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($aktif as $k)
                    <tr>
                        <th scope="row">
                            <a href="#kartu-{{ $k['id'] }}">{{ $k['nama'] }}</a>
                            <span>{{ $k['satuan'] }}</span>
                        </th>
                        <td>
                            @if (! $k['ada_data'])
                                <span class="sp-redup">belum diuji</span>
                            @else
                                @foreach ($k['sisi'] as $sisi)
                                    <span>
                                        @if ($namaSisi[$sisi] !== ''){{ $namaSisi[$sisi] }} @endif
                                        {{ $k['rerata'][$sisi] === null ? '-' : $f($k['rerata'][$sisi], $k['desimal']) }}
                                    </span>
                                @endforeach
                            @endif
                        </td>
                        <td>
                            @foreach ($k['sisi'] as $sisi)
                                @php $p = $k['perubahan'][$sisi] ?? null; @endphp
                                @if ($p === null)
                                    <span class="sp-redup">baru satu sesi</span>
                                @else
                                    {{--
                                        Sengaja bukan komponen lencana dan tanpa
                                        atribut data-perubahan: lencana itu milik
                                        kartu, dan di tabel sepadat ini kata
                                        berwarna lebih mudah dipindai daripada pil.
                                        Atributnya juga dipakai test untuk
                                        menghitung berapa item yang punya
                                        perubahan, dan penanda itu tetap bermakna
                                        kalau hanya kartu yang memakainya.
                                    --}}
                                    <span class="sp-arah" data-arah="{{ $p['arah'] }}">
                                        @if ($p['arah'] === 'tetap')
                                            tetap
                                        @else
                                            {{ $p['naik'] ? '↑' : '↓' }} {{ $f(abs($p['selisih']), $k['desimal']) }} {{ $p['arah'] }}
                                        @endif
                                    </span>
                                @endif
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2 class="sp-kepala-bagian sp-hanya-lebar mt-8">Rincian tiap item</h2>
        <div class="sp-grid-biomotor mt-3">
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
