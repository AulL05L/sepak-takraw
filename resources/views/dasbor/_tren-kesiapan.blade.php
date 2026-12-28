{{--
    Tren kesiapan skuad 14 hari. Satu kolom per hari, ditumpuk merah, kuning,
    hijau, belum ada baseline; sisa tinggi kolom adalah yang belum mengisi,
    jadi kolom pendek berarti banyak yang bolong, bukan banyak yang hijau.

    Warna tidak pernah sendirian: tiap kolom membawa angka "perlu dicek"
    (merah + kuning) yang terbaca, dan kalimat lengkap hari itu untuk pembaca
    layar. Tanggal ditulis tiap hari karena stripnya hanya 14 kolom.

    Butuh: $tren dari TodayController::tren().
--}}
@php
    $tinggi = fn (int $n, int $aktif): float => $aktif > 0 ? round($n / $aktif * 100, 2) : 0.0;
    $perluDicek = array_map(fn (array $h): int => $h['merah'] + $h['kuning'], $tren);
    $hariTerisi = array_values(array_filter($tren, fn (array $h): bool => $h['terisi'] > 0));
@endphp

<section class="mt-8" aria-labelledby="judul-tren-kesiapan">
    <h2 id="judul-tren-kesiapan" class="sp-hari-subjudul">Tren kesiapan 14 hari</h2>
    <p class="sp-hari-bantuan">
        Tinggi kolom = berapa atlet mengisi hari itu; warna = statusnya. Angka di bawah kolom
        adalah jumlah atlet merah dan kuning hari itu, titik berarti nol.
        Status dibandingkan dengan kebiasaan tiap atlet, bukan antar atlet.
    </p>

    @if ($hariTerisi === [])
        <p class="sp-pesan mt-4">Belum ada isian kesiapan dalam 14 hari terakhir.</p>
    @else
        <ol class="sp-tren-kesiapan mt-4">
            @foreach ($tren as $i => $h)
                <li class="sp-tren-kesiapan-hari" @if ($h['hari_ini']) data-kini="1" @endif>
                    <span class="sp-tren-kesiapan-kolom" aria-hidden="true">
                        @foreach (['merah', 'kuning', 'hijau', 'belum_ada_baseline'] as $status)
                            @if ($h[$status] > 0)
                                <span data-status="{{ $status }}" style="height: {{ $tinggi($h[$status], $h['aktif']) }}%"></span>
                            @endif
                        @endforeach
                    </span>
                    <span class="sp-tren-kesiapan-angka" aria-hidden="true" @if ($perluDicek[$i] > 0) data-ada="1" @endif>
                        {{ $perluDicek[$i] > 0 ? $perluDicek[$i] : '·' }}
                    </span>
                    <span class="sp-tren-kesiapan-tgl" aria-hidden="true">
                        {{ $h['tanggal']->translatedFormat('j') }}
                        <small>{{ $h['hari_ini'] ? 'Kini' : $h['tanggal']->translatedFormat('D') }}</small>
                    </span>
                    <span class="sr-only">
                        {{ $h['tanggal']->translatedFormat('l j F') }}:
                        {{ $h['merah'] }} merah, {{ $h['kuning'] }} kuning, {{ $h['hijau'] }} hijau,
                        {{ $h['belum_ada_baseline'] }} belum ada data awal,
                        {{ $h['belum_isi'] }} belum mengisi dari {{ $h['aktif'] }} atlet aktif.
                    </span>
                </li>
            @endforeach
        </ol>

        <ul class="sp-legenda-pil mt-4">
            <li data-warna="merah"><span aria-hidden="true">✕</span> Merah</li>
            <li data-warna="kuning"><span aria-hidden="true">!</span> Kuning</li>
            <li data-warna="hijau"><span aria-hidden="true">✓</span> Hijau</li>
            <li><span aria-hidden="true">◇</span> Belum ada data awal</li>
            <li><span aria-hidden="true">·</span> Sisa kolom yang kosong = belum mengisi</li>
        </ul>
    @endif
</section>
