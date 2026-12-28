{{--
    Kekuatan, kalkulator beban per gerakan: satu gerakan, kolom 95% sampai 50%
    dari 1RM, sama dengan tabel kalkulator di kolom Y-AK sheet "1 RM" Excel.
    Bagian dari dasbor.kekuatan; memakai variabel dan fungsi kecil dari sana.
--}}
@php
    $k = $kalkulator;
    // Pembulatan ke kelipatan piringan hanya bila dipilih; tanpa itu satu desimal saat tampil.
    $hitung = fn (float $rm, int $p) => $bulat > 0 ? round($rm * $p / 100 / $bulat) * $bulat : $rm * $p / 100;

    // Arah pembulatan per sel, untuk warnanya: naik, turun, atau tepat di kelipatan.
    // Dibandingkan pada satu desimal, presisi yang memang tampil tanpa pembulatan.
    $arah = function (float $rm, int $p) use ($bulat, $hitung): string {
        if ($bulat <= 0) {
            return '';
        }
        $asli = round($rm * $p / 100, 1);
        $jadi = round($hitung($rm, $p), 1);

        return $jadi > $asli ? 'naik' : ($jadi < $asli ? 'turun' : 'tepat');
    };
    [$dites, $belum] = collect($beban)->partition(fn ($b) => $b['sel'][$k['kunci']]['nilai'] !== null);
    $perGender = $dites->groupBy(fn ($b) => $b['atlet']->gender ?? '')
        ->sortKeysUsing(fn ($a, $b) => array_search($a, ['L', 'P', '']) <=> array_search($b, ['L', 'P', '']));

    // Zona intensitas, dipakai untuk kepala kolom dan warna sel (satu hue, makin berat makin pekat).
    $zona = fn (int $p) => $p >= 85 ? 'berat' : ($p >= 70 ? 'sedang' : 'ringan');
    $namaZona = ['berat' => 'Berat', 'sedang' => 'Sedang', 'ringan' => 'Ringan'];
    $kelompokZona = collect($daftarPersen)->groupBy($zona);

    // Statistik 1RM gerakan ini per kelompok gender, untuk warna dan bar kolom 1RM.
    $statistik = $perGender->map(function ($isi) use ($k) {
        $nilai = $isi->mapWithKeys(fn ($b) => [$b['atlet']->code => $b['sel'][$k['kunci']]['nilai']])
            ->filter(fn ($v) => $v !== null);

        return $nilai->isEmpty() ? null : [
            'min' => $nilai->min(), 'maks' => $nilai->max(), 'rerata' => $nilai->avg(),
            'n' => $nilai->count(), 'teratas' => $nilai->sortDesc()->keys()->first(),
        ];
    });
    $pekat = fn (float $v, array $st) => $st['maks'] > $st['min'] ? ($v - $st['min']) / ($st['maks'] - $st['min']) : 1;
    $gSorot = $perGender->keys()->first();
    $namaAtlet = $dites->mapWithKeys(fn ($b) => [$b['atlet']->code => $b['atlet']->label]);
    $sorot = $statistik[$gSorot] ?? null;
@endphp

<section class="mt-6" aria-labelledby="judul-kalkulator">
    <div class="sp-alat-tabel">
        <div>
            <h2 id="judul-kalkulator" class="sp-hari-subjudul">Kalkulator beban: {{ $k['nama'] }} (kg)</h2>
            <p class="sp-hari-bantuan">
                Beban = 1RM × persen,
                {{ $bulat > 0 ? 'dibulatkan ke kelipatan '.$teksBulat($bulat).' terdekat' : 'satu desimal' }}.
                Sama dengan tabel kalkulator 95% sampai 50% di Excel.
            </p>
            @if ($bulat > 0)
                <ul class="sp-legenda-pil sp-legenda-bulat mt-2" aria-label="Arti panah pembulatan">
                    <li data-bulat="naik"><span aria-hidden="true">↑</span> dibulatkan naik</li>
                    <li data-bulat="turun"><span aria-hidden="true">↓</span> dibulatkan turun</li>
                    <li data-bulat="tepat"><span aria-hidden="true">=</span> sudah tepat kelipatan {{ $teksBulat($bulat) }}</li>
                    <li class="sp-legenda-pil-catatan">Arahkan kursor ke sel untuk melihat angka sebelum dibulatkan.</li>
                </ul>
            @endif
        </div>
        <form method="get" action="{{ route('dasbor.kekuatan') }}" class="sp-penyaring-isian ml-auto" data-kirim-otomatis>
            @foreach (collect(request()->query())->except(['gerakan', 'tampilkan'])->all() as $nama => $nilai)
                @if (is_string($nilai))
                    <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
                @endif
            @endforeach
            <input type="hidden" name="tampilkan" value="kalkulator">
            <label for="kalkulator-gerakan" class="sp-label-isian">Gerakan</label>
            <select id="kalkulator-gerakan" name="gerakan">
                @foreach ($kolom as $pilihan)
                    <option value="{{ $pilihan['kunci'] }}" @selected($pilihan['kunci'] === $k['kunci'])>{{ $judulKolom($pilihan) }}</option>
                @endforeach
            </select>
            <button type="submit" class="sp-tombol sp-tombol-utama sp-penyaring-kirim mt-2">Tampilkan</button>
        </form>
    </div>

    @if ($sorot !== null)
        <ul class="sp-sorot-gerakan sp-sorot-kalkulator mt-3">
            <li class="sp-sorot-kartu">
                <span class="sp-sorot-nama">Tertinggi{{ $perGender->count() > 1 ? ' · '.mb_strtolower($namaGender[$gSorot]) : '' }}</span>
                <span class="sp-sorot-atas"><span class="sp-sorot-kode" title="{{ $namaAtlet[$sorot['teratas']] }}">{{ $namaAtlet[$sorot['teratas']] }}</span>
                    <strong>{{ $f($sorot['maks'], 1) }}</strong> <span class="sp-redup">kg</span></span>
            </li>
            <li class="sp-sorot-kartu">
                <span class="sp-sorot-nama">Rata-rata 1RM</span>
                <span class="sp-sorot-atas"><strong>{{ $f($sorot['rerata'], 1) }}</strong> <span class="sp-redup">kg · {{ $sorot['n'] }} atlet</span></span>
                <span class="sp-sorot-bar" aria-hidden="true"><span style="width: {{ round($sorot['rerata'] / $sorot['maks'] * 100, 1) }}%"></span></span>
            </li>
            @foreach ($kelompokZona as $z => $persenZona)
                <li class="sp-sorot-kartu" data-zona="{{ $z }}">
                    <span class="sp-sorot-nama">Zona {{ mb_strtolower($namaZona[$z]) }} · {{ $persenZona->first() }}-{{ $persenZona->last() }}%</span>
                    <span class="sp-sorot-atas"><strong>{{ $f($hitung($sorot['rerata'], $persenZona->last()), 1) }}-{{ $f($hitung($sorot['rerata'], $persenZona->first()), 1) }}</strong>
                        <span class="sp-redup">kg rata-rata</span></span>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($dites->isEmpty())
        <p class="sp-pesan mt-6">Belum ada hasil {{ $k['nama'] }} di sesi ini.</p>
    @else
    <div class="sp-legenda-skala mt-3" aria-hidden="true">
        <span>ringan</span>
        <span class="sp-legenda-skala-gradien"></span>
        <span>berat</span>
        <span class="sp-redup">· warna sel = zona intensitas · kolom 1RM: makin pekat makin kuat · ▲ tertinggi</span>
    </div>

    <div class="sp-kartu sp-gulung sp-gulung-tinggi mt-2">
        <table class="sp-beban sp-kalkulator">
            <caption class="sr-only">Beban {{ $k['nama'] }} pada 95% sampai 50% dari 1RM, per atlet, dalam kilogram</caption>
            <thead>
                <tr class="sp-kalkulator-zona">
                    <th scope="col" rowspan="2" class="sp-beban-atlet">Atlet</th>
                    <th scope="col" rowspan="2" class="sp-kalkulator-rm">1RM</th>
                    @foreach ($kelompokZona as $z => $persenZona)
                        <th scope="colgroup" colspan="{{ $persenZona->count() }}" data-zona="{{ $z }}">{{ $namaZona[$z] }}</th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($daftarPersen as $p)
                        <th scope="col" data-zona="{{ $zona($p) }}">{{ $p }}%</th>
                    @endforeach
                </tr>
            </thead>
            @foreach ($perGender as $g => $isi)
                <tbody>
                    @if ($perGender->count() > 1)
                        <tr class="sp-beban-kelompok">
                            <th scope="rowgroup" colspan="{{ count($daftarPersen) + 2 }}">{{ $namaGender[$g] }}</th>
                        </tr>
                    @endif
                    @foreach ($isi as $b)
                        @php
                            $atlet = $b['atlet'];
                            $rm = $b['sel'][$k['kunci']]['nilai'];
                        @endphp
                        <tr>
                            <th scope="row" class="sp-beban-atlet">
                                <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode">{{ $atlet->label }}</a>
                                <span class="sp-heatmap-meta">
                                    {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }} · {{ $namaGender[$atlet->gender ?? ''] }}
                                </span>
                            </th>
                                @php
                                    $st = $statistik[$g] ?? null;
                                    $teratas = $st !== null && $st['teratas'] === $atlet->code;
                                @endphp
                                <td class="sp-beban-sel sp-kalkulator-rm" @if ($teratas) data-teratas @endif
                                    @if ($st !== null) style="--pekat: {{ round($pekat($rm, $st), 3) }}; --isi: {{ round($rm / $st['maks'] * 100, 1) }}%" @endif>
                                    <span class="sp-beban-nama">1RM</span>
                                    <span class="sp-beban-nilai">
                                        @if ($teratas)<span class="sp-1rm-teratas" aria-hidden="true">▲</span>@endif
                                        <span class="sp-estimasi" title="Estimasi">≈</span> {{ $f($rm, 1) }}
                                    </span>
                                    @if ($teratas)<span class="sp-beban-baca">tertinggi untuk gerakan ini</span>@endif
                                </td>
                                @foreach ($daftarPersen as $p)
                                    @php $a = $arah($rm, $p); @endphp
                                    <td class="sp-beban-sel" data-zona="{{ $zona($p) }}" @if ($a !== '') data-bulat="{{ $a }}" title="Sebelum dibulatkan: {{ $f($rm * $p / 100, 1) }} kg" @endif>
                                        <span class="sp-beban-nama">{{ $p }}%</span>
                                        <span class="sp-beban-nilai">
                                            @if ($a === 'naik')<span class="sp-bulat-panah" aria-hidden="true">↑</span>@elseif ($a === 'turun')<span class="sp-bulat-panah" aria-hidden="true">↓</span>@elseif ($a === 'tepat')<span class="sp-bulat-panah" aria-hidden="true">=</span>@endif
                                            {{ $f($hitung($rm, $p), 1) }}
                                        </span>
                                        @if ($a !== '')
                                            <span class="sp-beban-baca">
                                                {{ $a === 'tepat' ? 'tepat kelipatan' : 'dibulatkan '.$a.' dari '.$f($rm * $p / 100, 1).' kg' }}
                                            </span>
                                        @endif
                                    </td>
                                @endforeach
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
    @endif

    @include('dasbor._kekuatan-belum', ['sebutan' => $k['nama']])
</section>
