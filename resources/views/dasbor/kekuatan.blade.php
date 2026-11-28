@extends('layouts.app')

@section('title', 'Kekuatan · '.config('app.name'))

@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    $namaGender = ['L' => 'Putra', 'P' => 'Putri'];
@endphp

@section('content')
    <span class="sp-kicker">Dasbor tim</span>
    <h1 class="sp-judul mt-1">Kekuatan</h1>
    <p class="sp-bantuan">
        Dua pertanyaan di ruang angkat: siapa yang kuat untuk berat badannya, dan berapa kilo yang harus
        diangkat tiap atlet hari ini.
    </p>

    {{-- D-27. Di atas tabel, bukan di bawah, dan tetap tampil: penguji harus membacanya sebelum angkanya. --}}
    <aside class="sp-pesan sp-pesan-ingat sp-keterangan mt-4" role="note" data-keterangan="satu-rm-turunan">
        <strong>Angka 1RM dari data historis belum tentu hasil pengukuran.</strong>
        Di berkas Excel klien, hanya satu atlet yang tercatat dengan beban dan repetisi sendiri. Baris atlet lain
        yang sudah diperiksa berisi angka atlet itu dikali 0,95, lalu 0,90, 0,85, dan seterusnya sampai 0,60.
        Sampai klien menjelaskan, angka 1RM selain milik atlet tersebut diperlakukan sebagai turunan persentase,
        bukan pengukuran. Peringkat di bawah hanya sekuat data yang dimuat.
    </aside>

    @if ($konteks->sesiTersedia === [])
        <p class="sp-pesan mt-6">Belum ada sesi tes.</p>
    @else
        {{-- Persen ikut sebagai isian tersembunyi: mengganti posisi tidak boleh diam-diam mengembalikan pilihan pelatih ke 70%. --}}
        @include('dasbor._penyaring', [
            'aksi' => 'dasbor.kekuatan',
            'sesiTersedia' => $konteks->sesiTersedia,
            'sesiId' => $konteks->sesiId,
            'posisi' => $konteks->posisi,
            'gender' => $konteks->gender,
            'sembunyi' => ['persen' => $persen],
        ])

        <p class="sp-bantuan mt-3">
            Menampilkan {{ $sesiAktif['label'] }} (tes ke-{{ $sesiAktif['nomor'] }} dari {{ count($konteks->sesiTersedia) }}),
            {{ $konteks->teksCacahAtlet(count($beban)) }}.
        </p>

        @if ($kolom === [])
            <p class="sp-pesan mt-6">Belum ada gerakan 1RM yang aktif.</p>
        @elseif ($beban === [])
            <p class="sp-pesan mt-6">Tidak ada atlet yang cocok dengan penyaring ini.</p>
        @else
            <section class="mt-6" aria-labelledby="judul-beban">
                <h2 id="judul-beban" class="sp-kepala-bagian">Beban latihan pada {{ $persen }}% dari 1RM</h2>

                {{-- Formulir GET: tanpa JavaScript, dan pilihannya bisa ditautkan. Sesi, posisi, dan gender ikut supaya tidak terlepas. --}}
                <form method="get" action="{{ route('dasbor.kekuatan') }}" class="sp-pemilih-persen">
                    <input type="hidden" name="sesi" value="{{ $konteks->sesiId }}">
                    @if ($konteks->posisi !== null)
                        <input type="hidden" name="posisi" value="{{ $konteks->posisi }}">
                    @endif
                    @if ($konteks->gender !== null)
                        <input type="hidden" name="gender" value="{{ $konteks->gender }}">
                    @endif
                    <div>
                        <label for="pilih-persen" class="sp-label-isian">Persen dari 1RM</label>
                        <select id="pilih-persen" name="persen">
                            @foreach ($daftarPersen as $p)
                                <option value="{{ $p }}" @selected($p === $persen)>{{ $p }}%</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="sp-tombol sp-tombol-utama">Tampilkan beban</button>
                </form>

                <p class="sp-bantuan mt-2">
                    Beban = 1RM × {{ $persen }}%, satu desimal, tidak dibulatkan ke kelipatan piringan: pembulatan
                    itu keputusan pelatih. Kotak "—" berarti atlet belum diuji pada gerakan itu, bukan beban nol.
                </p>

                @php
                    $chip = array_filter([
                        'ada-kosong' => ['label' => 'Ada kotak belum diuji', 'n' => $tandaHitung['ada-kosong']],
                        'lengkap' => ['label' => 'Lengkap', 'n' => $tandaHitung['lengkap']],
                    ], fn (array $c) => $c['n'] > 0);
                @endphp

                <div data-saring-wilayah>
                {{--
                    Chip ini menyaring baris yang sudah dimuat, di peramban.
                    Berbeda dari penyaring sesi, posisi, gender, dan pemilih
                    persen di atas, yang mengubah angka yang dihitung server
                    dan karena itu tetap formulir GET yang bisa ditautkan.
                --}}
                @if (count($chip) > 1)
                    <div class="sp-saring mt-3" role="group" aria-label="Saring baris atlet">
                        @foreach ($chip as $kunci => $c)
                            <button type="button" class="sp-chip" data-saring="tanda" data-nilai="{{ $kunci }}"
                                    aria-pressed="false">{{ $c['label'] }} <span class="sp-redup">{{ $c['n'] }}</span></button>
                        @endforeach
                    </div>
                    <p class="sp-saring-hitung" data-saring-hitung role="status" aria-live="polite"></p>
                @endif

                <div class="sp-kartu sp-gulung mt-3">
                    <table class="sp-beban" data-saring-tabel="atlet">
                        <caption class="sr-only">Beban latihan pada {{ $persen }}% dari 1RM, satu baris per atlet, dalam kilogram</caption>
                        <thead>
                            <tr>
                                <th scope="col" rowspan="2" class="sp-beban-atlet">Atlet</th>
                                @foreach ($grup as $g)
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
                            @foreach ($beban as $b)
                                @php $atlet = $b['atlet']; @endphp
                                <tr data-tanda="{{ implode('|', $b['tanda']) }}">
                                    <th scope="row" class="sp-beban-atlet">
                                        <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode">{{ $atlet->code }}</a>
                                        <span class="sp-heatmap-meta">
                                            {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }}
                                            · {{ $namaGender[$atlet->gender] ?? 'gender kosong' }}
                                        </span>
                                    </th>
                                    @foreach ($kolom as $k)
                                        @php $sel = $b['sel'][$k['kunci']]; @endphp
                                        <td class="sp-beban-sel" @if ($sel['beban'] === null) data-kosong @endif>
                                            <span class="sp-beban-nama">{{ $k['nama'] }}</span>
                                            @if ($sel['beban'] === null)
                                                <span class="sp-beban-nilai">—</span>
                                                <span class="sp-beban-baca">belum diuji</span>
                                            @else
                                                <span class="sp-beban-nilai">{{ $f($sel['beban'], 1) }}</span>
                                                <span class="sp-beban-baca">1RM {{ $f($sel['nilai'], 1) }} kg</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="sp-tabel-kosong" data-tabel-kosong hidden>Tidak ada atlet dengan penanda itu.</p>
                </div>
            </section>

            <h2 class="sp-kepala-bagian mt-8" id="peringkat">Peringkat kekuatan relatif</h2>

            {{--
                Pemilih gerakan. Tautan biasa, bukan JavaScript: pilihannya ikut
                di URL, jadi bisa ditautkan dan ditekan kembali oleh tombol
                "back". Penyaring sesi, posisi, gender, dan persen dibawa serta
                supaya memilih gerakan tidak diam-diam mengembalikan tampilan
                pelatih ke keadaan awal.
            --}}
            @php
                $queryLain = collect(request()->query())->except('gerakan')->all();
                $tautan = fn (?string $kunci) => route('dasbor.kekuatan', $kunci === null
                    ? $queryLain
                    : $queryLain + ['gerakan' => $kunci]).'#peringkat';
            @endphp
            <nav class="sp-pilih-gerakan mt-3" aria-label="Pilih gerakan untuk diperingkat">
                @foreach ($kolom as $k)
                    <a href="{{ $tautan($k['kunci']) }}" class="sp-pilih-gerakan-item"
                       @if ($gerakan === $k['kunci']) aria-current="true" @endif>{{ $k['nama'] }}</a>
                @endforeach
                @if ($gerakan !== null)
                    <a href="{{ $tautan(null) }}" class="sp-pilih-gerakan-item sp-pilih-gerakan-tutup">Tutup peringkat</a>
                @endif
            </nav>

            @if ($gerakan === null)
                <p class="sp-bantuan mt-3">
                    Pilih satu gerakan di atas untuk melihat peringkatnya. Tabel beban di atas sudah
                    memuat seluruh gerakan sekaligus; peringkat dibuka satu per satu supaya halaman ini
                    tidak menjadi delapan tabel yang harus digulung.
                </p>
            @endif

            {{-- Keterangan cara baca hanya muncul bersama tabel yang dijelaskannya. --}}
            @if ($gerakan !== null)
                <p class="sp-bantuan">
                    Kekuatan relatif = 1RM ÷ berat badan pada sesi tes yang sama, ditulis "× BB" dengan tiga desimal, supaya dua nilai yang berbeda tidak tampak sama. Kolom BB memuat
                    berat badan itu dalam kilogram, jadi 1RM ÷ BB bisa dicek langsung dari baris yang sama. Tiap gerakan
                    diperingkat sendiri, tidak dicampur dengan gerakan lain. Nilai sama berperingkat sama, peringkat
                    berikutnya melompat. Atlet yang berat badannya belum diisi pada sesi ini tidak bisa diperingkat
                    dan tidak masuk n.
                </p>
            @endif

            @foreach ($peringkat as $p)
                @php $nama = $p['kolom']['nama']; @endphp
                <section class="sp-kartu sp-peringkat mt-4" aria-labelledby="peringkat-{{ $p['kolom']['kunci'] }}">
                    <h3 id="peringkat-{{ $p['kolom']['kunci'] }}" class="sp-peringkat-judul">{{ $nama }}</h3>

                    @if ($p['n'] === 0 && $p['tanpa_berat'] === [])
                        <p class="sp-bantuan">Belum ada 1RM untuk gerakan ini pada sesi ini.</p>
                    @else
                        <div class="sp-peringkat-grid">
                            <div>
                                <h4 class="sp-peringkat-sub">{{ $konteks->judulSemuaPosisi() }} <span class="sp-redup">n = {{ $p['n'] }}</span></h4>
                                @if ($p['diperingkat'] === [])
                                    <p class="sp-bantuan">Belum ada atlet yang bisa diperingkat.</p>
                                @else
                                    <table class="sp-tabel-peringkat">
                                        <caption class="sr-only">{{ $nama }}, {{ mb_strtolower($konteks->judulSemuaPosisi()) }}</caption>
                                        <thead>
                                            <tr><th scope="col">#</th><th scope="col">Atlet</th><th scope="col">Relatif</th><th scope="col">1RM</th><th scope="col">BB</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($p['diperingkat'] as $r)
                                                <tr>
                                                    <td>{{ $r['peringkat'] }}</td>
                                                    <th scope="row"><a href="{{ route('athletes.detail', $r['atlet']) }}">{{ $r['atlet']->code }}</a></th>
                                                    <td>{{ $f($r['relatif'], 3) }} × BB</td>
                                                    {{-- Dua desimal = presisi simpanan (decimal 8,2). Satu desimal membulatkan penyebut-pembilang yang dipakai penguji, dan rasio tiga desimal bergeser di digit terakhir. --}}
                                                    <td class="sp-redup" data-satu-rm>{{ $f($r['nilai'], 2) }} kg</td>
                                                    <td class="sp-redup" data-berat>{{ $f($r['berat'], 1) }} kg</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </div>

                            <div>
                                <h4 class="sp-peringkat-sub">Per posisi <span class="sp-redup">dihitung di dalam posisi</span></h4>
                                @forelse ($p['per_posisi'] as $g)
                                    <table class="sp-tabel-peringkat">
                                        <caption>{{ $g['label'] }} <span class="sp-redup">n = {{ $g['n'] }}</span></caption>
                                        <thead class="sr-only">
                                            <tr><th scope="col">#</th><th scope="col">Atlet</th><th scope="col">Relatif</th><th scope="col">BB</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($g['baris'] as $r)
                                                <tr>
                                                    <td>{{ $r['peringkat'] }}</td>
                                                    <th scope="row"><a href="{{ route('athletes.detail', $r['atlet']) }}">{{ $r['atlet']->code }}</a></th>
                                                    <td>{{ $f($r['relatif'], 3) }} × BB</td>
                                                    <td class="sp-redup" data-berat>{{ $f($r['berat'], 1) }} kg</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @empty
                                    <p class="sp-bantuan">Belum ada atlet yang bisa diperingkat.</p>
                                @endforelse
                            </div>
                        </div>

                        @if ($p['tanpa_berat'] !== [])
                            <ul class="sp-tanpa-berat">
                                @foreach ($p['tanpa_berat'] as $t)
                                    <li>
                                        <a href="{{ route('athletes.detail', $t['atlet']) }}">{{ $t['atlet']->code }}</a>
                                        ({{ $f($t['nilai'], 1) }} kg): belum ada berat badan pada sesi ini, jadi tidak diperingkat dan tidak masuk n.
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </section>
            @endforeach
        @endif
    @endif
@endsection
