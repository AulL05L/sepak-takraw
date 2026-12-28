@extends('layouts.cetak')

@section('title', 'Profil kondisi fisik '.$l['identitas']['nama'].' · '.config('app.name'))
@section('kembali', '/atlet/'.$l['atlet']->id.'/detail')
@section('judul-alat', 'Laporan atlet '.$l['identitas']['nama'])
@section('pindah-laporan')
    @include('laporan._pindah', ['fisik' => '/atlet/'.$l['atlet']->id.'/laporan', 'kesiapan' => '/atlet/'.$l['atlet']->id.'/laporan/kesiapan', 'aktif' => 'fisik'])
@endsection

{{--
    Profil kondisi fisik atlet: satu lembar padat, grafik lebih dulu daripada
    kalimat. Mengikuti contoh format laporan yang diminta klien: data fisik,
    tabel item tes per komponen dengan batang capaian, radar performa, 1RM,
    tes turunan (RAST dan bleep), ringkasan singkat, dan kolom tanda tangan.
--}}
@php
    use App\Support\Tests\PresisiNilai;

    $f = fn (?float $n, int $d = 1): string => $n === null ? '–' : number_format($n, $d, ',', '.');
    $id = $l['identitas'];
    $tes = $l['tes'];
    $d = $tes['dasbor'] ?? null;
    $ant = $l['antropometri'];

    // Radar: persen 0-120 ke titik pada lingkaran berjari-jari $r.
    $radar = function (array $persen, float $r, float $cx, float $cy): array {
        $n = count($persen);
        $titik = [];
        foreach (array_values($persen) as $i => $p) {
            $sudut = 2 * M_PI * $i / max($n, 1);
            $j = max(0, min((float) $p, 120)) / 120 * $r;
            $titik[] = round($cx + $j * sin($sudut), 1).','.round($cy - $j * cos($sudut), 1);
        }

        return $titik;
    };
    $cincin = function (int $n, float $r, float $cx, float $cy, float $skala): string {
        $t = [];
        for ($i = 0; $i < $n; $i++) {
            $s = 2 * M_PI * $i / $n;
            $t[] = round($cx + $r * $skala * sin($s), 1).','.round($cy - $r * $skala * cos($s), 1);
        }

        return implode(' ', $t);
    };
    // Garis sederhana: nilai ke titik pada kotak lebar x tinggi.
    $garis = function (array $nilai, float $w, float $h, float $pad = 10): array {
        $nilai = array_values($nilai);
        $min = min($nilai);
        $maks = max($nilai);
        $rentang = $maks - $min ?: 1;
        $n = count($nilai);
        $t = [];
        foreach ($nilai as $i => $v) {
            $x = $n === 1 ? $w / 2 : $pad + $i * ($w - 2 * $pad) / ($n - 1);
            $y = $pad + (1 - ($v - $min) / $rentang) * ($h - 2 * $pad);
            $t[] = ['x' => round($x, 1), 'y' => round($y, 1)];
        }

        return $t;
    };

    $item = collect($d['item'] ?? []);
    $tesBiasa = $item->reject(fn ($i) => $i['kelompok'] === 'Strength')->groupBy('kelompok');
    $kekuatan = $item->where('kelompok', 'Strength')->values();
    $komponen = collect($d['komponen'] ?? [])->reject(fn ($k) => $k['nama'] === 'Strength')->values();

    // Baris 1RM: kanan dan kiri jadi baris tersendiri.
    $baris1rm = [];
    foreach ($kekuatan as $i) {
        foreach ($i['sisi'] as $s) {
            if ($s['nilai'] !== null) {
                $baris1rm[] = ['nama' => trim(str_replace('1RM', '', $i['nama'])).($s['label'] ? ' '.mb_strtolower($s['label']) : ''),
                    'nilai' => $s['nilai'], 'target' => $i['target'], 'persen' => $s['persen'], 'warna' => $s['warna']];
            }
        }
    }
    $persen1rm = array_filter(array_column($baris1rm, 'persen'), fn ($p) => $p !== null);

    // Ringkasan: poin singkat dengan angka.
    $ringkas = [];
    if ($d && $d['ringkas']['rata'] !== null) {
        $ringkas[] = 'Skor total '.$f($d['ringkas']['rata'], 1).'% dari target'
            .($tes['peringkat'] ? ' · peringkat '.$tes['peringkat'].' dari '.$tes['jumlahPeringkat'].' atlet' : '').'.';
    }
    if ($komponen->count() >= 2) {
        $tinggi = $komponen->sortByDesc('persen')->first();
        $rendah = $komponen->sortBy('persen')->first();
        $ringkas[] = 'Biomotor tertinggi: '.$tinggi['nama'].' '.$f($tinggi['persen'], 0).'% · terendah: '.$rendah['nama'].' '.$f($rendah['persen'], 0).'%.';
    }
    if ($persen1rm !== []) {
        $lemah = collect($baris1rm)->filter(fn ($b) => $b['persen'] !== null)->sortBy('persen')->first();
        $ringkas[] = '1RM terlemah: '.$lemah['nama'].' '.$f($lemah['persen'], 0).'% terhadap target.';
    } elseif ($baris1rm !== []) {
        $berat = collect($baris1rm)->sortByDesc('nilai')->first();
        $ringkas[] = '1RM terberat: '.$berat['nama'].' '.PresisiNilai::teks($berat['nilai'], 'kg').' kg.';
    }
    if (count($ant['baris']) >= 2) {
        $selisih = $ant['baris'][count($ant['baris']) - 1]['berat'] - $ant['baris'][0]['berat'];
        $ringkas[] = 'Berat badan '.($selisih < 0 ? 'turun ' : ($selisih > 0 ? 'naik ' : 'tetap ')).($selisih == 0 ? '' : $f(abs($selisih)).' kg ')
            .'sejak '.$ant['baris'][0]['label'].'.';
    }
@endphp

@section('content')
<div class="sp-pr">
    @include('laporan._pilih-sesi', ['terpilih' => $tes['sesi'] ?? null])
    @include('laporan._kop', ['judul' => 'Profil kondisi fisik atlet', 'tanggal' => $l['tanggal']])

    <div class="sp-pr-nama">
        <strong>{{ $id['nama'] }}</strong>
        @if ($d && $d['ringkas']['rata'] !== null)
            <span>Skor total {{ $f($d['ringkas']['rata'], 1) }}%{{ $tes['peringkat'] ? ' · peringkat '.$tes['peringkat'].' dari '.$tes['jumlahPeringkat'].' atlet' : '' }}</span>
        @endif
    </div>

    <dl class="sp-pr-id">
        <div><dt>Atlet</dt><dd>{{ $id['kode'] }}</dd></div>
        <div><dt>Putra/putri</dt><dd>{{ $id['gender'] }}</dd></div>
        <div><dt>Posisi</dt><dd>{{ $id['posisi'] }}</dd></div>
        <div><dt>Umur</dt><dd>{{ $id['usia'] === null ? '–' : $id['usia'].' tahun' }}</dd></div>
        <div><dt>Sesi</dt><dd>{{ $tes ? $tes['sesi']->label : '–' }}</dd></div>
    </dl>

    @include('laporan._periodisasi', ['cabor' => $l['atlet']->sport])

    {{-- Data fisik --}}
    <h2 class="sp-pr-sub">Data fisik</h2>
    <div class="sp-pr-dua">
        <table class="sp-pr-fisik">
            <tr><td>Tinggi badan</td><td>{{ $ant['terakhir'] ? $ant['terakhir']['tinggi'].' cm' : ($id['tinggi'] ? $id['tinggi'].' cm' : '–') }}</td></tr>
            <tr><td>Berat badan</td><td>{{ $ant['terakhir'] ? $f($ant['terakhir']['berat']).' kg' : '–' }}</td></tr>
            <tr><td>IMT</td><td>{{ $ant['terakhir'] ? $f($ant['terakhir']['bmi']) : '–' }}
                @if ($ant['terakhir'])<span class="sp-pr-chip" data-kategori="{{ $ant['terakhir']['kategori'] }}">{{ $ant['terakhir']['kategori'] }}</span>@endif</td></tr>
        </table>
        <div class="sp-pr-kotak">
            <span class="sp-pr-kotak-judul">Berat per sesi tes (kg)</span>
            @if (count($ant['baris']) >= 2)
                @php $tb = $garis(array_column($ant['baris'], 'berat'), 300, 90); @endphp
                <svg viewBox="0 0 300 112" class="sp-pr-garis">
                    <polyline points="{{ implode(' ', array_map(fn ($t) => $t['x'].','.$t['y'], $tb)) }}" />
                    @foreach ($tb as $n => $t)
                        <circle cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                        <text x="{{ $t['x'] }}" y="{{ $t['y'] - 6 }}" class="sp-pr-svg-nilai">{{ $f($ant['baris'][$n]['berat']) }}</text>
                        <text x="{{ $t['x'] }}" y="108" class="sp-pr-svg-label">{{ App\Support\Tests\SesiTes::sebut($ant['baris'][$n], 'M') }}</text>
                    @endforeach
                </svg>
            @else
                <p class="sp-pr-kosong">Butuh minimal dua pengukuran.</p>
            @endif
        </div>
    </div>

    @if ($d)
        <div class="sp-pr-dua sp-pr-utama">
            {{-- Item test fisik --}}
            <section class="sp-pr-panel">
                <h2 class="sp-pr-pita">Item test fisik</h2>
                <table class="sp-pr-tes">
                    <thead><tr><th>Item tes</th><th>Satuan</th><th>Hasil</th><th>Target</th><th>Perf %</th></tr></thead>
                    @foreach ($tesBiasa as $kelompok => $isi)
                        <tbody>
                            <tr class="sp-pr-kelompok"><th colspan="5">{{ $kelompok }}</th></tr>
                            @foreach ($isi as $i)
                                @foreach ($i['sisi'] as $s)
                                    <tr>
                                        <td>{{ $i['nama'] }}{{ $s['label'] ? ' ('.mb_strtolower(mb_substr($s['label'], 0, 2)).')' : '' }}</td>
                                        <td class="sp-pr-redup">{{ $i['satuan'] }}</td>
                                        <td>{{ $s['nilai'] === null ? '–' : PresisiNilai::teks($s['nilai'], $i['satuan']) }}</td>
                                        <td class="sp-pr-redup">{{ $i['target'] === null ? '–' : PresisiNilai::teks($i['target'], $i['satuan']) }}</td>
                                        <td><strong data-warna="{{ $s['warna'] ?? '' }}">{{ $s['persen'] === null ? '–' : $f($s['persen'], 0).'%' }}</strong></td>
                                    </tr>
                                    <tr class="sp-pr-batang-baris"><td colspan="5"><span data-warna="{{ $s['warna'] ?? 'kosong' }}" style="width: {{ round(min($s['persen'] ?? 0, 100), 1) }}%"></span></td></tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </section>

            <div class="sp-pr-kanan">
                {{-- Radar komponen --}}
                <section class="sp-pr-panel">
                    <h2 class="sp-pr-pita">Grafik performance parameter</h2>
                    @if ($komponen->count() >= 3)
                        @php $n = $komponen->count(); $pt = $radar($komponen->pluck('persen')->all(), 95, 160, 128); @endphp
                        <svg viewBox="0 0 320 256" class="sp-pr-radar">
                            @foreach ([0.25, 0.5, 0.75, 1] as $sk)
                                <polygon class="sp-pr-radar-grid" points="{{ $cincin($n, 95 * 100 / 120, 160, 128, $sk) }}" />
                            @endforeach
                            <polygon class="sp-pr-radar-isi" points="{{ implode(' ', $pt) }}" />
                            @foreach ($komponen as $k => $kom)
                                @php
                                    $s = 2 * M_PI * $k / $n;
                                    $lx = 160 + 116 * sin($s);
                                    $ly = 128 - 112 * cos($s);
                                @endphp
                                <text x="{{ round($lx, 1) }}" y="{{ round($ly + 3, 1) }}" class="sp-pr-svg-label" text-anchor="{{ abs(sin($s)) < 0.2 ? 'middle' : (sin($s) > 0 ? 'start' : 'end') }}">{{ $kom['nama'] }} {{ $f($kom['persen'], 0) }}%</text>
                            @endforeach
                        </svg>
                        <p class="sp-pr-kosong">Cincin terluar = 100% target.</p>
                    @else
                        <p class="sp-pr-kosong">Butuh minimal tiga komponen dengan target.</p>
                    @endif
                </section>

                {{-- 1RM --}}
                <section class="sp-pr-panel">
                    <h2 class="sp-pr-pita">Kekuatan maksimal (1RM)</h2>
                    @if ($baris1rm === [])
                        <p class="sp-pr-kosong">Belum ada hasil 1RM.</p>
                    @else
                        <div class="sp-pr-1rm">
                            @if (count($persen1rm) >= 3)
                                @php $pr = array_map(fn ($b) => $b['persen'] ?? 0, $baris1rm); $n1 = count($pr); @endphp
                                <svg viewBox="0 0 140 140" class="sp-pr-radar">
                                    <polygon class="sp-pr-radar-grid" points="{{ $cincin($n1, 55 * 100 / 120, 70, 70, 1) }}" />
                                    <polygon class="sp-pr-radar-isi" points="{{ implode(' ', $radar($pr, 55, 70, 70)) }}" />
                                </svg>
                            @endif
                            <table class="sp-pr-tes">
                                <thead><tr><th>Gerakan</th><th>Max (kg)</th><th>Target</th><th>Capaian</th></tr></thead>
                                <tbody>
                                    @foreach ($baris1rm as $b)
                                        <tr>
                                            <td>{{ $b['nama'] }}</td>
                                            <td><strong>{{ PresisiNilai::teks($b['nilai'], 'kg') }}</strong></td>
                                            <td class="sp-pr-redup">{{ $b['target'] === null ? '–' : PresisiNilai::teks($b['target'], 'kg') }}</td>
                                            <td><strong data-warna="{{ $b['warna'] ?? '' }}">{{ $b['persen'] === null ? '–' : $f($b['persen'], 0).'%' }}</strong></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($persen1rm === [])
                            <p class="sp-pr-kosong">Target 1RM belum diatur di layar Kekuatan.</p>
                        @endif
                    @endif
                </section>
            </div>
        </div>

        {{-- Tes turunan --}}
        @if ($tes['turunan'] !== [])
            <h2 class="sp-pr-sub">Tes turunan: power anaerobik dan VO2max</h2>
            <div class="sp-pr-dua">
                @isset($tes['turunan']['rast'])
                    @php $r = $tes['turunan']['rast']; $x = $r['extra']; @endphp
                    <section class="sp-pr-kotak">
                        <span class="sp-pr-kotak-judul">RAST · power anaerobik</span>
                        <div class="sp-pr-angka">
                            <div><span>Rata-rata</span><strong>{{ $f($r['rata'], 0) }} W</strong></div>
                            <div><span>Maksimum</span><strong>{{ $f($x['max'] ?? null, 0) }} W</strong></div>
                            <div><span>Minimum</span><strong>{{ $f($x['min'] ?? null, 0) }} W</strong></div>
                            <div><span>Fatigue index</span><strong>{{ $f($x['fatigue_index'] ?? null, 1) }}</strong><small>W/detik</small></div>
                        </div>
                        @if (! empty($x['powers']) && count($x['powers']) >= 2)
                            @php $tp = $garis($x['powers'], 300, 80); @endphp
                            <svg viewBox="0 0 300 96" class="sp-pr-garis">
                                <polyline points="{{ implode(' ', array_map(fn ($t) => $t['x'].','.$t['y'], $tp)) }}" />
                                @foreach ($tp as $n => $t)
                                    <circle cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                                    <text x="{{ $t['x'] }}" y="93" class="sp-pr-svg-label">Sprint {{ $n + 1 }}</text>
                                @endforeach
                            </svg>
                        @endif
                    </section>
                @endisset
                @isset($tes['turunan']['bleep'])
                    @php $b = $tes['turunan']['bleep']; @endphp
                    <section class="sp-pr-kotak">
                        <span class="sp-pr-kotak-judul">Bleep test · VO2max</span>
                        <div class="sp-pr-angka sp-pr-angka-dua">
                            <div><span>Level · balikan</span><strong>{{ $b['level'] ?? '–' }} · {{ $b['balikan'] ?? '–' }}</strong></div>
                            <div><span>VO2max</span><strong>{{ $f($b['vo2'], 1) }}</strong><small>ml/kg/menit</small></div>
                        </div>
                    </section>
                @endisset
            </div>
        @endif
    @else
        <p class="sp-pr-kosong">Belum ada hasil tes fisik.</p>
    @endif

    {{-- Ringkasan --}}
    <h2 class="sp-pr-sub">Ringkasan</h2>
    <ul class="sp-pr-ringkas">
        @forelse ($ringkas as $r)
            <li>{{ $r }}</li>
        @empty
            <li>Belum ada data yang cukup untuk diringkas.</li>
        @endforelse
    </ul>
</div>
@endsection
