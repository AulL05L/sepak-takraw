@extends('layouts.cetak')

@section('title', 'Laporan kesiapan '.$l['identitas']['nama'].' · '.config('app.name'))
@section('kembali', '/atlet/'.$l['atlet']->id.'/detail')
@section('judul-alat', 'Laporan atlet '.$l['identitas']['nama'])
@section('pindah-laporan')
    @include('laporan._pindah', ['fisik' => '/atlet/'.$l['atlet']->id.'/laporan', 'kesiapan' => '/atlet/'.$l['atlet']->id.'/laporan/kesiapan', 'aktif' => 'kesiapan'])
@endsection

{{--
    Laporan kesiapan harian satu atlet: arah pemulihan hari ini, lalu
    monitoring 14 hari (kesiapan, nadi istirahat, tidur, beban dan RPE, keluhan).
    Terpisah dari laporan kondisi fisik.
--}}
@php
    $f = fn (?float $n, int $d = 1): string => $n === null ? '–' : number_format($n, $d, ',', '.');
    $id = $l['identitas'];
    $a = $l['pemulihan']['arah'];
    $nadi = array_values(array_filter(array_column($l['kesiapan']['deret'], 'nadi'), fn ($v) => $v !== null));
@endphp

@section('content')
<div class="sp-pr">
    @include('laporan._kop', ['judul' => 'Laporan kesiapan harian', 'tanggal' => $l['tanggal']])

    <div class="sp-pr-nama">
        <strong>{{ $id['nama'] }}</strong>
        <span>{{ $a ? 'Arah pemulihan: '.$a['label'].' ('.$l['pemulihan']['tanggal']->translatedFormat('j F').')' : 'Belum ada isian kesiapan 7 hari terakhir' }}</span>
    </div>

    <dl class="sp-pr-id">
        <div><dt>Atlet</dt><dd>{{ $id['kode'] }}</dd></div>
        <div><dt>Putra/putri</dt><dd>{{ $id['gender'] }}</dd></div>
        <div><dt>Posisi</dt><dd>{{ $id['posisi'] }}</dd></div>
        <div><dt>Umur</dt><dd>{{ $id['usia'] === null ? '–' : $id['usia'].' tahun' }}</dd></div>
        <div><dt>Periode</dt><dd>{{ $l['kesiapan']['deret'][0]['tanggal']->translatedFormat('j M') }} – {{ $l['tanggal']->translatedFormat('j M Y') }}</dd></div>
    </dl>

    @include('laporan._periodisasi', ['cabor' => $l['atlet']->sport])

    <div class="sp-pr-angka sp-tim-angka">
        <div><span>Terisi</span><strong>{{ $l['kesiapan']['terisi'] }}/{{ $l['kesiapan']['hari'] }}</strong><small>hari</small></div>
        <div><span>Skor rata-rata</span><strong>{{ $f($l['kesiapan']['rata'], 2) }}</strong><small>skala 1–5</small></div>
        <div><span>Nadi istirahat</span><strong>{{ $nadi ? $f(array_sum($nadi) / count($nadi), 0) : '–' }}</strong><small>{{ $l['kesiapan']['nadiBiasa'] !== null ? 'biasanya '.$f($l['kesiapan']['nadiBiasa'], 0).' bpm' : 'bpm' }}</small></div>
        <div><span>Beban 7 hari</span><strong>{{ number_format($l['beban']['total'], 0, ',', '.') }}</strong><small>AU</small></div>
    </div>

    @if ($a !== null && $a['saran'] !== [])
        <h2 class="sp-pr-sub">Arah pemulihan</h2>
        <table class="sp-pr-tes sp-pr-saran" data-arah="{{ $a['arah'] }}">
            <tbody>
                @foreach ($a['saran'] as $s)
                    <tr>
                        <td class="sp-pr-redup">{{ $s['namaTema'] }}</td>
                        <td><strong>{{ $s['judul'] }}.</strong> {{ $s['isi'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Monitoring harian 14 hari: kesiapan, nadi istirahat, tidur, beban dan RPE, keluhan. --}}
    @php
        $mk = $l['kesiapan'];
        $hari = $mk['deret'];
        $nHari = count($hari);
        $lebarHari = 300 / max($nHari, 1);
        $nadiAda = array_values(array_filter(array_column($hari, 'nadi'), fn ($v) => $v !== null));
        $tidurAda = array_values(array_filter(array_column($hari, 'tidur'), fn ($v) => $v !== null));
        $beban14 = array_values($l['beban']['harian14']);
        $maksBeban = max([1, ...$beban14]);
        // Skala nadi: rentang data dan pita kebiasaan, ditambah ruang 3 bpm.
        $nadiMin = $nadiAda === [] ? 0 : min([...$nadiAda, $mk['nadiBiasa'] ?? $nadiAda[0]]) - 3;
        $nadiMaks = $nadiAda === [] ? 1 : max([...$nadiAda, ($mk['nadiBiasa'] ?? 0) + ($mk['nadiSwc'] ?? 0)]) + 3;
        $yNadi = fn (float $v): float => round(8 + (1 - ($v - $nadiMin) / max($nadiMaks - $nadiMin, 1)) * 70, 1);
    @endphp
    <h2 class="sp-pr-sub">Monitoring harian ({{ $nHari }} hari)</h2>
    <div class="sp-pr-dua">
        <section class="sp-pr-kotak">
            <span class="sp-pr-kotak-judul">Kesiapan harian (skor 1–5)</span>
            <svg viewBox="0 0 300 104" class="sp-pr-hari">
                @foreach ($hari as $n => $h)
                    @php $x = $n * $lebarHari; $t = $h['skor'] === null ? 0 : max(0, ($h['skor'] - 1) / 4) * 78; @endphp
                    @if ($h['skor'] !== null)
                        <rect x="{{ round($x + 2, 1) }}" y="{{ round(84 - $t, 1) }}" width="{{ round($lebarHari - 4, 1) }}" height="{{ round(max($t, 2), 1) }}" rx="2" data-status="{{ $h['status']?->value }}" />
                    @else
                        <rect x="{{ round($x + 2, 1) }}" y="82" width="{{ round($lebarHari - 4, 1) }}" height="2" class="sp-pr-hari-kosong" />
                    @endif
                    <text x="{{ round($x + $lebarHari / 2, 1) }}" y="98" class="sp-pr-svg-label">{{ $h['tanggal']->format('j') }}</text>
                @endforeach
            </svg>
            <div class="sp-pr-legenda">
                <span data-status="merah">Merah {{ $mk['hitung']['merah'] }}</span>
                <span data-status="kuning">Kuning {{ $mk['hitung']['kuning'] }}</span>
                <span data-status="hijau">Hijau {{ $mk['hitung']['hijau'] }}</span>
                <span>Terisi {{ $mk['terisi'] }}/{{ $nHari }}</span>
            </div>
        </section>

        <section class="sp-pr-kotak">
            <span class="sp-pr-kotak-judul">Denyut nadi istirahat (bpm) dan tidur (jam)</span>
            @if ($nadiAda === [] && $tidurAda === [])
                <p class="sp-pr-kosong">Belum ada data nadi atau tidur.</p>
            @else
                <svg viewBox="0 0 300 104" class="sp-pr-hari">
                    @if ($mk['nadiBiasa'] !== null && $nadiAda !== [])
                        @php $atas = $yNadi($mk['nadiBiasa'] + $mk['nadiSwc']); $bawah = $yNadi($mk['nadiBiasa'] - $mk['nadiSwc']); @endphp
                        <rect x="0" y="{{ $atas }}" width="300" height="{{ round($bawah - $atas, 1) }}" class="sp-pr-pita-biasa" />
                        <line x1="0" x2="300" y1="{{ $yNadi($mk['nadiBiasa']) }}" y2="{{ $yNadi($mk['nadiBiasa']) }}" class="sp-pr-garis-biasa" />
                    @endif
                    @foreach ($hari as $n => $h)
                        @if ($h['tidur'] !== null)
                            @php $tt = min($h['tidur'], 10) / 10 * 26; @endphp
                            <rect x="{{ round($n * $lebarHari + 4, 1) }}" y="{{ round(84 - $tt, 1) }}" width="{{ round($lebarHari - 8, 1) }}" height="{{ round($tt, 1) }}" class="sp-pr-tidur" data-kurang="{{ $h['tidur'] < 7 ? 1 : 0 }}" />
                        @endif
                    @endforeach
                    @php
                        $titikNadi = [];
                        foreach ($hari as $n => $h) {
                            if ($h['nadi'] !== null) {
                                $titikNadi[] = ['x' => round($n * $lebarHari + $lebarHari / 2, 1), 'y' => $yNadi($h['nadi']), 'v' => $h['nadi'],
                                    'naik' => $mk['nadiBiasa'] !== null && $h['nadi'] - $mk['nadiBiasa'] > $mk['nadiSwc']];
                            }
                        }
                    @endphp
                    <polyline class="sp-pr-garis-nadi" points="{{ implode(' ', array_map(fn ($t) => $t['x'].','.$t['y'], $titikNadi)) }}" />
                    @foreach ($titikNadi as $t)
                        <circle cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="2.6" class="{{ $t['naik'] ? 'sp-pr-nadi-naik' : 'sp-pr-nadi' }}" />
                    @endforeach
                    @foreach ($hari as $n => $h)
                        <text x="{{ round($n * $lebarHari + $lebarHari / 2, 1) }}" y="98" class="sp-pr-svg-label">{{ $h['tanggal']->format('j') }}</text>
                    @endforeach
                </svg>
                <div class="sp-pr-legenda">
                    <span class="sp-pr-leg-nadi">Nadi{{ $nadiAda ? ' rata '.$f(array_sum($nadiAda) / count($nadiAda), 0) : '' }}</span>
                    @if ($mk['nadiBiasa'] !== null)<span class="sp-pr-leg-biasa">Biasanya {{ $f($mk['nadiBiasa'], 0) }} ± {{ $f($mk['nadiSwc'], 0) }}</span>@endif
                    <span class="sp-pr-leg-tidur">Tidur{{ $tidurAda ? ' rata '.$f(array_sum($tidurAda) / count($tidurAda)).' jam' : '' }}</span>
                </div>
            @endif
        </section>
    </div>

    <div class="sp-pr-dua sp-pr-jarak">
        <section class="sp-pr-kotak">
            <span class="sp-pr-kotak-judul">Beban latihan harian (AU = lama × RPE)</span>
            <svg viewBox="0 0 300 104" class="sp-pr-hari">
                @foreach ($beban14 as $n => $v)
                    @php $tb = $v / $maksBeban * 78; @endphp
                    <rect x="{{ round($n * $lebarHari + 2, 1) }}" y="{{ round(84 - $tb, 1) }}" width="{{ round($lebarHari - 4, 1) }}" height="{{ round(max($tb, $v > 0 ? 2 : 0), 1) }}" rx="2" class="sp-pr-beban" />
                    <text x="{{ round($n * $lebarHari + $lebarHari / 2, 1) }}" y="98" class="sp-pr-svg-label">{{ $hari[$n]['tanggal']->format('j') }}</text>
                @endforeach
            </svg>
            <div class="sp-pr-angka sp-pr-angka-empat">
                <div><span>RPE rata-rata</span><strong>{{ $f($l['beban']['rpeRata'], 1) }}</strong><small>{{ $l['beban']['sesi'] }} sesi</small></div>
                <div><span>Keseragaman beban</span><strong>{{ $f($l['beban']['monotony'], 2) }}</strong><small>monotony, 7 hari</small></div>
                <div><span>Tekanan latihan</span><strong>{{ $l['beban']['strain'] === null ? '–' : number_format($l['beban']['strain'], 0, ',', '.') }}</strong><small>strain, 7 hari</small></div>
                <div><span>Dibanding 4 minggu</span><strong>{{ $f($l['beban']['acwr'], 2) }}</strong><small>ACWR</small></div>
            </div>
        </section>

        @if ($mk['bolehKeluhan'])
            <section class="sp-pr-kotak">
                <span class="sp-pr-kotak-judul">Riwayat keluhan fisik ({{ count($mk['keluhan']) }})</span>
                @if ($mk['keluhan'] === [])
                    <p class="sp-pr-kosong">Tidak ada keluhan dalam {{ $nHari }} hari terakhir.</p>
                @else
                    <table class="sp-pr-tes">
                        <tbody>
                            @foreach ($mk['keluhan'] as $k)
                                <tr><td class="sp-pr-redup">{{ $k['tanggal']->translatedFormat('j M') }}</td><td>{{ $k['keluhan'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endif
    </div>

</div>
@endsection
