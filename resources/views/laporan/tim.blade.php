@extends('layouts.cetak')

@section('title', 'Laporan tim · '.config('app.name'))
@section('kembali', '/dasbor')
@section('judul-alat', 'Laporan tim')
@section('pindah-laporan')
    @include('laporan._pindah', ['fisik' => '/laporan', 'kesiapan' => '/laporan/kesiapan', 'aktif' => 'fisik'])
@endsection
@section('alat-tambahan')
    {{-- Penjelasan hanya di layar (tombol ⓘ); tidak ikut tercetak. --}}
    <span class="sp-cetak-info">
        <span data-info="Cara membaca">
            <strong>Biomotor:</strong> persen hasil terhadap target sesi tes terakhir. Hijau 90% ke atas, kuning 75 sampai 90%, merah di bawah 75%.
            Item yang makin kecil makin baik (sprint, T Test) dihitung target dibagi hasil.<br>
            <strong>1RM:</strong> beban maksimal (kg) dari rumus Epley; makin pekat warnanya, makin berat dibanding atlet lain di gerakan yang sama.<br>
            <strong>IMT:</strong> titik pada skala; rendah di bawah 18,7, normal 18,7 sampai di bawah 23,9, tinggi mulai 23,9.<br>
            <strong>Unduh Excel:</strong> format sama dengan workbook pelatih (BMI &amp; Biomotor, 1 RM), ditambah grafik tim dan satu lembar bergrafik per atlet. Rumusnya dihitung Excel, untuk audit.
        </span>
    </span>
    <a href="/laporan/excel" class="sp-tombol sp-tombol-garis">Unduh Excel</a>
@endsection

@php
    use App\Support\Benchmark\Persentase;

    $f = fn (?float $n, int $d = 1): string => $n === null ? '–' : number_format($n, $d, ',', '.');
    $r = $l['ringkas'];
    $warna = fn (?float $p): string => $p === null ? 'kosong' : Persentase::warna($p);
    $sesi = $l['tes']['sesi'];
    $normal = count(array_filter($l['baris'], fn ($b) => $b['kategoriBmi'] === 'NORMAL'));
    $adaBmi = count(array_filter($l['baris'], fn ($b) => $b['bmi'] !== null));
    $singkat = ['Anaerobic Endurance' => 'Anaerobic', 'Aerobic Endurance' => 'Aerobic', 'Muscle Endurance' => 'M. Endurance'];
    // Skala IMT 15-30 untuk titik.
    $posisiImt = fn (float $b): float => round(max(0, min(100, ($b - 15) / 15 * 100)), 1);
    $simbolArah = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇'];
@endphp

@section('content')
<div class="sp-pr">
    @include('laporan._pilih-sesi', ['terpilih' => $sesi])
    @include('laporan._kop', ['judul' => 'Laporan tim · tes fisik · '.App\Support\Cabor\Cabor::namaAktif(), 'tanggal' => $l['tanggal']])

    <div class="sp-pr-nama">
        <strong>PPLM DKI Jakarta</strong>
        <span>{{ $r['aktif'] }} atlet aktif{{ $sesi ? ' · '.App\Support\Tests\SesiTes::lengkap($sesi, 'j F Y') : '' }}</span>
    </div>

    @include('laporan._periodisasi', ['cabor' => App\Support\Cabor\Cabor::aktif()])

    <div class="sp-pr-angka sp-tim-angka">
        <div><span>Rata-rata tim</span><strong data-warna="{{ $warna($r['rataPersen']) }}">{{ $r['rataPersen'] === null ? '–' : $f($r['rataPersen'], 0).'%' }}</strong><small>dari target</small></div>
        <div><span>Di bawah 75%</span><strong>{{ count(array_filter($l['baris'], fn ($b) => $b['persen'] !== null && $b['persen'] < 75)) }}</strong><small>atlet perlu dikejar</small></div>
        <div><span>Komponen terendah</span><strong>{{ collect($l['rataKomponen'])->filter()->sort()->keys()->first() ?? '–' }}</strong><small>{{ ($m = collect($l['rataKomponen'])->filter()->min()) === null ? '' : $f($m, 0).'% dari target' }}</small></div>
        <div><span>IMT normal</span><strong>{{ $normal }}/{{ $adaBmi }}</strong><small>atlet terukur</small></div>
    </div>

    {{-- Biomotor: rata-rata tim per komponen --}}
    @if ($l['komponen'] !== [])
        <h2 class="sp-pr-sub">Biomotor tim per komponen</h2>
        <ul class="sp-tim-batang">
            @foreach ($l['rataKomponen'] as $k => $p)
                <li>
                    <span>{{ $k }}</span>
                    <span class="sp-tim-jalur"><span data-warna="{{ $warna($p) }}" style="width: {{ $p === null ? 0 : round(min($p, 120) / 120 * 100, 1) }}%"></span><i></i></span>
                    <strong data-warna="{{ $warna($p) }}">{{ $p === null ? '–' : $f($p, 0).'%' }}</strong>
                </li>
            @endforeach
        </ul>

        {{-- Biomotor semua atlet: heatmap --}}
        <h2 class="sp-pr-sub">Biomotor semua atlet (% target)</h2>
        <table class="sp-tim-heat">
            <thead>
                <tr>
                    <th>Atlet</th>
                    @foreach ($l['komponen'] as $k)
                        <th>{{ $singkat[$k] ?? $k }}</th>
                    @endforeach
                    <th>Rata-rata</th>
                </tr>
            </thead>
            <tbody>
                @foreach (collect($l['baris'])->sortByDesc(fn ($b) => $b['persen'] ?? -1) as $b)
                    <tr>
                        <th>{{ $b['nama'] }} <small>{{ $b['posisi'] }}</small></th>
                        @foreach ($l['komponen'] as $k)
                            @php $p = $b['komponen'][$k]; @endphp
                            <td data-warna="{{ $warna($p) }}">{{ $p === null ? '' : $f($p, 0) }}</td>
                        @endforeach
                        <td data-warna="{{ $warna($b['persen']) }}" class="sp-tim-rata">{{ $b['persen'] === null ? '–' : $f($b['persen'], 0).'%' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- 1RM semua atlet --}}
    @if ($l['gerakan'] !== [])
        <h2 class="sp-pr-sub">Kekuatan maksimal 1RM semua atlet (kg)</h2>
        <table class="sp-tim-heat sp-tim-rm">
            <thead>
                <tr>
                    <th>Atlet</th>
                    @foreach ($l['gerakan'] as $g)
                        <th>{{ $g }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($l['baris'] as $b)
                    <tr>
                        <th>{{ $b['nama'] }} <small>{{ $b['gender'] }}</small></th>
                        @foreach ($l['gerakan'] as $kunci => $g)
                            @php $v = $b['rm'][$kunci] ?? null; @endphp
                            <td style="--pekat: {{ $v === null || $l['maksRm'][$kunci] == 0 ? 0 : round($v / $l['maksRm'][$kunci], 2) }}">{{ $v === null ? '' : $f($v, 1) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- IMT semua atlet --}}
    <h2 class="sp-pr-sub">IMT semua atlet</h2>
    <ul class="sp-tim-imt">
        @foreach ($l['baris'] as $b)
            <li>
                <span><strong>{{ $b['nama'] }}</strong> <small>{{ $b['tinggi'] ? $b['tinggi'].' cm' : '' }}{{ $b['berat'] ? ' · '.$f($b['berat']).' kg' : '' }}</small></span>
                <span class="sp-tim-skala" aria-hidden="true">
                    <i class="sp-tim-zona-rendah"></i><i class="sp-tim-zona-normal"></i><i class="sp-tim-zona-tinggi"></i>
                    @if ($b['bmi'] !== null)<b style="left: {{ $posisiImt($b['bmi']) }}%"></b>@endif
                </span>
                <strong data-kategori="{{ $b['kategoriBmi'] ?? '' }}">{{ $f($b['bmi']) }}</strong>
            </li>
        @endforeach
    </ul>

</div>
@endsection
