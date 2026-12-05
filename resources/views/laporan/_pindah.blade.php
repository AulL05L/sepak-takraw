{{-- Pindah antara laporan kondisi fisik dan laporan kesiapan harian. Butuh: $fisik, $kesiapan, $aktif. --}}
<nav class="sp-segmen sp-cetak-pindah" aria-label="Jenis laporan">
    <a href="{{ $fisik }}" class="sp-segmen-item" @if ($aktif === 'fisik') aria-current="page" @endif>Kondisi fisik</a>
    <a href="{{ $kesiapan }}" class="sp-segmen-item" @if ($aktif === 'kesiapan') aria-current="page" @endif>Kesiapan harian</a>
</nav>
