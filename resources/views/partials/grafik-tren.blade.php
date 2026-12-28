@php
    use App\Support\Biomotor\GrafikTren;
    use App\Support\Tests\SesiTes;
@endphp
{{--
    Grafik tren satu tes di pop-up, dengan garis skala. Dipakai Perkembangan tim
    (rata-rata tim) dan profil atlet (nilai atlet itu sendiri).

    Menerima: $seri (sisi => nilai per sesi), $sesi, $tinggiBaik, $desimal,
    $satuan, $ringkasan (teks pembaca layar), $f, $namaSisi, dan $target bila ada.

    Angka skala dan nama sesi adalah teks HTML, bukan teks SVG: grafiknya
    melebar mengikuti pop-up, sedangkan tulisannya harus tetap seukuran.
--}}
@php
    $target ??= null;
    $g = GrafikTren::susun($seri, $tinggiBaik, $desimal, $target);
    $persenY = fn (float $y): float => round($y / GrafikTren::TINGGI * 100, 2);
    $huruf = max([0, ...array_map(fn ($s) => mb_strlen($s['teks']), $g['garis'])]);
@endphp
{{-- Tes yang tidak punya satu nilai pun tidak punya skala, jadi grafiknya tidak dibuat. --}}
@if ($g['garis'] !== [])
<div class="sp-tren-grafik">
    @if (isset($seri['kiri']) || $g['target'] !== null)
        <p class="sp-kartu-biomotor-legenda">
            @isset($seri['kiri'])
                <span class="sp-legenda-kanan">Kanan (garis penuh)</span>
                <span class="sp-legenda-kiri">Kiri (garis putus-putus)</span>
            @endisset
            @if ($g['target'] !== null)
                <span class="sp-legenda-target">Target {{ $f($target, $desimal) }} {{ $satuan }}</span>
            @endif
        </p>
    @endif

    <div class="sp-tren-kisi" style="--huruf: {{ $huruf }}">
        <span class="sp-tren-satuan">{{ $satuan }}</span>
        <div class="sp-tren-skala" aria-hidden="true">
            @foreach ($g['garis'] as $s)
                <span style="top: {{ $persenY($s['y']) }}%">{{ $s['teks'] }}</span>
            @endforeach
        </div>
        <svg class="sp-grafik" data-grafik="tes" viewBox="0 0 {{ GrafikTren::LEBAR }} {{ GrafikTren::TINGGI }}"
             role="img" aria-label="{{ $ringkasan }}" focusable="false">
            @foreach ($g['garis'] as $s)
                <line class="sp-tren-garis" x1="0" y1="{{ $s['y'] }}" x2="{{ GrafikTren::LEBAR }}" y2="{{ $s['y'] }}" />
            @endforeach
            @if ($g['target'] !== null)
                <line class="sp-tren-target" x1="0" y1="{{ $g['target'] }}" x2="{{ GrafikTren::LEBAR }}" y2="{{ $g['target'] }}" />
            @endif
            @foreach ($g['titik'] as $sisi => $titik)
                @foreach ($g['ruas'][$sisi] as $ruas)
                    <polyline data-sisi="{{ $sisi }}" class="sp-grafik-garis" points="{{ $ruas }}" />
                @endforeach
                @foreach ($titik as $t)
                    @if ($t['y'] !== null)
                        <circle data-sisi="{{ $sisi }}" class="sp-grafik-titik" cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                    @endif
                @endforeach
            @endforeach
        </svg>
        <ol class="sp-bio-sesi" aria-hidden="true">
            @foreach ($sesi as $n => $s)
                <li>
                    <strong>{{ trim(preg_replace('/\s*[,(].*$/u', '', $s['label'])) }}</strong>
                    @unless ($s['perkiraan'])
                        <span>{{ SesiTes::tanggal($s, 'j M') }}</span>
                    @endunless
                    @if (count($sesi) <= 6)
                        @foreach ($seri as $sisi => $nilai)
                            <span class="sp-bio-sesi-nilai" data-sisi="{{ $sisi }}">{{ $nilai[$n] === null ? '–' : $f($nilai[$n], $desimal) }}</span>
                        @endforeach
                    @endif
                </li>
            @endforeach
        </ol>
    </div>

    <p class="sp-redup sp-rinci-catatan">
        Titik lebih tinggi selalu berarti lebih baik.
        @unless ($tinggiBaik)
            Karena itu angka yang lebih kecil ada di atas.
        @endunless
    </p>
</div>
@endif
