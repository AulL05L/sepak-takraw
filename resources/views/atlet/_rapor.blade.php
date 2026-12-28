@php use App\Support\Benchmark\Persentase; @endphp
{{--
    Rapor benchmark: satu baris per item berbenchmark, satu kolom per sesi tes.

    Tata letaknya meniru tabel "ITEM TEST FISIK" di Excel klien -- kolom
    Benchmark lalu Test 1, 2, 3, 4, dengan %Performance di bawah tiap nilai --
    tetapi item dan benchmark-nya milik master `test_items` sistem, bukan yang
    tertulis di berkas klien.

    Rumus %Performance-nya sama persis dengan heatmap Ringkasan tim dan radar
    di layar ini: satu kelas Persentase, satu aturan. Termasuk untuk Sprint 20 m
    dan T Test, yang makin kecil makin baik dan karena itu dihitung
    benchmark dibagi nilai -- berbeda dari Excel klien, dan itu disengaja.
--}}
@if ($rapor['baris'] !== [] && $rapor['sesi'] !== [])
    @php
        $simbol = ['hijau' => '✓', 'kuning' => '!', 'merah' => '✕'];
    @endphp

    <h2 class="sp-kepala-bagian mt-8">Rapor terhadap target</h2>
    <p class="sp-bantuan">
        Nilai atlet ini pada tiap sesi tes, beserta persennya terhadap target. Persen yang lebih besar
        selalu berarti lebih baik, termasuk untuk item yang makin kecil makin baik.
        Kotak kosong berarti belum diuji pada sesi itu, bukan nol.
    </p>

    <div class="sp-kartu sp-gulung mt-3">
        <table class="sp-rapor">
            <caption class="sr-only">
                Rapor target per sesi tes, nilai dan persen terhadap target
            </caption>
            <thead>
                <tr>
                    <th scope="col">Item</th>
                    <th scope="col">Target</th>
                    @foreach ($rapor['sesi'] as $s)
                        <th scope="col">
                            {{ $s['label'] }}
                            @unless ($s['perkiraan'])
                                <span class="sp-rapor-tanggal">{{ $tgl($s['tanggal'], 'j M Y') }}</span>
                            @endunless
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rapor['baris'] as $b)
                    <tr>
                        <th scope="row">
                            {{ $b['nama'] }}
                            <span class="sp-rapor-satuan">
                                {{ $b['satuan'] }} &middot; {{ $b['tinggi_baik'] ? 'makin besar makin baik' : 'makin kecil makin baik' }}
                            </span>
                        </th>
                        <td class="sp-rapor-acuan">{{ $f($b['benchmark'], $b['desimal']) }}</td>
                        @foreach ($b['sel'] as $sel)
                            <td class="sp-sel sp-rapor-sel"
                                @if ($sel['warna'] !== null) data-warna="{{ $sel['warna'] }}" @endif
                                @if ($sel['persen'] === null) data-status="belum_diuji" @endif>
                                @if ($sel['persen'] === null)
                                    <span class="sp-rapor-nilai">&mdash;</span>
                                    <span class="sp-sel-baca">belum diuji</span>
                                @else
                                    <span class="sp-rapor-nilai">{{ $f($sel['nilai'], $b['desimal']) }}</span>
                                    <span class="sp-rapor-persen">
                                        <span aria-hidden="true">{{ $simbol[$sel['warna']] }}</span>
                                        {{ $f($sel['persen'], 1) }}%
                                    </span>
                                    <span class="sp-sel-baca">{{ $sel['warna'] }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <ul class="sp-legenda mt-3">
        <li><span aria-hidden="true">✓</span> hijau: {{ $f(Persentase::AMBANG_HIJAU, 0) }}% target atau lebih</li>
        <li><span aria-hidden="true">!</span> kuning: {{ $f(Persentase::AMBANG_KUNING, 0) }}% sampai di bawah {{ $f(Persentase::AMBANG_HIJAU, 0) }}%</li>
        <li><span aria-hidden="true">✕</span> merah: di bawah {{ $f(Persentase::AMBANG_KUNING, 0) }}%</li>
        <li>&mdash; belum diuji pada sesi itu</li>
    </ul>

    <p class="sp-bantuan mt-2" data-info="Batas warna">
        Batas {{ $f(Persentase::AMBANG_HIJAU, 0) }}% dan
        {{ $f(Persentase::AMBANG_KUNING, 0) }}% belum berujukan: keduanya angka kerja.
    </p>

    @if ($rapor['tanpa_acuan'] !== [])
        {{--
            Disebut namanya, bukan dibuat jadi baris berisi tanda hubung: baris
            kosong sepanjang tabel terbaca sebagai "atletnya belum diuji",
            padahal acuannya yang belum ada.
        --}}
        <p class="sp-bantuan mt-2" data-info="{{ count($rapor['tanpa_acuan']) }} item tanpa benchmark">
            {{ count($rapor['tanpa_acuan']) }} item belum punya target, jadi belum bisa dipersenkan dan
            tidak jadi baris di tabel ini.
            <span class="sp-redup">{{ implode(', ', $rapor['tanpa_acuan']) }}.</span>
            Nilainya tetap ada di bagian Hasil tes di bawah.
        </p>
    @endif
@endif
