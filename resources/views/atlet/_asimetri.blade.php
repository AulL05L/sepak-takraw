{{--
    Asimetri kanan-kiri tiga item bilateral (spesifikasi 9.8). Dua batang
    sejajar dengan skala SAMA yang dimulai dari nol, supaya selisihnya terbaca
    sebagai selisih panjang. Penandanya selalu kalimat ("kiri lebih lemah"),
    tidak hanya warna batang. Satu sisi saja: batangnya digambar, penandanya
    tidak, dan sisi yang kosong ditulis "belum diuji", bukan batang nol (D-31).
--}}
@php
    use App\Support\Benchmark\Asimetri;

    $lebarBatang = 170;
    $barisBatang = [['kanan', 'Kanan', 4], ['kiri', 'Kiri', 26]];
@endphp

<section data-asimetri-bagian aria-labelledby="judul-asimetri">
    <h2 class="sp-kepala-bagian mt-8" id="judul-asimetri">Asimetri kanan-kiri</h2>
    <p class="sp-bantuan">
        Selisih kedua sisi dibagi sisi yang lebih besar. Ditandai bila selisihnya
        {{ $f(Asimetri::AMBANG, 0) }}% atau lebih. Ambang {{ $f(Asimetri::AMBANG, 0) }}% belum berujukan:
        angka kerja untuk dikonfirmasi pelatih, bukan hasil literatur.
        Batang dimulai dari nol dan sama skalanya untuk kedua sisi.
    </p>

    <ul class="sp-asimetri mt-3">
        @foreach ($asimetri as $a)
            @php
                $maks = max($a['kanan'] ?? 0.0, $a['kiri'] ?? 0.0);
                $kosong = $a['kanan'] === null ? 'kanan' : ($a['kiri'] === null ? 'kiri' : null);
                $ringkas = collect($barisBatang)->map(fn (array $b) => $b[1].' '.($a[$b[0]] === null ? 'belum diuji' : $f($a[$b[0]], $a['desimal']).' '.$a['satuan']))->implode(', ');
            @endphp
            <li class="sp-asimetri-item {{ $a['ditandai'] ? 'sp-asimetri-ditandai' : '' }}" data-asimetri="{{ $a['nama'] }}" @if ($a['ditandai']) data-ditandai @endif>
                <p class="sp-asimetri-kepala">
                    <strong>{{ $a['nama'] }}</strong>
                    <span class="sp-redup">{{ $a['sesi'] }}</span>
                </p>
                <svg class="sp-asimetri-svg" viewBox="0 0 300 44" role="img" aria-labelledby="asimetri-{{ $loop->index }}" focusable="false">
                    <title id="asimetri-{{ $loop->index }}">{{ $a['nama'] }}: {{ $ringkas }}</title>
                    @foreach ($barisBatang as [$sisi, $nama, $y])
                        <text class="sp-asimetri-sisi" x="0" y="{{ $y + 11 }}">{{ $nama }}</text>
                        @if ($a[$sisi] === null)
                            <text class="sp-asimetri-nilai" x="44" y="{{ $y + 11 }}">belum diuji</text>
                        @else
                            @php $w = $maks > 0.0 ? round($a[$sisi] / $maks * $lebarBatang, 1) : 0.0; @endphp
                            <rect class="sp-asimetri-batang {{ $a['ditandai'] && $a['lemah'] === $sisi ? 'sp-asimetri-lemah' : '' }}"
                                  data-batang="{{ $sisi }}" x="44" y="{{ $y }}" width="{{ $w }}" height="14" />
                            <text class="sp-asimetri-nilai" x="{{ 44 + $w + 6 }}" y="{{ $y + 11 }}">{{ $f($a[$sisi], $a['desimal']) }} {{ $a['satuan'] }}</text>
                        @endif
                    @endforeach
                </svg>
                @if ($a['persen'] === null)
                    <p class="sp-asimetri-putusan">
                        @if ($kosong !== null)
                            Tidak dihitung: {{ $kosong }} belum diuji pada sesi ini.
                        @else
                            Tidak dihitung: kedua sisi bernilai nol.
                        @endif
                    </p>
                @elseif ($a['ditandai'])
                    <p class="sp-asimetri-putusan">
                        <span class="sp-lencana sp-lencana-galat">Ditandai</span>
                        Asimetri {{ $f($a['persen'], 1) }}%: {{ $a['lemah'] }} lebih lemah.
                    </p>
                @else
                    <p class="sp-asimetri-putusan">
                        Asimetri {{ $f($a['persen'], 1) }}%, di bawah ambang.
                    </p>
                @endif
            </li>
        @endforeach
    </ul>
</section>
