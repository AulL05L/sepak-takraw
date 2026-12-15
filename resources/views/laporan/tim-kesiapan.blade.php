@extends('layouts.cetak')

@section('title', 'Laporan kesiapan tim · '.config('app.name'))
@section('kembali', '/dasbor')
@section('judul-alat', 'Laporan tim')
@section('pindah-laporan')
    @include('laporan._pindah', ['fisik' => '/laporan', 'kesiapan' => '/laporan/kesiapan', 'aktif' => 'kesiapan'])
@endsection
@section('alat-tambahan')
    <span class="sp-cetak-info">
        <span data-info="Cara membaca">
            <strong>Peta kesiapan:</strong> warna status tiap hari 14 hari terakhir; kotak kosong berarti atlet belum mengisi.<br>
            <strong>Beban dan RPE:</strong> beban 7 hari (lama latihan × RPE) dan RPE rata-rata sesi yang dihadiri.<br>
            <strong>Arah pemulihan:</strong> dari isian kesiapan hari ini. Ambang masih sementara (uji coba).
        </span>
    </span>
@endsection

{{-- Laporan kesiapan harian seluruh skuad, terpisah dari laporan tes fisik. --}}
@php
    $f = fn (?float $n, int $d = 1): string => $n === null ? '–' : number_format($n, $d, ',', '.');
    $r = $l['ringkas'];
    $simbolArah = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇'];
@endphp

@section('content')
<div class="sp-pr">
    @include('laporan._kop', ['judul' => 'Laporan tim · kesiapan harian · '.App\Support\Cabor\Cabor::namaAktif(), 'tanggal' => $l['tanggal']])

    <div class="sp-pr-nama">
        <strong>PPLM DKI Jakarta</strong>
        <span>{{ $r['aktif'] }} atlet aktif · {{ $l['tanggal14'][0]->translatedFormat('j M') }} – {{ $l['tanggal']->translatedFormat('j M Y') }}</span>
    </div>

    @include('laporan._periodisasi', ['cabor' => App\Support\Cabor\Cabor::aktif()])

    <div class="sp-pr-angka sp-tim-angka">
        <div><span>Mengisi hari ini</span><strong>{{ $r['mengisi'] }}/{{ $r['aktif'] }}</strong><small>merah {{ $r['merah'] }} · kuning {{ $r['kuning'] }}</small></div>
        <div><span>Perlu pemulihan</span><strong>{{ $r['pulihkan'] + $r['kurangi'] }}</strong><small>{{ $r['pulihkan'] }} pulihkan · {{ $r['kurangi'] }} kurangi</small></div>
        <div><span>Kepatuhan 14 hari</span><strong>{{ $r['aktif'] ? $f(array_sum(array_column($l['baris'], 'terisi14')) / ($r['aktif'] * 14) * 100, 0).'%' : '–' }}</strong><small>hari terisi</small></div>
        <div><span>Beban 7 hari rata-rata</span><strong>{{ number_format($r['rataBeban'], 0, ',', '.') }}</strong><small>AU per atlet</small></div>
    </div>

    {{-- Monitoring harian 14 hari semua atlet --}}
    @php $adaKeluhan = collect($l['baris'])->contains(fn ($b) => $b['keluhan14'] !== null); @endphp
    <h2 class="sp-pr-sub">Kesiapan harian 14 hari semua atlet</h2>
    <table class="sp-tim-heat sp-tim-hari">
        <thead>
            <tr>
                <th>Atlet</th>
                @foreach ($l['tanggal14'] as $t)
                    <th>{{ $t->format('j') }}<br><small>{{ $t->translatedFormat('D') }}</small></th>
                @endforeach
                <th>Terisi</th>
                <th>Beban 7 hr</th>
                <th>RPE 7 hr</th>
                @if ($adaKeluhan)<th>Keluhan</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($l['baris'] as $b)
                <tr>
                    <th>{{ $b['nama'] }}</th>
                    @foreach ($b['hari14'] as $st)
                        <td data-status="{{ $st ?? 'kosong' }}"></td>
                    @endforeach
                    <td>{{ $b['terisi14'] }}/14</td>
                    <td>{{ number_format($b['beban'], 0, ',', '.') }}</td>
                    <td>{{ $f($b['rpe7'], 1) }}</td>
                    @if ($adaKeluhan)<td>{{ $b['keluhan14'] === null ? '–' : ($b['keluhan14'] ?: '') }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="sp-pr-legenda">
        <span data-status="hijau">Hijau</span><span data-status="kuning">Kuning</span><span data-status="merah">Merah</span>
        <span data-status="belum_ada_baseline">Belum ada data awal</span><span>Kosong = belum mengisi</span>
    </div>

    {{-- Kesiapan dan arah pemulihan hari ini --}}
    <h2 class="sp-pr-sub">Kesiapan dan arah pemulihan hari ini</h2>
    <ul class="sp-tim-arah">
        @foreach ($l['baris'] as $b)
            <li data-status="{{ $b['status']?->value ?? 'kosong' }}" data-arah="{{ $b['arah']['arah'] ?? 'kosong' }}">
                <strong>{{ $b['nama'] }}</strong>
                <span>{{ $b['arah'] ? $simbolArah[$b['arah']['arah']].' '.$b['arah']['label'] : 'Belum mengisi' }}</span>
            </li>
        @endforeach
    </ul>
</div>
@endsection
