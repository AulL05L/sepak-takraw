{{--
    Kop laporan: logo, instansi, tanggal cetak, dan judul. Dipakai semua laporan cetak.
    Butuh: $judul, $tanggal.
--}}
<header class="sp-pr-kop">
    <span class="sp-pr-logo" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 17 12 6l6 11" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
    <div>
        <strong>PPLM DKI JAKARTA</strong>
        <span>Program Pembinaan Prestasi · PeakLab</span>
    </div>
    <p>Versi DEMO<br>Dicetak {{ $tanggal->translatedFormat('j F Y') }}</p>
</header>

<h1 class="sp-pr-judul">{{ $judul }}</h1>
