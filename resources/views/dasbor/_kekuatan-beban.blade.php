{{--
    Kekuatan, mode beban latihan: berapa kg yang diangkat tiap atlet hari ini.
    Bagian dari dasbor.kekuatan; memakai variabel dan fungsi kecil dari sana.
--}}
@php
    $adaBilateral = collect($kolom)->contains(fn ($k) => $k['sisi'] !== '');

    // Baris dikelompokkan per gender supaya putra dan putri tidak bercampur
    // di satu daftar. Bila penyaring gender aktif, hanya ada satu kelompok.
    $perGender = collect($beban)->groupBy(fn ($b) => $b['atlet']->gender ?? '')
        ->sortKeysUsing(fn ($a, $b) => array_search($a, ['L', 'P', '']) <=> array_search($b, ['L', 'P', '']));
    $jumlahKolom = count($kolom) + 1 + ($adaBilateral ? 1 : 0);
@endphp

<section class="mt-6" aria-labelledby="judul-beban" data-saring-wilayah>
    @if ($tandaHitung['lengkap'] > 0 && $tandaHitung['ada-kosong'] > 0)
        <div class="sp-segmen" role="group" aria-label="Saring baris atlet">
            <button type="button" class="sp-segmen-item" data-saring-reset aria-pressed="true">
                Semua <span class="sp-redup">{{ count($beban) }}</span>
            </button>
            <button type="button" class="sp-segmen-item" data-saring="tanda" data-nilai="lengkap" aria-pressed="false">
                Lengkap <span class="sp-redup">{{ $tandaHitung['lengkap'] }}</span>
            </button>
            <button type="button" class="sp-segmen-item" data-saring="tanda" data-nilai="ada-kosong" aria-pressed="false">
                Ada tes kosong <span class="sp-redup">{{ $tandaHitung['ada-kosong'] }}</span>
            </button>
        </div>
        <p class="sp-saring-hitung" data-saring-hitung role="status" aria-live="polite"></p>
    @endif

    <h2 id="judul-beban" class="sp-hari-subjudul mt-5">Beban latihan pada {{ $persen }}% 1RM (kg)</h2>
    <p class="sp-hari-bantuan">
        Beban = 1RM × {{ $persen }}%,
        @if ($bulat > 0)
            dibulatkan ke kelipatan {{ $teksBulat($bulat) }} terdekat.
        @else
            satu desimal, tanpa pembulatan ke kelipatan piringan.
        @endif
        Tanda "—" berarti atlet belum dites pada gerakan itu, bukan beban nol.
        @if ($adaBilateral)
            Selisih kanan-kiri {{ $ambangAsimetri }}% atau lebih ditandai ▲ (ambang sementara).
        @endif
    </p>

    <div class="sp-kartu sp-gulung sp-gulung-tinggi">
        <table class="sp-beban" data-saring-tabel="atlet">
            <caption class="sr-only">Beban latihan pada {{ $persen }}% dari 1RM, satu baris per atlet, dalam kilogram</caption>
            <thead>
                <tr>
                    <th scope="col" class="sp-beban-atlet">Atlet</th>
                    @foreach ($kolom as $k)
                        <th scope="col" @class(['sp-beban-pisah' => $k['sisi'] === 'kanan' || ($loop->index > 0 && $kolom[$loop->index - 1]['sisi'] === 'kiri')])>{{ $judulKolom($k) }}</th>
                    @endforeach
                    @if ($adaBilateral)
                        <th scope="col" class="sp-beban-asimetri">Selisih kanan-kiri <span class="sp-heatmap-catatan">(leg extension)</span></th>
                    @endif
                </tr>
            </thead>
            @foreach ($perGender as $g => $isi)
                <tbody>
                    @if ($perGender->count() > 1)
                        <tr class="sp-beban-kelompok" data-saring-abaikan>
                            <th scope="rowgroup" colspan="{{ $jumlahKolom }}">{{ $namaGender[$g] }}</th>
                        </tr>
                    @endif
                    @foreach ($isi as $b)
                        @php
                            $atlet = $b['atlet'];
                            $as = $b['asimetri'];
                            $tinggi = $as !== null && round($as['persen']) >= $ambangAsimetri;
                        @endphp
                        <tr data-tanda="{{ implode('|', $b['tanda']) }}">
                            <th scope="row" class="sp-beban-atlet">
                                <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode">{{ $atlet->code }}</a>
                                <span class="sp-heatmap-meta">
                                    {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }}
                                    · {{ $namaGender[$atlet->gender ?? ''] }}
                                </span>
                            </th>
                            @foreach ($kolom as $k)
                                @php $sel = $b['sel'][$k['kunci']]; @endphp
                                <td class="sp-beban-sel" @if ($sel['beban'] === null) data-kosong @endif
                                    @class(['sp-beban-pisah' => $k['sisi'] === 'kanan' || ($loop->index > 0 && $kolom[$loop->index - 1]['sisi'] === 'kiri')])>
                                    <span class="sp-beban-nama">{{ $judulKolom($k) }}</span>
                                    @if ($sel['beban'] === null)
                                        <span class="sp-beban-nilai">—</span>
                                        <span class="sp-beban-baca">belum diuji</span>
                                    @else
                                        <span class="sp-beban-nilai"><span class="sp-estimasi" title="Estimasi">≈</span> {{ $f($sel['beban'], 1) }}</span>
                                        <span class="sp-beban-baca">1RM {{ $f($sel['nilai'], 1) }} kg</span>
                                    @endif
                                </td>
                            @endforeach
                            @if ($adaBilateral)
                                <td class="sp-beban-asimetri" @if ($tinggi) data-tinggi @endif>
                                    <span class="sp-beban-nama">Selisih kanan-kiri</span>
                                    @if ($as === null)
                                        —
                                    @elseif ($tinggi)
                                        <span aria-hidden="true">▲</span> {{ $f($as['persen'], 0) }}% · {{ $as['lebih_kuat'] }} lebih kuat
                                    @else
                                        {{ $f($as['persen'], 0) }}%
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>

    <p class="sp-tabel-kosong" data-tabel-kosong hidden>Tidak ada atlet dengan penanda itu.</p>
</section>
