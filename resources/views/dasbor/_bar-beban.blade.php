{{--
    Beban 7 hari satu atlet: angka, bar terhadap skala tim, garis rata-rata
    tim, dan selisihnya dalam kalimat. Bar hanya penguat; kalimatnya yang
    dibaca pembaca layar.
    Butuh: $b (baris atlet dengan beban dan rata-rata cabornya), $posisi,
    $selisih, $angka (dari dasbor.hari-ini).
--}}
@php
    $nilai = $b['beban'];
    $rataBeban = $b['rata'];
    $persen = $selisih($b);
@endphp
<p class="sp-kartu-perhatian-baris">Beban 7 hari <strong>{{ $angka($nilai) }} AU</strong></p>
<div class="sp-bar-beban" aria-hidden="true">
    <span class="sp-bar-beban-isi" style="width: {{ $posisi($nilai) }}%"></span>
    @if ($rataBeban > 0)
        <span class="sp-bar-beban-rata" style="left: {{ $posisi($rataBeban) }}%"></span>
    @endif
</div>
@if ($persen !== null)
    <p class="sp-kartu-perhatian-sub">
        @if ($persen > 0)
            ▲ {{ $persen }}% di atas rata-rata tim
        @elseif ($persen < 0)
            ▼ {{ abs($persen) }}% di bawah rata-rata tim
        @else
            Sama dengan rata-rata tim
        @endif
    </p>
@endif
