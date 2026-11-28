@extends('layouts.app')

@section('title', 'Ringkasan tim · '.config('app.name'))

@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    // Warna tidak pernah sendirian: setiap sel membawa angka, simbol, dan kata.
    $simbol = ['hijau' => '✓', 'kuning' => '!', 'merah' => '✕'];

    $namaGender = ['L' => 'Putra', 'P' => 'Putri'];

    // Chip penyaring baris. Hanya dibuat untuk penanda yang punya minimal satu
    // atlet: chip yang menyaring nol baris tidak berguna, dan "punya sel merah"
    // terpampang saat tidak ada satu pun sel merah cuma bikin orang mencari.
    $chip = array_filter([
        'merah' => ['label' => 'Punya sel merah', 'n' => $kartu['bermerah'] ?? 0],
        'di-atas' => ['label' => 'Di atas benchmark', 'n' => $kartu['di_atas'] ?? 0],
        'belum-diuji' => ['label' => 'Belum diuji', 'n' => $kartu['belum_diuji'] ?? 0],
    ], fn (array $c) => $c['n'] > 0);

    $ada = $kartu['jumlah_atlet'] > 0;
    $keadaanPerhatian = ! $ada ? 'pokok' : ($kartu['teratas'] !== [] ? 'perhatian' : 'aman');
@endphp

@section('content')
    <span class="sp-kicker">Dasbor tim</span>
    <h1 class="sp-judul mt-1">Ringkasan tim</h1>

    @include('dasbor._pindah-ringkasan')

    <p class="sp-bantuan">
        Seberapa dekat tiap atlet dengan benchmark pada satu sesi tes. Persen yang lebih besar selalu
        berarti lebih baik, termasuk Sprint 20 m dan T Test yang makin kecil makin baik: untuk dua item
        itu persennya dihitung benchmark dibagi nilai, berbeda dari Excel klien.
    </p>

    @if ($konteks->sesiTersedia === [])
        <p class="sp-pesan mt-6">Belum ada sesi tes.</p>
    @else
        @include('dasbor._penyaring', [
            'aksi' => 'dasbor.ringkasan-tim',
            'sesiTersedia' => $konteks->sesiTersedia,
            'sesiId' => $konteks->sesiId,
            'posisi' => $konteks->posisi,
            'gender' => $konteks->gender,
            'sembunyi' => [],
        ])

        <p class="sp-bantuan mt-3">
            Menampilkan {{ $sesiAktif['label'] }} (tes ke-{{ $sesiAktif['nomor'] }} dari {{ count($konteks->sesiTersedia) }}),
            {{ $konteks->teksCacahAtlet($kartu['jumlah_baris']) }}.
        </p>

        {{-- Tiga kartu angka. Penyebutnya atlet yang punya nilai, bukan jumlah baris (D-35), jadi kartunya menyebut angka itu. --}}
        <div class="sp-grid-kartu-tim mt-4">
            <section class="sp-kartu-angka" data-keadaan="pokok" aria-label="Rerata %Performance tim">
                <span class="sp-label">Rerata %Performance tim</span>
                @if ($ada)
                    <span class="sp-nilai">{{ $f($kartu['rerata_tim'], 1) }}%</span>
                @else
                    <span class="sp-nilai">belum ada data</span>
                @endif
                <span class="sp-sub">
                    {{ $kartu['jumlah_nilai'] }} nilai dari {{ $kartu['jumlah_item'] }} item{{ $ada ? ', '.$kartu['nilai_terisi'].' nilai terisi dari '.$kartu['jumlah_atlet'].' atlet' : '' }}
                </span>
                @if ($ada && $kartu['jumlah_atlet'] !== $kartu['jumlah_baris'])
                    <span class="sp-sub">
                        {{ $kartu['jumlah_baris'] - $kartu['jumlah_atlet'] }} atlet lain belum punya nilai dan tidak dihitung.
                    </span>
                @endif
            </section>

            <section class="sp-kartu-angka" data-keadaan="pokok" aria-label="Di atas benchmark">
                <span class="sp-label">Di atas benchmark</span>
                @if ($ada)
                    <span class="sp-nilai">{{ $kartu['di_atas'] }} dari {{ $kartu['jumlah_atlet'] }} atlet</span>
                    <span class="sp-sub">rerata %Performance atlet 100% atau lebih</span>
                @else
                    <span class="sp-nilai">belum ada data</span>
                @endif
            </section>

            <section class="sp-kartu-angka" data-keadaan="{{ $keadaanPerhatian }}" aria-label="Perlu perhatian">
                <span class="sp-label">Perlu perhatian</span>
                @if ($ada)
                    {{-- Peringkat menurut banyaknya sel merah; seri ikut tampil, jadi bisa lebih dari tiga. --}}
                    @if ($kartu['teratas'] === [])
                        <span class="sp-nilai">tidak ada sel merah</span>
                    @else
                        <ol class="sp-peringkat">
                            @foreach ($kartu['teratas'] as $t)
                                <li>
                                    <a href="{{ route('athletes.detail', $t['atlet']) }}">{{ $t['atlet']->code }}</a>
                                    {{ $t['merah'] }} sel merah
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    <span class="sp-sub">
                        {{ $kartu['sel_merah'] }} sel merah dari {{ $kartu['nilai_terisi'] }} sel yang punya nilai
                    </span>
                    <span class="sp-sub">atlet dengan sel merah terbanyak, bukan semua yang punya satu</span>
                @else
                    <span class="sp-nilai">belum ada data</span>
                @endif
            </section>
        </div>

        <p class="sp-bantuan mt-3">
            Ambang {{ $f($ambangHijau, 0) }}% dan {{ $f($ambangKuning, 0) }}% belum berujukan: keduanya angka kerja,
            belum bersumber pada rujukan. BMI tidak masuk ketiga kartu.
        </p>

        <div data-saring-wilayah>
        {{--
            Chip ini menyaring baris yang SUDAH dimuat, di peramban. Berbeda
            dari penyaring sesi, posisi, dan gender di atas, yang mengubah data
            yang diambil server dan karena itu tetap formulir GET yang bisa
            ditautkan.
        --}}
        @if ($baris !== [] && $chip !== [])
            <div class="sp-saring mt-4" role="group" aria-label="Saring baris atlet">
                @foreach ($chip as $kunci => $c)
                    <button type="button" class="sp-chip" data-saring="tanda" data-nilai="{{ $kunci }}"
                            aria-pressed="false">{{ $c['label'] }} <span class="sp-redup">{{ $c['n'] }}</span></button>
                @endforeach
            </div>
            <p class="sp-saring-hitung" data-saring-hitung role="status" aria-live="polite"></p>
        @endif

        @if ($baris === [])
            <p class="sp-pesan mt-6">Tidak ada atlet yang cocok dengan penyaring ini.</p>
        @else
            <section class="sp-kartu sp-gulung mt-6" aria-label="Heatmap benchmark per atlet">
                <table class="sp-heatmap" data-saring-tabel="atlet">
                    <thead>
                        <tr>
                            <th scope="col" rowspan="3" class="sp-heatmap-atlet">Atlet</th>
                            <th scope="col" rowspan="3">BMI</th>
                            @foreach ($grup['biomotor'] as $g)
                                <th scope="colgroup" colspan="{{ $g['lebar'] }}" class="sp-heatmap-grup">{{ $g['nama'] }}</th>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($grup['item'] as $g)
                                <th scope="col" @if ($g['lebar'] > 1) colspan="{{ $g['lebar'] }}" @else rowspan="2" @endif>{{ $g['nama'] }}</th>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($kolom as $k)
                                @if ($k['sisi'] !== '')
                                    <th scope="col">{{ $k['sisi_label'] }}</th>
                                @endif
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $b)
                            @php $atlet = $b['atlet']; @endphp
                            <tr data-tanda="{{ implode('|', $b['tanda']) }}">
                                <th scope="row" class="sp-heatmap-atlet">
                                    <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode">{{ $atlet->code }}</a>
                                    <span class="sp-heatmap-meta">
                                        {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }}
                                        · {{ $namaGender[$atlet->gender] ?? 'gender kosong' }}
                                    </span>
                                    @unless ($b['diuji'])
                                        <span class="sp-lencana">belum diuji</span>
                                    @endunless
                                </th>

                                @php
                                    $bmi = $b['bmi'];
                                    $bmiBaca = $bmi['status'] === 'nilai'
                                        ? strtolower($bmi['kategori']).', '.$bmi['warna']
                                        : 'belum diuji';
                                @endphp
                                <td class="sp-sel" data-warna="{{ $bmi['warna'] }}" data-status="{{ $bmi['status'] }}">
                                    <span class="sp-sel-nama">BMI</span>
                                    <span class="sp-titik" aria-hidden="true"></span>
                                    <span class="sp-sel-nilai">
                                        @if ($bmi['status'] === 'nilai')
                                            <span aria-hidden="true">{{ $simbol[$bmi['warna']] }}</span> {{ $f($bmi['nilai'], 2) }}
                                        @else
                                            —
                                        @endif
                                    </span>
                                    <span class="sp-sel-baca">{{ $bmiBaca }}</span>
                                </td>

                                @foreach ($kolom as $k)
                                    @php
                                        $sel = $b['sel'][$k['kunci']];
                                        $baca = match ($sel['status']) {
                                            'nilai' => $sel['warna'],
                                            'belum_diuji' => 'belum diuji',
                                            'belum_ada_acuan' => 'belum ada acuan',
                                            'tidak_dihitung' => 'tidak dihitung',
                                        };
                                    @endphp
                                    <td class="sp-sel" data-warna="{{ $sel['warna'] }}" data-status="{{ $sel['status'] }}">
                                        <span class="sp-sel-nama">{{ $k['nama'] }}</span>
                                        <span class="sp-titik" aria-hidden="true"></span>
                                        <span class="sp-sel-nilai">
                                            @if ($sel['status'] === 'nilai')
                                                <span aria-hidden="true">{{ $simbol[$sel['warna']] }}</span> {{ $f($sel['persen'], 1) }}%
                                            @elseif ($sel['status'] === 'belum_diuji')
                                                —
                                            @elseif ($sel['status'] === 'belum_ada_acuan')
                                                tanpa acuan
                                            @else
                                                {{-- Benchmark ada; nilainya yang tidak bisa dihitung (waktu nol pada item makin kecil makin baik). --}}
                                                tidak dihitung
                                            @endif
                                        </span>
                                        <span class="sp-sel-baca">{{ $baca }}</span>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <p class="sp-tabel-kosong" data-tabel-kosong hidden>Tidak ada atlet dengan penanda itu.</p>
        @endif
        </div>

        <ul class="sp-legenda mt-4">
            <li><span aria-hidden="true">✓</span> hijau: {{ $f($ambangHijau, 0) }}% benchmark atau lebih</li>
            <li><span aria-hidden="true">!</span> kuning: {{ $f($ambangKuning, 0) }}% sampai di bawah {{ $f($ambangHijau, 0) }}%</li>
            <li><span aria-hidden="true">✕</span> merah: di bawah {{ $f($ambangKuning, 0) }}%</li>
            <li>BMI: hijau bila kategorinya NORMAL seperti di layar antropometri, merah bila RENDAH atau TINGGI</li>
            <li>— belum diuji; "tanpa acuan" berarti nilainya ada tetapi benchmark-nya belum ada</li>
            <li>"tidak dihitung" berarti benchmark-nya ada tetapi nilainya tidak bisa dibandingkan, misalnya waktu 0 detik</li>
        </ul>

        <p class="sp-bantuan mt-3">
            Ambang {{ $f($ambangHijau, 0) }}% dan {{ $f($ambangKuning, 0) }}% belum berujukan.
            Acuan tidak dipisah putra dan putri: satu angka dipakai untuk keduanya, kecuali T Test yang punya
            acuan sendiri. Atlet tanpa gender tidak punya acuan T Test dan nilai itu tidak masuk reratanya.
            Item dua sisi (Kanan, Kiri) tidak dirata-rata, dan tiap sisi dihitung sebagai satu nilai.
        </p>

        @if ($tanpaAcuan !== [])
            <p class="sp-bantuan mt-2">
                Kekuatan ({{ count($tanpaAcuan) }} item 1RM): belum ada acuan, jadi tidak jadi kolom.
                <span class="sp-redup">{{ implode(', ', $tanpaAcuan) }}.</span>
            </p>
        @endif
    @endif
@endsection
