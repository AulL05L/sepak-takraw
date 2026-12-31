{{--
    Radar biomotor gelap untuk laporan cetak (tim dan atlet). Butuh minimal tiga
    komponen; pemanggil yang memeriksanya. Capaian di atas 120% dijepit di tepi,
    angkanya tetap ditulis apa adanya.
    Butuh: $titikRadar (list ['nama' => string, 'persen' => float]).
--}}
@php
    $jml = count($titikRadar);
    // Jari-jari untuk 100% target. Banyak komponen: gambar lebih besar dan nama dipendekkan, supaya labelnya tidak berdesakan.
    $ramai = $jml > 7;
    $jari = $ramai ? 116 : 88;
    $pendek = $ramai ? ['Anaerobic Endurance' => 'Anaerobic', 'Aerobic Endurance' => 'Aerobic', 'Muscle Endurance' => 'M. Endurance', 'Abdominal Endurance' => 'Abdominal', 'Arm Endurance' => 'Arm End.'] : [];
    $pendek += ['Upper Muscle Endurance' => 'Upper M. End.', 'Lower Muscle Endurance' => 'Lower M. End.'];
    $xy = fn (int $i, float $persen, float $geser = 0): array => [
        round(200 + (min(max($persen, 0), 120) / 100 * $jari + $geser) * sin(2 * M_PI * $i / $jml), 1),
        round(138 - (min(max($persen, 0), 120) / 100 * $jari + $geser) * cos(2 * M_PI * $i / $jml), 1),
    ];
    $bentuk = fn (callable $persen): string => implode(' ', array_map(fn ($i) => implode(',', $xy($i, $persen($i))), range(0, $jml - 1)));
@endphp
<svg viewBox="{{ $ramai ? '-36 -44 472 366' : '-16 -8 432 290' }}" @class(['sp-radar-gelap', 'sp-radar-ramai' => $ramai]) data-radar role="img"
     aria-label="{{ implode(', ', array_map(fn ($t) => $t['nama'].' '.round($t['persen']).'%', $titikRadar)) }}">
    @foreach ([25, 50, 75, 100] as $cc)
        <polygon @class(['sp-radar-cincin', 'sp-radar-target' => $cc === 100]) points="{{ $bentuk(fn () => $cc) }}" />
    @endforeach
    @foreach ($titikRadar as $i => $t)
        @php [$x, $y] = $xy($i, 100); @endphp
        <line class="sp-radar-cincin" x1="200" y1="138" x2="{{ $x }}" y2="{{ $y }}" />
    @endforeach
    <polygon class="sp-radar-isi" points="{{ $bentuk(fn ($i) => $titikRadar[$i]['persen']) }}" />
    <text class="sp-radar-skala" x="204" y="{{ 138 - $jari / 2 - 2 }}">50%</text>
    <text class="sp-radar-skala" x="204" y="{{ 138 - $jari - 2 }}">100%</text>
    @foreach ($titikRadar as $i => $t)
        @php
            [$x, $y] = $xy($i, $t['persen']);
            [$lx, $ly] = $xy($i, 120, 14);
            $samping = sin(2 * M_PI * $i / $jml);
            $ly -= $i === 0 ? 5 : 0; // label atas menjauh dari titik yang melewati target
        @endphp
        <circle class="sp-radar-titik" cx="{{ $x }}" cy="{{ $y }}" r="3.5" />
        <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="{{ abs($samping) < 0.2 ? 'middle' : ($samping > 0 ? 'start' : 'end') }}">{{ $pendek[$t['nama']] ?? $t['nama'] }}
            <tspan x="{{ $lx }}" dy="12" class="sp-radar-persen">{{ round($t['persen']) }}%</tspan></text>
    @endforeach
</svg>
