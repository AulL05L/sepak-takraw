{{--
    Kekuatan, tampilan 1RM: 1RM tiap atlet per gerakan, seperti kolom utama
    sheet "1 RM" Excel klien. Rumusnya sama: beban × (1 + 0,0333 × repetisi).
    Bagian dari dasbor.kekuatan; memakai variabel dan fungsi kecil dari sana.

    Lapisan visual di atas angka (angkanya tetap tertulis di setiap sel):
    - warna satu hue, makin pekat makin kuat DIBANDING ATLET LAIN DI GERAKAN
      YANG SAMA. Skala per kolom, karena squat ±120 kg dan leg curl ±45 kg
      tidak berbagi satu skala; putra dan putri diskalakan terpisah.
    - bar tipis di dasar sel, sebanding dengan nilai tertinggi kolom itu.
    - ▲ menandai yang tertinggi di kolom; warnanya tidak pernah sendirian.
--}}
@php
    [$dites, $belum] = collect($beban)->partition(fn ($b) => collect($b['sel'])->contains(fn ($s) => $s['nilai'] !== null));
    $perGender = $dites->groupBy(fn ($b) => $b['atlet']->gender ?? '')
        ->sortKeysUsing(fn ($a, $b) => array_search($a, ['L', 'P', '']) <=> array_search($b, ['L', 'P', '']));

    // Statistik per kelompok gender per kolom: min, maks, rerata, dan pemegang nilai tertinggi.
    $statistik = $perGender->map(function ($isi) use ($kolom) {
        $hasil = [];
        foreach ($kolom as $k) {
            $nilai = $isi->mapWithKeys(fn ($b) => [$b['atlet']->code => $b['sel'][$k['kunci']]['nilai']])
                ->filter(fn ($v) => $v !== null);
            $hasil[$k['kunci']] = $nilai->isEmpty() ? null : [
                'min' => $nilai->min(),
                'maks' => $nilai->max(),
                'rerata' => $nilai->avg(),
                'n' => $nilai->count(),
                'teratas' => $nilai->sortDesc()->keys()->first(),
            ];
        }

        return $hasil;
    });

    // Kepekatan 0..1 di dalam kolom; satu nilai saja dianggap pekat penuh.
    $pekat = function (?float $v, ?array $s): float {
        if ($v === null || $s === null) {
            return 0;
        }

        return $s['maks'] > $s['min'] ? ($v - $s['min']) / ($s['maks'] - $s['min']) : 1;
    };

    // Strip sorotan memakai kelompok pertama yang tampil (putra lebih dulu).
    $gSorot = $perGender->keys()->first();
    $namaAtlet = $dites->mapWithKeys(fn ($b) => [$b['atlet']->code => $b['atlet']->label]);
    $sorot = $statistik[$gSorot] ?? [];
@endphp

@if ($dites->isEmpty())
    <p class="sp-pesan mt-6">Belum ada hasil 1RM di sesi ini.</p>
@else
<section class="mt-6" aria-labelledby="judul-sorotan">
    <h2 id="judul-sorotan" class="sp-hari-subjudul">
        Sorotan per gerakan{{ $perGender->count() > 1 ? ', '.mb_strtolower($namaGender[$gSorot]) : '' }}
    </h2>
    <p class="sp-hari-bantuan">
        Tertinggi dan rata-rata tim tiap gerakan. Bar = rata-rata tim dibanding yang tertinggi.
        @if ($perGender->count() > 1)
            Kelompok lain ada di tabel di bawah; pilih "Putra atau putri" di atas untuk melihat sorotannya.
        @endif
    </p>

    <ul class="sp-sorot-gerakan">
        @foreach ($kolom as $k)
            @php $s = $sorot[$k['kunci']] ?? null; @endphp
            <li class="sp-sorot-kartu">
                <span class="sp-sorot-nama">{{ $judulKolom($k) }}</span>
                @if ($s === null)
                    <span class="sp-redup">belum ada data</span>
                @else
                    <span class="sp-sorot-atas">
                        <span class="sp-sorot-kode" title="{{ $namaAtlet[$s['teratas']] }}">{{ $namaAtlet[$s['teratas']] }}</span>
                        <strong>{{ $f($s['maks'], 1) }}</strong> <span class="sp-redup">kg</span>
                    </span>
                    <span class="sp-sorot-bar" aria-hidden="true">
                        <span style="width: {{ round($s['rerata'] / $s['maks'] * 100, 1) }}%"></span>
                    </span>
                    <span class="sp-sorot-rerata">rata-rata {{ $f($s['rerata'], 1) }} kg · {{ $s['n'] }} atlet</span>
                @endif
            </li>
        @endforeach
    </ul>
</section>

<section class="mt-8" aria-labelledby="judul-1rm">
    <h2 id="judul-1rm" class="sp-hari-subjudul">1RM per gerakan (kg)</h2>
    <p class="sp-hari-bantuan">
        1RM = beban × (1 + 0,0333 × repetisi), sama dengan rumus di Excel. Tanda "—" berarti atlet belum
        dites pada gerakan itu, bukan nol. Beban latihan per persen ada di tab Kalkulator beban.
    </p>

    <div class="sp-legenda-skala mt-2" aria-hidden="true">
        <span>lebih ringan</span>
        <span class="sp-legenda-skala-gradien"></span>
        <span>lebih berat</span>
        <span class="sp-redup">· dibanding atlet lain di gerakan yang sama · ▲ tertinggi di kolomnya</span>
    </div>

    <div class="sp-kartu sp-gulung sp-gulung-tinggi mt-2">
        <table class="sp-beban sp-1rm">
            <caption class="sr-only">1RM tiap atlet per gerakan, dalam kilogram</caption>
            <thead>
                <tr>
                    <th scope="col" class="sp-beban-atlet">Atlet</th>
                    @foreach ($kolom as $k)
                        <th scope="col">{{ $judulKolom($k) }}</th>
                    @endforeach
                </tr>
            </thead>
            @foreach ($perGender as $g => $isi)
                <tbody>
                    @if ($perGender->count() > 1)
                        <tr class="sp-beban-kelompok">
                            <th scope="rowgroup" colspan="{{ count($kolom) + 1 }}">{{ $namaGender[$g] }}</th>
                        </tr>
                    @endif
                    @foreach ($isi as $b)
                        @php $atlet = $b['atlet']; @endphp
                        <tr>
                            <th scope="row" class="sp-beban-atlet">
                                <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode">{{ $atlet->label }}</a>
                                <span class="sp-heatmap-meta">
                                    {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }} · {{ $namaGender[$atlet->gender ?? ''] }}
                                </span>
                            </th>
                            @foreach ($kolom as $k)
                                @php
                                    $v = $b['sel'][$k['kunci']]['nilai'];
                                    $s = $statistik[$g][$k['kunci']] ?? null;
                                    $teratas = $v !== null && $s !== null && $s['teratas'] === $atlet->code;
                                @endphp
                                <td class="sp-beban-sel" @if ($v === null) data-kosong @endif
                                    @if ($v !== null && $s !== null)
                                        style="--pekat: {{ round($pekat($v, $s), 3) }}; --isi: {{ round($v / $s['maks'] * 100, 1) }}%"
                                        title="{{ $judulKolom($k) }}: {{ $f($v, 1) }} kg · rata-rata kelompok {{ $f($s['rerata'], 1) }} kg · tertinggi {{ $f($s['maks'], 1) }} kg"
                                    @endif
                                    @if ($teratas) data-teratas @endif>
                                    <span class="sp-beban-nama">{{ $judulKolom($k) }}</span>
                                    @if ($v === null)
                                        <span class="sp-beban-nilai">—</span>
                                        <span class="sp-beban-baca">belum diuji</span>
                                    @else
                                        <span class="sp-beban-nilai">
                                            @if ($teratas)<span class="sp-1rm-teratas" aria-hidden="true">▲</span>@endif
                                            <span class="sp-estimasi" title="Estimasi">≈</span> {{ $f($v, 1) }}
                                        </span>
                                        @if ($teratas)
                                            <span class="sp-beban-baca">tertinggi di kolom ini</span>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
</section>
@endif

@include('dasbor._kekuatan-belum', ['sebutan' => '1RM'])
