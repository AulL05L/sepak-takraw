@extends('layouts.cetak')

@section('title', 'Profil kondisi fisik '.$l['identitas']['nama'].' · '.config('app.name'))
@section('kembali', '/atlet/'.$l['atlet']->id.'/detail')
@section('judul-alat', 'Laporan atlet '.$l['identitas']['nama'])
@section('pindah-laporan')
    @include('laporan._pindah', ['fisik' => '/atlet/'.$l['atlet']->id.'/laporan', 'kesiapan' => '/atlet/'.$l['atlet']->id.'/laporan/kesiapan', 'aktif' => 'fisik'])
@endsection

{{--
    Profil kondisi fisik atlet: satu lembar padat, grafik lebih dulu daripada
    kalimat. Urutannya: ringkasan (kartu), data fisik, hasil beberapa tes
    berdampingan per komponen, radar dan kartu komponen, 1RM, lalu tes turunan
    (RAST dan bleep). Item yang belum pernah dites disebut sekali di bawah tabel.
--}}
@php
    use App\Support\Tests\PresisiNilai;

    $f = fn (?float $n, int $d = 1): string => $n === null ? '–' : number_format($n, $d, ',', '.');
    $id = $l['identitas'];
    $tes = $l['tes'];
    $d = $tes['dasbor'] ?? null;
    $ant = $l['antropometri'];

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
    $riwayat = $tes['riwayat'] ?? ['sesi' => [], 'nilai' => [], 'rast' => [], 'bleep' => []];
    $kunciSisi = fn (array $i, array $s): string => $i['id'].'|'.mb_strtolower((string) $s['label']);
    [$pernah, $belum] = $item->reject(fn ($i) => $i['kelompok'] === 'Strength')
        ->partition(fn ($i) => collect($i['sisi'])->contains(fn ($s) => isset($riwayat['nilai'][$kunciSisi($i, $s)])));
    $tesBiasa = $pernah->groupBy('kelompok');
    $kekuatan = $item->where('kelompok', 'Strength')->values();
    $komponen = collect($d['komponen'] ?? [])->reject(fn ($k) => $k['nama'] === 'Strength')->values();
    $persenKomponen = $komponen->keyBy('nama');
    $berpersen = $item->filter(fn ($i) => $i['persen'] !== null);
    $terkuat = $berpersen->sortByDesc('persen')->first();
    $terlemah = $berpersen->count() >= 2 ? $berpersen->sortBy('persen')->first() : null;
    $sesiAkhir = $tes['sesi']->id ?? null;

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
    if ($d && array_sum($d['ringkas']['arah']) > 0) {
        $arah = $d['ringkas']['arah'];
        $ringkas[] = 'Dibanding tes sebelumnya: '.$arah['membaik'].' hasil membaik, '.$arah['tetap'].' tetap, '.$arah['memburuk'].' menurun.';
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
        <span>{{ App\Support\Cabor\Cabor::nama($l['atlet']->sport) }}{{ $tes ? ' · '.$tes['sesi']->label : '' }}</span>
    </div>

    <dl class="sp-pr-id">
        <div><dt>Atlet</dt><dd>{{ $id['kode'] }}</dd></div>
        <div><dt>Putra/putri</dt><dd>{{ $id['gender'] }}</dd></div>
        @if (App\Support\Cabor\Cabor::posisi($l['atlet']->sport) !== [])<div><dt>Posisi</dt><dd>{{ $id['posisi'] }}</dd></div>@endif
        <div><dt>Umur</dt><dd>{{ $id['usia'] === null ? '–' : $id['usia'].' tahun' }}</dd></div>
        <div><dt>Sesi</dt><dd>{{ $tes ? $tes['sesi']->label : '–' }}</dd></div>
    </dl>

    @if ($d && $d['ringkas']['rata'] !== null)
        <div class="sp-pr-sorot">
            <div data-warna="{{ $d['ringkas']['warnaRata'] }}">
                <span>Rata-rata capaian</span>
                <strong>{{ $f($d['ringkas']['rata'], 1) }}%</strong>
                <small>dari target{{ $tes['peringkat'] ? ' · peringkat '.$tes['peringkat'].' dari '.$tes['jumlahPeringkat'].' atlet' : '' }}</small>
                <i><b style="width: {{ round(min($d['ringkas']['rata'], 100), 1) }}%"></b></i>
            </div>
            <div data-warna="{{ $terkuat['warna'] }}">
                <span>Paling dekat target</span>
                <strong>{{ $terkuat['nama'] }}</strong>
                <small>{{ $f($terkuat['persen'], 0) }}% dari target</small>
                <i><b style="width: {{ round(min($terkuat['persen'], 100), 1) }}%"></b></i>
            </div>
            @if ($terlemah)
                <div data-warna="{{ $terlemah['warna'] }}">
                    <span>Paling perlu dikejar</span>
                    <strong>{{ $terlemah['nama'] }}</strong>
                    <small>{{ $f($terlemah['persen'], 0) }}% dari target</small>
                    <i><b style="width: {{ round(min($terlemah['persen'], 100), 1) }}%"></b></i>
                </div>
            @endif
        </div>
    @endif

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
                @php $tb = $garis(array_column($ant['baris'], 'berat'), 300, 64, 18); @endphp
                <svg viewBox="0 0 300 80" class="sp-pr-garis">
                    <polyline points="{{ implode(' ', array_map(fn ($t) => $t['x'].','.$t['y'], $tb)) }}" />
                    @foreach ($tb as $n => $t)
                        <circle cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                        <text x="{{ $t['x'] }}" y="{{ $t['y'] - 6 }}" class="sp-pr-svg-nilai">{{ $f($ant['baris'][$n]['berat']) }}</text>
                        <text x="{{ $t['x'] }}" y="76" class="sp-pr-svg-label">{{ App\Support\Tests\SesiTes::sebut($ant['baris'][$n], 'M') }}</text>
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
                <table class="sp-pr-tes sp-pr-riwayat">
                    <thead><tr>
                        <th>Item tes</th><th>Target</th>
                        @foreach ($riwayat['sesi'] as $s)
                            <th @class(['sp-pr-kini' => $s['id'] === $sesiAkhir])>{{ $s['nama'] }}</th>
                        @endforeach
                    </tr></thead>
                    @foreach ($tesBiasa as $kelompok => $isi)
                        <tbody>
                            <tr class="sp-pr-kelompok"><th colspan="{{ count($riwayat['sesi']) + 2 }}">{{ $kelompok }}
                                @isset($persenKomponen[$kelompok])<span>{{ $f($persenKomponen[$kelompok]['persen'], 0) }}%</span>@endisset</th></tr>
                            @foreach ($isi as $i)
                                @foreach ($i['sisi'] as $s)
                                    <tr>
                                        <td>{{ $i['nama'] }}{{ $s['label'] ? ' ('.mb_strtolower($s['label']).')' : '' }}<small>{{ $i['satuan'] }}</small></td>
                                        <td class="sp-pr-redup">{{ $i['target'] === null ? '–' : PresisiNilai::teks($i['target'], $i['satuan']) }}</td>
                                        @foreach ($riwayat['sesi'] as $ses)
                                            @php $h = $riwayat['nilai'][$kunciSisi($i, $s)][$ses['id']] ?? null; $kini = $ses['id'] === $sesiAkhir; @endphp
                                            <td @class(['sp-pr-kini' => $kini])>
                                                @if ($h)
                                                    {{ PresisiNilai::teks($h['nilai'], $i['satuan']) }}
                                                    @if ($h['persen'] !== null || $kini)
                                                        <strong data-warna="{{ $h['warna'] ?? '' }}">{{ $h['persen'] === null ? '' : $f($h['persen'], 0).'%' }}@if ($kini && in_array($s['arah'], ['membaik', 'memburuk'], true))<span data-warna="{{ $s['arah'] === 'membaik' ? 'hijau' : 'merah' }}" aria-label="{{ $s['arah'] === 'membaik' ? 'membaik' : 'menurun' }}">{{ $s['arah'] === 'membaik' ? ' ▲' : ' ▼' }}</span>@endif</strong>
                                                    @endif
                                                @else
                                                    <span class="sp-pr-redup">–</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
                <p class="sp-pr-kosong">Persen = capaian dari target: <b data-warna="hijau">90% ke atas</b>, <b data-warna="kuning">75 sampai 90%</b>, <b data-warna="merah">di bawah 75%</b>.
                    ▲ membaik, ▼ menurun dari tes sebelumnya.
                    @if ($belum->isNotEmpty())<br>Belum dites: {{ $belum->pluck('nama')->implode(', ') }}. @endif</p>
            </section>

            <div class="sp-pr-kanan">
                {{-- Radar komponen --}}
                <section class="sp-pr-panel">
                    <h2 class="sp-pr-pita">Grafik performance parameter</h2>
                    @if ($komponen->count() >= 3)
                        @include('laporan._radar', ['titikRadar' => $komponen->map(fn ($k) => ['nama' => $k['nama'], 'persen' => $k['persen']])->all()])
                    @else
                        <p class="sp-pr-kosong">Butuh minimal tiga komponen dengan target.</p>
                    @endif
                    @if ($komponen->isNotEmpty())
                        <div class="sp-pr-sorot sp-pr-komponen">
                            @foreach ($komponen as $kom)
                                <div data-warna="{{ $kom['warna'] }}">
                                    <span>{{ $kom['nama'] }}</span>
                                    <strong>{{ $f($kom['persen'], 0) }}%</strong>
                                    <i><b style="width: {{ round(min($kom['persen'], 100), 1) }}%"></b></i>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>

                {{-- 1RM; cabor yang tidak punya tes 1RM tidak menampilkan panel kosong. --}}
                @if ($kekuatan->isNotEmpty())
                <section class="sp-pr-panel">
                    <h2 class="sp-pr-pita">Kekuatan maksimal (1RM)</h2>
                    @if ($baris1rm === [])
                        <p class="sp-pr-kosong">Belum ada hasil 1RM.</p>
                    @else
                        <div class="sp-pr-1rm">
                            <table class="sp-pr-tes">
                                <thead><tr><th>Gerakan</th><th>Max (kg)</th>@if ($persen1rm !== [])<th>Target</th><th>Capaian</th>@else<th></th>@endif</tr></thead>
                                <tbody>
                                    @foreach ($baris1rm as $b)
                                        <tr>
                                            <td>{{ $b['nama'] }}</td>
                                            <td><strong>{{ PresisiNilai::teks($b['nilai'], 'kg') }}</strong></td>
                                            @if ($persen1rm !== [])
                                            <td class="sp-pr-redup">{{ $b['target'] === null ? '–' : PresisiNilai::teks($b['target'], 'kg') }}</td>
                                            <td><strong data-warna="{{ $b['warna'] ?? '' }}">{{ $b['persen'] === null ? '–' : $f($b['persen'], 0).'%' }}</strong></td>
                                            @else
                                                <td class="sp-pr-1rm-batang"><i style="width: {{ round($b['nilai'] / max(array_column($baris1rm, 'nilai')) * 100, 1) }}%"></i></td>
                                            @endif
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
                @endif
            </div>
        </div>

        {{-- Tes turunan --}}
        @if ($tes['turunan'] !== [] || $riwayat['rast'] !== [] || count($riwayat['bleep']) >= 2)
            <h2 class="sp-pr-sub">Tes turunan: power anaerobik dan VO2max</h2>
            <div class="sp-pr-dua">
                @if (isset($tes['turunan']['rast']) || $riwayat['rast'] !== [])
                    <section class="sp-pr-kotak">
                        <span class="sp-pr-kotak-judul">RAST · power anaerobik</span>
                @isset($tes['turunan']['rast'])
                    @php $r = $tes['turunan']['rast']; $x = $r['extra']; @endphp
                        <div class="sp-pr-angka">
                            <div><span>Rata-rata</span><strong>{{ $f($r['rata'], 0) }} W</strong></div>
                            <div><span>Maksimum</span><strong>{{ $f($x['max'] ?? null, 0) }} W</strong></div>
                            <div><span>Minimum</span><strong>{{ $f($x['min'] ?? null, 0) }} W</strong></div>
                            <div><span>Fatigue index</span><strong>{{ $f($x['fatigue_index'] ?? null, 1) }}</strong><small>W/detik</small></div>
                        </div>
                @endisset
                @if ($riwayat['rast'] !== [])
                    @php
                        $dua = array_slice($riwayat['rast'], -2);
                        $puncak = max(array_merge(...array_column($dua, 'daya')));
                        $ttk = fn (array $w): array => array_map(fn ($v, $n) => ['x' => round(20 + $n * 260 / (count($w) - 1), 1), 'y' => round(88 - $v / $puncak * 72, 1), 'v' => $v], $w, array_keys($w));
                    @endphp
                        <span class="sp-pr-kotak-judul sp-pr-jeda">Watt tiap sprint</span>
                        <svg viewBox="0 0 300 102" class="sp-pr-garis">
                            <line x1="10" x2="290" y1="88" y2="88" class="sp-pr-radar-grid" />
                            @foreach ($dua as $u => $satu)
                                @php $akhir = $u === count($dua) - 1; $tk = $ttk($satu['daya']); @endphp
                                <polyline @class(['sp-pr-lalu' => ! $akhir]) points="{{ implode(' ', array_map(fn ($t) => $t['x'].','.$t['y'], $tk)) }}" />
                                @if ($akhir)
                                    @foreach ($tk as $n => $t)
                                        <circle cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                                        <text x="{{ $t['x'] }}" y="{{ $t['y'] + 12 }}" class="sp-pr-svg-nilai">{{ $f($t['v'], 0) }}</text>
                                        <text x="{{ $t['x'] }}" y="99" class="sp-pr-svg-label">Sprint {{ $n + 1 }}</text>
                                    @endforeach
                                @endif
                            @endforeach
                        </svg>
                        <p class="sp-pr-redup">Garis tebal: {{ end($dua)['nama'] }}.{{ count($dua) > 1 ? ' Garis putus-putus: '.$dua[0]['nama'].'.' : '' }}</p>
                @endif
                    </section>
                @endif
                @if (isset($tes['turunan']['bleep']) || count($riwayat['bleep']) >= 2)
                    <section class="sp-pr-kotak">
                        <span class="sp-pr-kotak-judul">Bleep test · VO2max</span>
                @isset($tes['turunan']['bleep'])
                    @php $b = $tes['turunan']['bleep']; @endphp
                        <div class="sp-pr-angka sp-pr-angka-dua">
                            <div><span>Level · balikan</span><strong>{{ $b['level'] ?? '–' }} · {{ $b['balikan'] ?? '–' }}</strong></div>
                            <div><span>VO2max</span><strong>{{ $f($b['vo2'], 1) }}</strong><small>ml/kg/menit</small></div>
                        </div>
                @endisset
                @if (count($riwayat['bleep']) >= 2)
                    @php $tv = $garis(array_column($riwayat['bleep'], 'vo2'), 300, 84, 20); @endphp
                        <span class="sp-pr-kotak-judul sp-pr-jeda">VO2max per tes (ml/kg/menit)</span>
                        <svg viewBox="0 0 300 102" class="sp-pr-garis">
                            <polyline points="{{ implode(' ', array_map(fn ($t) => $t['x'].','.$t['y'], $tv)) }}" />
                            @foreach ($tv as $n => $t)
                                <circle cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                                <text x="{{ $t['x'] }}" y="{{ $t['y'] - 6 }}" class="sp-pr-svg-nilai">{{ $f($riwayat['bleep'][$n]['vo2']) }}</text>
                                <text x="{{ $t['x'] }}" y="99" class="sp-pr-svg-label">{{ $riwayat['bleep'][$n]['nama'] }}</text>
                            @endforeach
                        </svg>
                @endif
                    </section>
                @endif
            </div>
        @endif
    @else
        <p class="sp-pr-kosong">Belum ada hasil tes fisik.</p>
    @endif

    {{-- Ringkasan --}}
    <h2 class="sp-pr-sub">Catatan</h2>
    <ul class="sp-pr-ringkas">
        @forelse ($ringkas as $r)
            <li>{{ $r }}</li>
        @empty
            <li>Belum ada data yang cukup untuk diringkas.</li>
        @endforelse
    </ul>
</div>
@endsection
