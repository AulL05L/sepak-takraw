@extends('layouts.app')

@section('title', 'Nilai per atlet · '.config('app.name'))

@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    // Warna tidak pernah sendirian: setiap sel membawa angka, simbol, dan kata.
    $simbol = ['hijau' => '✓', 'kuning' => '!', 'merah' => '✕'];

    $namaGender = ['L' => 'Putra', 'P' => 'Putri'];

    // Label sesi tanpa tanggal: "Tes 5 · 23 Nov 2026" menjadi "Tes 5".
    $namaSesi = fn (array $s): string => explode(' · ', $s['label'])[0];
@endphp

@section('content')
    @php
        $ambangH = $f($ambangHijau, 0);
        $ambangK = $f($ambangKuning, 0);
        $rerata = $kartu['rerata_tim'];

        // Tanda di kolom "Tes di bawah ambang": separuh atau lebih merah ◆,
        // seperempat atau lebih ▲. Simbolnya selalu berpasangan dengan angka.
        $tingkatMerah = function (int $merah, int $n): string {
            if ($n === 0 || $merah === 0) {
                return '';
            }

            return match (true) {
                $merah / $n >= 0.5 => 'banyak',
                $merah / $n >= 0.25 => 'sebagian',
                default => '',
            };
        };

        $jumlahTesAtlet = collect($baris)->mapWithKeys(fn ($b) => [$b['atlet']->id => $b['jumlah_persen']]);

        // Skala bar rerata: 0 sampai 110%, supaya garis 75% dan 90% punya ruang dan 100%+ tetap terlihat.
        $skala = 110;
    @endphp

    <div class="sp-kicker">Tes fisik &middot; @include('partials.pilih-cabor-judul')</div>
    <h1 class="sp-judul mt-1">Nilai per atlet</h1>


    <p class="sp-bantuan sp-bantuan-lebar mt-4">
        Seberapa dekat tiap atlet dengan target pada satu sesi tes. Persen lebih tinggi selalu lebih baik.
        Untuk tes yang diukur dengan waktu lari, lebih cepat memberi persen lebih tinggi.
    </p>

    {{--
        Cara membaca tiga kartu ringkas. Paragraf sp-bantuan berturut-turut di
        bawah judul masuk ke pop-up ⓘ yang sama (lihat sepakSiapkanPopover di
        app.js), jadi keterangan yang sama untuk tiap sesi tidak ikut memenuhi
        kartunya. Angka yang berubah tiap sesi tetap tercetak di kartu.
    --}}
    <p class="sp-bantuan sp-bantuan-lebar">
        <strong>Rata-rata tim:</strong> dua garis putih pada bar menandai {{ $ambangK }}% dan {{ $ambangH }}%.
        <strong>Di atas target:</strong> atlet dengan rata-rata 100% atau lebih dari target.
        <strong>Perlu dicek:</strong> diurutkan dari yang paling banyak di bawah {{ $ambangK }}%.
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
            Menampilkan {{ $namaSesi($sesiAktif) }} dari {{ count($konteks->sesiTersedia) }}
            &middot; {{ $konteks->teksCacahAtlet($kartu['jumlah_baris']) }}
            &middot; {{ $mentah ? count($mentah['baris']) : $kartu['jumlah_atlet'] }} punya data tes
        </p>

        @if ($mentah)
            <p class="sp-pesan mt-4">
                {{ App\Support\Cabor\Cabor::namaAktif() }} belum punya target, jadi yang tampil hasil aslinya, tanpa persen dan warna.
                Begitu targetnya ada, tabel ini berubah menjadi persen dari target.
            </p>
            <div class="sp-grid-kartu-tim mt-4">
                <section class="sp-kartu-ringkas"><span class="sp-kartu-ringkas-label">Ikut tes</span>
                    <strong class="sp-kartu-ringkas-nilai">{{ count($mentah['baris']) }} dari {{ $kartu['jumlah_baris'] }} atlet</strong></section>
                @if ($mentah['dibandingkan'])
                    <section class="sp-kartu-ringkas"><span class="sp-kartu-ringkas-label">Membaik</span>
                        <strong class="sp-kartu-ringkas-nilai sp-teks-hijau">▲ {{ $mentah['membaik'] }} hasil</strong>
                        <p class="sp-kartu-ringkas-sub">Berubah 5% atau lebih dari {{ $namaSesi($sesiLalu) }}.</p></section>
                    <section class="sp-kartu-ringkas"><span class="sp-kartu-ringkas-label">Menurun</span>
                        <strong class="sp-kartu-ringkas-nilai">▼ {{ $mentah['menurun'] }} hasil</strong>
                        <p class="sp-kartu-ringkas-sub">Berubah 5% atau lebih dari {{ $namaSesi($sesiLalu) }}.</p></section>
                @endif
            </div>
            <section class="sp-kartu sp-gulung sp-gulung-tinggi mt-5" aria-label="Hasil tes semua atlet">
                @include('partials.hasil-mentah', ['atlet' => array_map(fn ($b) => ['id' => $b['atlet']->id, 'nama' => $b['atlet']->label, 'tautan' => route('athletes.detail', $b['atlet'])], $baris)])
            </section>
            <p class="sp-redup mt-3" data-bantuan-tetap>Angka tebal berlatar = terbaik di tim pada tes itu. ▲ membaik, ▼ menurun 5% atau lebih dari tes sebelumnya.</p>
        @else
        <div class="sp-grid-kartu-tim mt-4">
            <section class="sp-kartu-ringkas" aria-labelledby="kartu-rerata">
                <span id="kartu-rerata" class="sp-kartu-ringkas-label">Rata-rata tim</span>
                @if ($rerata !== null)
                    <strong class="sp-kartu-ringkas-nilai">{{ $f($rerata, 1) }}%</strong>
                    <div class="sp-bar-ambang" aria-hidden="true">
                        <span class="sp-bar-ambang-isi" style="width: {{ min(100, round($rerata / $skala * 100, 1)) }}%"></span>
                        <span class="sp-bar-ambang-garis" style="left: {{ round($ambangKuning / $skala * 100, 1) }}%"></span>
                        <span class="sp-bar-ambang-garis" style="left: {{ round($ambangHijau / $skala * 100, 1) }}%"></span>
                    </div>
                    @if ($sesiLalu !== null)
                        <p class="sp-kartu-ringkas-teks">
                            Dibanding {{ $namaSesi($sesiLalu) }}:
                            @if ($rerataLalu === null)
                                belum ada data pembanding
                            @else
                                @php $beda = round($rerata - $rerataLalu, 1); @endphp
                                <strong>{{ $beda > 0 ? '▲ +' : ($beda < 0 ? '▼ −' : '') }}{{ $f(abs($beda), 1) }} poin</strong>
                            @endif
                        </p>
                    @endif
                    <p class="sp-kartu-ringkas-sub">
                        Dihitung dari {{ $kartu['jumlah_atlet'] }} atlet.
                        @if ($kartu['jumlah_baris'] > $kartu['jumlah_atlet'])
                            {{ $kartu['jumlah_baris'] - $kartu['jumlah_atlet'] }} atlet belum punya data.
                        @endif
                    </p>
                @else
                    <strong class="sp-kartu-ringkas-nilai">belum ada data</strong>
                @endif
            </section>

            <section class="sp-kartu-ringkas" aria-labelledby="kartu-di-atas">
                <span id="kartu-di-atas" class="sp-kartu-ringkas-label">Di atas target</span>
                @if ($rerata !== null)
                    <strong class="sp-kartu-ringkas-nilai">{{ $kartu['di_atas'] }} dari {{ $kartu['jumlah_atlet'] }} atlet</strong>
                    <div class="sp-bar-ambang" aria-hidden="true">
                        <span class="sp-bar-ambang-isi" data-warna="hijau"
                              style="width: {{ round($kartu['di_atas'] / max(1, $kartu['jumlah_atlet']) * 100, 1) }}%"></span>
                    </div>
                @else
                    <strong class="sp-kartu-ringkas-nilai">belum ada data</strong>
                @endif
            </section>

            <section class="sp-kartu-ringkas" aria-labelledby="kartu-perlu-dicek">
                <span id="kartu-perlu-dicek" class="sp-kartu-ringkas-label">Perlu dicek</span>
                @if ($rerata === null)
                    <strong class="sp-kartu-ringkas-nilai">belum ada data</strong>
                @elseif ($kartu['teratas'] === [])
                    <strong class="sp-kartu-ringkas-nilai">Tidak ada tes di bawah {{ $ambangK }}%</strong>
                @else
                    {{-- Peringkat menurut banyaknya tes di bawah ambang; seri ikut tampil, paling banyak lima nama supaya kartunya tetap pendek. --}}
                    <ol class="sp-daftar-cek">
                        @foreach (array_slice($kartu['teratas'], 0, 5) as $t)
                            <li>
                                <a href="{{ route('athletes.detail', $t['atlet']) }}" data-buka-rinci="atlet-{{ $t['atlet']->id }}" aria-haspopup="dialog">{{ $t['atlet']->label }}</a>
                                <span class="sp-pil-merah">◆ {{ $t['merah'] }} dari {{ $jumlahTesAtlet[$t['atlet']->id] ?? 0 }} tes di bawah {{ $ambangK }}%</span>
                            </li>
                        @endforeach
                    </ol>
                    @if (count($kartu['teratas']) > 5)
                        <p class="sp-kartu-ringkas-sub">dan {{ count($kartu['teratas']) - 5 }} atlet lain dengan jumlah yang sama.</p>
                    @endif
                    <p class="sp-kartu-ringkas-sub">
                        {{ $kartu['sel_merah'] }} dari {{ $kartu['nilai_terisi'] }} hasil tes tim di bawah {{ $ambangK }}%.
                    </p>
                @endif
            </section>
        </div>

        <ul class="sp-legenda-pil mt-4">
            <li data-warna="hijau"><span aria-hidden="true">✓</span> {{ $ambangH }}% atau lebih: sudah baik</li>
            <li data-warna="kuning"><span aria-hidden="true">!</span> {{ $ambangK }}-{{ $ambangH }}%: perlu dipantau</li>
            <li data-warna="merah"><span aria-hidden="true">✕</span> di bawah {{ $ambangK }}%: perlu dikejar</li>
            <li class="sp-legenda-pil-catatan"><span aria-hidden="true">ⓘ</span> Batas masih sementara untuk uji coba (demo).</li>
        </ul>

        <div data-saring-wilayah>
            {{--
                Penyaring dan pengurut ini bekerja atas baris yang SUDAH dimuat,
                di peramban. Berbeda dari penyaring sesi, posisi, dan gender di
                atas, yang mengubah data yang diambil server.
            --}}
            @if ($baris !== [])
                <div class="sp-alat-tabel mt-5">
                    {{-- Penyaring tanpa satu baris pun yang cocok tidak berguna, jadi tidak dibuat. --}}
                    @if (($kartu['bermerah'] ?? 0) > 0)
                    <div class="sp-segmen" role="group" aria-label="Saring baris atlet">
                        <button type="button" class="sp-segmen-item" data-saring-reset aria-pressed="true">
                            Semua atlet <span class="sp-redup">{{ count($baris) }}</span>
                        </button>
                        <button type="button" class="sp-segmen-item" data-saring="tanda" data-nilai="merah" aria-pressed="false"
                                title="Atlet yang punya minimal satu tes di bawah {{ $ambangK }}% dari target">
                            <span aria-hidden="true">✕</span> Perlu dikejar <span class="sp-redup">{{ $kartu['bermerah'] }}</span>
                        </button>
                    </div>
                    @endif

                    <div class="sp-penyaring-isian">
                        <label for="urut-ringkasan" class="sp-label-isian">Urutkan</label>
                        <select id="urut-ringkasan" data-urut-tabel>
                            <option value="kode">Kode atlet</option>
                            <option value="merah" data-arah="turun">Tes di bawah {{ $ambangK }}% (terbanyak)</option>
                            <option value="rerata">Rata-rata (terendah dulu)</option>
                        </select>
                    </div>
                </div>
                <p class="sp-saring-hitung" data-saring-hitung role="status" aria-live="polite"></p>
            @endif

            @if ($kartu['jumlah_atlet'] > 0)
                <p class="sp-redup mt-3" data-bantuan-tetap>Tekan nama atlet untuk melihat grafik tiap tesnya.</p>
            @endif

            @if ($baris === [])
                <p class="sp-pesan mt-6">Tidak ada atlet yang cocok dengan penyaring ini.</p>
            @else
                <section class="sp-kartu sp-gulung sp-gulung-tinggi mt-3" aria-label="Nilai semua atlet terhadap target">
                    <table class="sp-heatmap" data-saring-tabel="atlet"
                           data-saring-teks-semua="Menampilkan semua {total} atlet."
                           data-saring-teks="{tampil} dari {total} atlet punya tes yang perlu dikejar (di bawah {{ $ambangK }}% dari target).">
                        <thead>
                            <tr>
                                <th scope="col" rowspan="3" class="sp-heatmap-atlet">Atlet</th>
                                <th scope="col" rowspan="3" class="sp-heatmap-cacah">Tes di bawah {{ $ambangK }}%</th>
                                <th scope="col" rowspan="3" class="sp-heatmap-bmi">BMI <span class="sp-heatmap-catatan">(info, tidak dinilai)</span></th>
                                @foreach ($grup['biomotor'] as $g)
                                    <th scope="colgroup" colspan="{{ $g['lebar'] }}" class="sp-heatmap-grup" data-kategori="{{ $g['kategori'] }}" data-awal>{{ $g['nama'] }}</th>
                                @endforeach
                            </tr>
                            <tr>
                                @foreach ($grup['item'] as $g)
                                    <th scope="col" @if ($g['lebar'] > 1) colspan="{{ $g['lebar'] }}" @else rowspan="2" @endif data-kategori="{{ $g['kategori'] }}" @if ($g['awal']) data-awal @endif>{{ $g['nama'] }}</th>
                                @endforeach
                            </tr>
                            <tr>
                                @foreach ($kolom as $k)
                                    @if ($k['sisi'] !== '')
                                        <th scope="col" data-kategori="{{ $k['kategori'] }}" @if ($k['awal']) data-awal @endif>{{ $k['sisi_label'] }}</th>
                                    @endif
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($baris as $b)
                                @php
                                    $atlet = $b['atlet'];
                                    $tingkat = $tingkatMerah($b['jumlah_merah'], $b['jumlah_persen']);
                                @endphp
                                <tr data-tanda="{{ implode('|', $b['tanda']) }}"
                                    data-urut-kode="{{ $atlet->code }}"
                                    data-urut-merah="{{ $b['jumlah_persen'] === 0 ? -1 : $b['jumlah_merah'] }}"
                                    data-urut-rerata="{{ $b['rerata'] === null ? 9999 : round($b['rerata'], 2) }}">
                                    <th scope="row" class="sp-heatmap-atlet">
                                        <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode" @isset($b['rinci']) data-buka-rinci="atlet-{{ $atlet->id }}" aria-haspopup="dialog" @endisset>{{ $atlet->label }}</a>
                                        <span class="sp-heatmap-meta">
                                            {{ $atlet->position ? ucfirst($atlet->position).' · ' : (App\Support\Cabor\Cabor::posisi($atlet->sport) === [] ? '' : 'posisi kosong · ') }}{{ $namaGender[$atlet->gender] ?? 'gender kosong' }}
                                        </span>
                                        @unless ($b['diuji'])
                                            <span class="sp-lencana">belum diuji</span>
                                        @endunless
                                    </th>

                                    <td class="sp-heatmap-cacah" data-tingkat="{{ $tingkat }}" data-nama="Tes di bawah {{ $ambangK }}%">
                                        <span>
                                        @if ($b['jumlah_persen'] === 0)
                                            —
                                        @else
                                            @if ($tingkat === 'banyak')
                                                <span aria-hidden="true">◆</span>
                                            @elseif ($tingkat === 'sebagian')
                                                <span aria-hidden="true">▲</span>
                                            @endif
                                            {{ $b['jumlah_merah'] }} dari {{ $b['jumlah_persen'] }}
                                        @endif
                                        </span>
                                    </td>

                                    @php $bmi = $b['bmi']; @endphp
                                    <td class="sp-heatmap-bmi" data-status="{{ $bmi['status'] }}" data-nama="BMI (info, tidak dinilai)">
                                        @if ($bmi['status'] === 'nilai')
                                            {{ $f($bmi['nilai'], 2) }}
                                            <span class="sr-only">{{ strtolower($bmi['kategori']) }}</span>
                                        @else
                                            —<span class="sr-only">belum diuji</span>
                                        @endif
                                    </td>

                                    @foreach ($kolom as $k)
                                        @php
                                            $sel = $b['sel'][$k['kunci']];
                                            $baca = match ($sel['status']) {
                                                'nilai' => $sel['warna'],
                                                'belum_diuji' => 'belum diuji',
                                                'tidak_berlaku' => 'bukan tes nomornya',
                                                'belum_ada_acuan' => 'belum ada acuan',
                                                'tidak_dihitung' => 'tidak dihitung',
                                            };
                                        @endphp
                                        <td class="sp-sel" data-warna="{{ $sel['warna'] }}" data-status="{{ $sel['status'] }}" data-kategori="{{ $k['kategori'] }}" @if ($k['awal']) data-awal @endif>
                                            <span class="sp-sel-nama">{{ $k['nama'] }}</span>
                                            <span class="sp-titik" aria-hidden="true"></span>
                                            <span class="sp-sel-nilai">
                                                @if ($sel['status'] === 'nilai')
                                                    <span aria-hidden="true">{{ $simbol[$sel['warna']] }}</span> {{ $f($sel['persen'], 1) }}%
                                                @elseif ($sel['status'] === 'belum_diuji')
                                                    —
                                                @elseif ($sel['status'] === 'tidak_berlaku')
                                                    bukan tesnya
                                                @elseif ($sel['status'] === 'belum_ada_acuan')
                                                    tanpa acuan
                                                @else
                                                    {{-- Target ada; nilainya yang tidak bisa dihitung (waktu nol pada item makin kecil makin baik). --}}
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

                {{-- Di luar tabel: <dialog> bukan isi tabel yang sah. --}}
                @foreach ($baris as $b)
                    @isset($b['rinci'])
                        @include('dasbor._rinci-atlet', ['b' => $b])
                    @endisset
                @endforeach

                <p class="sp-tabel-kosong" data-tabel-kosong hidden>Tidak ada atlet dengan tes di bawah {{ $ambangK }}%.</p>
            @endif
        </div>

        <details class="sp-penjelasan mt-6">
            <summary>Cara membaca tabel ini</summary>
            <ul class="sp-legenda mt-2">
                <li>— belum diuji; "tanpa acuan" berarti nilainya ada tetapi target belum ada.</li>
                <li>"tidak dihitung" berarti target ada tetapi nilainya tidak bisa dibandingkan, misalnya waktu 0 detik.</li>
                <li>BMI hanya informasi dan tidak masuk rata-rata maupun hitungan tes di bawah {{ $ambangK }}%.</li>
                <li>
                    Target putra dan putri dipisah. Atlet yang gendernya belum diisi hanya dinilai pada tes yang
                    target putra dan putrinya sama; nilai tes lainnya tidak masuk rata-ratanya.
                </li>
                <li>Item dua sisi (Kanan, Kiri) tidak dirata-rata; tiap sisi dihitung sebagai satu tes.</li>
                @if ($tanpaAcuan !== [])
                    <li>
                        {{ $tanpaAcuanSatuRm ? 'Kekuatan ('.count($tanpaAcuan).' item 1RM)' : count($tanpaAcuan).' tes' }} belum punya target, jadi tidak jadi kolom:
                        {{ implode(', ', $tanpaAcuan) }}.
                    </li>
                @endif
            </ul>
        </details>
        @endif
    @endif
@endsection
