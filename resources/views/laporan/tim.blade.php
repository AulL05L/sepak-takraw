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

    @php $mentah = $l['mentah']; @endphp
    <div class="sp-pr-angka sp-tim-angka">
        @if ($mentah)
        <div><span>Ikut tes</span><strong>{{ count($mentah['baris']) }}/{{ $r['aktif'] }}</strong><small>atlet</small></div>
        @if ($mentah['dibandingkan'])
            <div><span>Membaik</span><strong data-warna="hijau">▲ {{ $mentah['membaik'] }}</strong><small>hasil, 5% atau lebih</small></div>
            <div><span>Menurun</span><strong data-warna="merah">▼ {{ $mentah['menurun'] }}</strong><small>hasil, 5% atau lebih</small></div>
        @endif
        @else
        <div><span>Rata-rata tim</span><strong data-warna="{{ $warna($r['rataPersen']) }}">{{ $r['rataPersen'] === null ? '–' : $f($r['rataPersen'], 0).'%' }}</strong><small>dari target</small></div>
        <div><span>Di bawah 75%</span><strong>{{ count(array_filter($l['baris'], fn ($b) => $b['persen'] !== null && $b['persen'] < 75)) }}</strong><small>atlet perlu dikejar</small></div>
        <div><span>Komponen terendah</span><strong>{{ collect($l['rataKomponen'])->filter()->sort()->keys()->first() ?? '–' }}</strong><small>{{ ($m = collect($l['rataKomponen'])->filter()->min()) === null ? '' : $f($m, 0).'% dari target' }}</small></div>
        @endif
        @if ($adaBmi > 0)<div><span>IMT normal</span><strong>{{ $normal }}/{{ $adaBmi }}</strong><small>atlet terukur</small></div>@endif
    </div>

    {{-- Cabor tanpa target: hasil asli, tanpa persen --}}
    @if ($mentah)
        <h2 class="sp-pr-sub">Hasil tes semua atlet</h2>
        @include('partials.hasil-mentah', ['atlet' => $l['baris']])
        <p class="sp-pr-kosong sp-tim-belum">Cabor ini belum punya target, jadi belum ada persen dan radar.
            Angka tebal berlatar = terbaik di tim. ▲ membaik, ▼ menurun 5% atau lebih dari tes sebelumnya.</p>
    @endif

    {{-- Biomotor: rata-rata tim per komponen. Hanya komponen yang dites di sesi ini. --}}
    @php $komponenAda = array_values(array_filter($l['komponen'], fn ($k) => ($l['rataKomponen'][$k] ?? null) !== null)); @endphp
    @if (! $mentah && $komponenAda !== [])
        @php
            $isiKomponen = collect($l['rataKomponen'])->filter(fn ($p) => $p !== null);
            $titikRadar = $isiKomponen->map(fn ($p, $k) => ['nama' => $k, 'persen' => $p])->values()->all();
            $ubah = $l['perubahan'];
            $poin = fn (?float $n): string => $n === null ? '' : (round($n) == 0 ? 'tetap' : ($n > 0 ? '▲ ' : '▼ ').$f(abs($n), 0));
            $warnaPoin = fn (?float $n): string => $n === null || round($n) == 0 ? '' : ($n > 0 ? 'hijau' : 'merah');
            $jauh = collect($r['dikejar'])->filter(fn ($b) => $b['persen'] < Persentase::AMBANG_HIJAU);
            $gerak = collect($ubah['atlet'] ?? [])->filter(fn ($n) => round($n) != 0)->sortDesc();
            $berubah = $gerak->filter(fn ($n) => $n > 0)->take(3)->union($gerak->filter(fn ($n) => $n < 0)->take(-3));
            $namaAtlet = array_column($l['baris'], 'nama', 'id');
            $namaItem = collect($l['tes']['item'])->pluck('name', 'id');
        @endphp
        @if ($isiKomponen->isNotEmpty())
            <div class="sp-pr-dua sp-tim-visual">
                <section class="sp-pr-panel">
                    <h2 class="sp-pr-pita">Kekuatan dan kelemahan tim</h2>
                    @if (count($titikRadar) >= 3)
                        @include('laporan._radar')
                    @else
                        <p class="sp-pr-kosong">Radar muncul setelah minimal tiga komponen punya hasil dan target.</p>
                    @endif
                </section>

                <section class="sp-pr-panel">
                    <h2 class="sp-pr-pita">Berapa atlet yang tertinggal</h2>
                    <ul class="sp-tim-sebaran">
                        @foreach ($isiKomponen->sort() as $k => $p)
                            <li>
                                <span>{{ $k }}</span>
                                <strong data-warna="{{ $warna($p) }}">{{ $f($p, 0) }}%</strong>
                                <small data-warna="{{ $warnaPoin($ubah['komponen'][$k] ?? null) }}">{{ $poin($ubah['komponen'][$k] ?? null) }}</small>
                                <span class="sp-tim-tumpuk">
                                    @foreach (['merah', 'kuning', 'hijau'] as $w)
                                        @if ($l['sebaran'][$k][$w] > 0)<i data-warna="{{ $w }}" style="flex-grow: {{ $l['sebaran'][$k][$w] }}">{{ $l['sebaran'][$k][$w] }}</i>@endif
                                    @endforeach
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="sp-pr-kosong">Angka di batang = jumlah atlet: <b data-warna="merah">di bawah 75%</b>, <b data-warna="kuning">75 sampai 90%</b>, <b data-warna="hijau">90% ke atas</b> dari target.
                        @if ($ubah)▲▼ = poin naik atau turun sejak {{ $ubah['sesi']->label }}.@endif</p>
                </section>
            </div>

            <div class="sp-pr-dua sp-tim-visual">
                @if ($jauh->isNotEmpty())
                    <section class="sp-pr-panel">
                        <h2 class="sp-pr-pita">Paling jauh dari target</h2>
                        <ol class="sp-tim-daftar">
                            @foreach ($jauh as $b)
                                @php $lemah = collect($l['tes']['nilai'][$b['id']])->filter(fn ($p) => $p !== null)->sort(); @endphp
                                <li>
                                    <span><b>{{ $b['nama'] }}</b><small>{{ $lemah->count() === 1 ? 'baru 1 tes: ' : 'terlemah ' }}{{ $namaItem[$lemah->keys()->first()] }} {{ $f($lemah->first(), 0) }}%</small></span>
                                    <span class="sp-tim-jalur"><span data-warna="{{ $warna($b['persen']) }}" style="width: {{ round(min($b['persen'], 120) / 120 * 100, 1) }}%"></span><i></i></span>
                                    <strong data-warna="{{ $warna($b['persen']) }}">{{ $f($b['persen'], 0) }}%</strong>
                                </li>
                            @endforeach
                        </ol>
                        <p class="sp-pr-kosong">Garis tegak = 100% target. Atlet yang baru ikut 1 tes belum mewakili kondisi keseluruhannya.</p>
                    </section>
                @endif
                @if ($berubah->isNotEmpty())
                    @php $terbesar = $berubah->map(fn ($n) => abs($n))->max(); @endphp
                    <section class="sp-pr-panel">
                        <h2 class="sp-pr-pita">Paling berubah sejak {{ $ubah['sesi']->label }}</h2>
                        <ol class="sp-tim-daftar sp-tim-ubah">
                            @foreach ($berubah as $idAtlet => $n)
                                <li>
                                    <span><b>{{ $namaAtlet[$idAtlet] }}</b></span>
                                    <span class="sp-tim-tengah"><i data-warna="{{ $warnaPoin($n) }}" style="{{ $n > 0 ? 'left' : 'right' }}: 50%; width: {{ round(abs($n) / $terbesar * 50, 1) }}%"></i></span>
                                    <strong data-warna="{{ $warnaPoin($n) }}">{{ $poin($n) }}</strong>
                                </li>
                            @endforeach
                        </ol>
                        <p class="sp-pr-kosong">Rata-rata perubahan poin persen, hanya dari tes yang diikuti atlet di kedua sesi.</p>
                    </section>
                @endif
            </div>
        @endif

        {{-- Biomotor semua atlet: heatmap --}}
        <h2 class="sp-pr-sub">Biomotor semua atlet (% target)</h2>
        <table class="sp-tim-heat">
            <thead>
                <tr>
                    <th>Atlet</th>
                    @foreach ($komponenAda as $k)
                        <th>{{ $singkat[$k] ?? $k }}</th>
                    @endforeach
                    <th>Rata-rata</th>
                </tr>
            </thead>
            <tbody>
                @foreach (collect($l['baris'])->sortByDesc(fn ($b) => $b['persen'] ?? -1) as $b)
                    <tr>
                        <th>{{ $b['nama'] }} @if ($b['posisi'] !== '–')<small>{{ $b['posisi'] }}</small>@endif</th>
                        @foreach ($komponenAda as $k)
                            @php $p = $b['komponen'][$k]; @endphp
                            <td data-warna="{{ $warna($p) }}">{{ $p === null ? '' : $f($p, 0) }}</td>
                        @endforeach
                        <td data-warna="{{ $warna($b['persen']) }}" class="sp-tim-rata">{{ $b['persen'] === null ? '–' : $f($b['persen'], 0).'%' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif (! $mentah && $sesi)
        <p class="sp-pr-kosong sp-tim-belum">Di sesi ini belum ada hasil yang bisa dibandingkan dengan target.</p>
    @endif

    {{-- 1RM semua atlet --}}
    @php
        [$ada1rm, $belum1rm] = collect($l['baris'])->partition(fn ($b) => $b['rm'] !== []);
        [$adaImt, $belumImt] = collect($l['baris'])->partition(fn ($b) => $b['bmi'] !== null);
    @endphp
    @if ($ada1rm->isNotEmpty())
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
                @foreach ($ada1rm as $b)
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
        @if ($belum1rm->isNotEmpty())
            <p class="sp-pr-kosong sp-tim-belum">Belum tes 1RM: {{ rtrim($belum1rm->pluck('nama')->implode(', '), '.') }}.</p>
        @endif
    @endif

    {{-- IMT semua atlet --}}
    <h2 class="sp-pr-sub">IMT semua atlet</h2>
    <ul class="sp-tim-imt">
        @foreach ($adaImt as $b)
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
    @if ($adaImt->isEmpty() && $belumImt->count() > 5)
        <p class="sp-pr-kosong sp-tim-belum">Tinggi dan berat badan belum diukur untuk semua atlet.</p>
    @elseif ($belumImt->isNotEmpty())
        <p class="sp-pr-kosong sp-tim-belum">Belum diukur: {{ rtrim($belumImt->pluck('nama')->implode(', '), '.') }}.</p>
    @endif

</div>
@endsection
