{{--
    Cincin kesiapan skuad: satu ruas untuk tiap atlet, diwarnai menurut status
    pagi ini. Gambar umum untuk semua cabang olahraga PPLM, dipakai halaman
    depan dan halaman masuk. Angkanya CONTOH, sama dengan kartu contoh di
    halaman depan (14 dari 24 mengisi, 5 perlu dicek), bukan data sungguhan.
    Butuh: $tema ('gelap' atau 'terang') untuk warna teks di tengah.
--}}
@php
    $status = array_merge(
        array_fill(0, 9, 'hijau'),
        array_fill(0, 3, 'kuning'),
        array_fill(0, 2, 'merah'),
        array_fill(0, 10, 'belum'),
    );
    $jumlah = count($status);
    $r = 150;
    $langkah = 360 / $jumlah;
    $celah = 3.2;
    $titik = fn (float $sudut): string => round($r * cos(deg2rad($sudut)), 2).' '.round($r * sin(deg2rad($sudut)), 2);
    $mengisi = count(array_filter($status, fn ($s) => $s !== 'belum'));
@endphp
<svg class="sp-cincin" data-tema="{{ $tema ?? 'gelap' }}" viewBox="-200 -200 400 400" focusable="false">
    <circle class="sp-cincin-alas" r="{{ $r }}" />
    @foreach ($status as $i => $s)
        @php($awal = -90 + $i * $langkah + $celah / 2)
        <path class="sp-cincin-ruas" data-status="{{ $s }}" style="--i: {{ $i }}"
              d="M {{ $titik($awal) }} A {{ $r }} {{ $r }} 0 0 1 {{ $titik($awal + $langkah - $celah) }}" />
    @endforeach
    <text class="sp-cincin-angka" y="14" text-anchor="middle">{{ $mengisi }}</text>
    <text class="sp-cincin-teks" y="56" text-anchor="middle">dari {{ $jumlah }} atlet</text>
    <text class="sp-cincin-teks" y="84" text-anchor="middle">sudah mengisi</text>
</svg>
