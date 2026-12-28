{{--
    Satu kotak periodisasi untuk laporan cetak: fase hari ini, pertandingan
    berikutnya, dan status taper cabor itu. Tidak tampil bila cabor belum
    punya fase maupun pertandingan.
    Butuh: $cabor (kunci cabor).
--}}
@php
    $hariLap = now('Asia/Jakarta')->startOfDay();
    $rp = $cabor ? (App\Support\Periodisasi\Kalender::ringkasan([$cabor], $hariLap)[0] ?? null) : null;
    $tp = $cabor ? (App\Support\Periodisasi\Taper::untuk([$cabor], $hariLap)[$cabor] ?? null) : null;
@endphp
@if ($rp && ($rp['fase'] || $rp['tanding']))
    <section class="sp-pr-kotak sp-pr-periodisasi">
        <span class="sp-pr-kotak-judul">JADWAL LATIHAN {{ mb_strtoupper(App\Support\Cabor\Cabor::nama($cabor)) }}</span>
        <p>
            @if ($rp['fase'])Fase {{ mb_strtolower($rp['fase']->label()) }}.@endif
            @if ($rp['tanding'])
                {{ $rp['tanding']->name }}, {{ match ($rp['hariLagi']) { 0 => 'hari ini', 1 => 'besok', default => $rp['hariLagi'].' hari lagi' } }}.
            @endif
            @if ($tp && $tp['turun'] !== null)
                Menuju lomba (taper): beban 7 hari {{ $tp['turun'] >= 0 ? 'turun' : 'naik' }} {{ abs(round($tp['turun'] * 100)) }}% dari biasanya
                (target turun {{ round(App\Support\Periodisasi\Taper::TURUN_MIN * 100) }} sampai {{ round(App\Support\Periodisasi\Taper::TURUN_MAKS * 100) }}%).
            @endif
        </p>
    </section>
@endif
