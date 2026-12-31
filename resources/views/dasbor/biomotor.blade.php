@extends('layouts.app')

@section('title', 'Perkembangan tim · '.config('app.name'))

@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    $namaSisi = ['' => '', 'kanan' => 'Kanan', 'kiri' => 'Kiri'];

    // Kata selalu menyertai warna dan panah.
    $pilStatus = [
        'membaik' => ['↑ Membaik', 'sp-lencana-hijau'],
        'stabil' => ['→ Stabil', 'sp-lencana-netral'],
        'menurun' => ['↓ Menurun', 'sp-lencana-merah'],
    ];

    // Kode netral untuk atribut penyaring: kata status hanya muncul sebagai teks yang memang benar.
    $kodeStatus = ['membaik' => 'naik', 'stabil' => 'stabil', 'menurun' => 'turun'];

    $aktif = array_values(array_filter($kartu, fn ($k) => $k['aktif']));
    $lama = array_values(array_filter($kartu, fn ($k) => ! $k['aktif']));
    $perKelompok = collect($aktif)->groupBy('biomotor');

    $namaSesi = fn (?array $s) => $s === null ? '' : $s['label'];
    $namaPembanding = $namaSesi($sesiBanding);

    // "Tes 4 (tanggal perkiraan)" jadi "Tes 4": label sumbu di pop-up tidak punya tempat untuk sisanya.
    $pendek = fn (string $label): string => trim(preg_replace('/\s*[,(].*$/u', '', $label));

    $simbolTarget = ['hijau' => '●', 'kuning' => '▲', 'merah' => '◆'];

    $teksPerubahan = fn (array $k, array $p): string => $p['arah'] === 'tetap'
        ? '= tetap'
        : ($p['naik'] ? '↑ +' : '↓ −').$f(abs($p['selisih']), $k['desimal']).' '.$k['satuan']
            .($p['persen'] === null ? '' : ' · ≈'.$f(abs($p['persen']), 0).'%');

    // Tautan yang mengganti satu pilihan dan membawa pilihan lain apa adanya.
    $tautan = fn (array $ganti) => route('dasbor.biomotor', array_filter(array_merge(request()->query(), $ganti), fn ($v) => $v !== null));
@endphp

@section('content')
    <span class="sp-kicker">Tes fisik &middot; {{ App\Support\Cabor\Cabor::namaAktif() }}</span>
    <h1 class="sp-judul mt-1">Perkembangan tim</h1>
    <p class="sp-bantuan sp-bantuan-lebar">
        Tren hasil tes tim dari sesi ke sesi. Titik lebih tinggi selalu berarti lebih baik, termasuk item yang
        makin kecil makin baik seperti Sprint dan T Test (grafiknya dibalik).
        Garis memakai semua atlet yang hadir di tiap sesi; perubahan hanya memakai atlet yang ikut kedua sesi.
    </p>

    @if ($sesi === [])
        <p class="sp-pesan mt-6">Belum ada hasil tes dari atlet aktif{{ $posisi || $gender ? ' yang cocok dengan penyaring ini' : '' }}.</p>
    @else
        <p class="sp-bantuan mt-2">
            {{ App\Support\Tests\SesiTes::lengkap($sesiAkhir) }}
            &middot; {{ $jumlahAtlet }} atlet aktif, {{ $nAkhir }} punya data
            @if ($sesiBanding !== null)
                &middot; perubahan dibanding {{ $namaPembanding }} dihitung dari atlet yang ikut kedua sesi
                ({{ $nKedua }} atlet ikut keduanya)
            @endif
        </p>

        <div class="sp-baris-kontrol mt-4">
            @if (count($sesi) > 2)
                <div>
                    <span class="sp-label-isian">Dibandingkan dengan</span>
                    <nav class="sp-segmen" aria-label="Sesi pembanding">
                        <a href="{{ $tautan(['banding' => null]) }}" class="sp-segmen-item"
                           @if ($banding === 'sebelumnya') aria-current="page" @endif>Tes sebelumnya</a>
                        <a href="{{ $tautan(['banding' => 'awal']) }}" class="sp-segmen-item"
                           @if ($banding === 'awal') aria-current="page" @endif>{{ $sesi[0]['label'] }}</a>
                    </nav>
                </div>
            @endif

            <form method="get" action="{{ route('dasbor.biomotor') }}" class="sp-penyaring sp-penyaring-dua mt-0" data-kirim-otomatis>
                @if ($banding === 'awal')
                    <input type="hidden" name="banding" value="awal">
                @endif
                @if (App\Support\Cabor\Cabor::posisiAktif() !== [])
                <div class="sp-penyaring-isian">
                    <label for="bio-posisi" class="sp-label-isian">Posisi</label>
                    <select id="bio-posisi" name="posisi">
                        <option value="">Semua</option>
                        @foreach (App\Support\Cabor\Cabor::posisiAktif() as $p)
                            <option value="{{ $p }}" @selected($p === $posisi)>{{ ucfirst($p) }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="sp-penyaring-isian">
                    <label for="bio-gender" class="sp-label-isian">Putra atau putri</label>
                    <select id="bio-gender" name="gender">
                        <option value="">Semua</option>
                        <option value="L" @selected($gender === 'L')>Putra</option>
                        <option value="P" @selected($gender === 'P')>Putri</option>
                    </select>
                </div>
                <button type="submit" class="sp-tombol sp-tombol-utama sp-penyaring-kirim">Terapkan</button>
            </form>
        </div>

        @if ($peta['baris'] !== [])
            @include('dasbor._peta-target')
        @endif

        {{-- Grafik sudah menjawab pertanyaan utamanya, jadi tabel dilipat. Tanpa grafik, tabel yang jadi isinya. --}}
        <details class="sp-lipat mt-5" data-tabel-lengkap @if ($peta['baris'] === []) open @endif>
            <summary>
                <h2>Tabel lengkap</h2>
                <span class="sp-redup">{{ count($aktif) }} tes, bisa disaring</span>
            </summary>

            <section class="mt-4" aria-label="Seluruh tes, sesi terakhir" data-saring-wilayah>
                {{--
                    Kartu hitungan sekaligus penyaring. Sengaja BUKAN satu skor
                    gabungan (K-18): yang dihitung cuma BANYAKNYA item per status,
                    dan tiap angkanya bisa dicek dengan menghitung pil di tabel.
                --}}
                @if ($sesiBanding !== null)
                    <ul class="sp-grid-kartu-tim">
                        @foreach ([
                            'membaik' => ['Membaik', '↑', 'Naik '.$f($ambangStabil, 0).'% atau lebih dari '.$namaPembanding],
                            'stabil' => ['Stabil', '→', 'Berubah kurang dari '.$f($ambangStabil, 0).'%'],
                            'menurun' => ['Menurun', '↓', 'Turun '.$f($ambangStabil, 0).'% atau lebih dari '.$namaPembanding],
                        ] as $kunci => [$judul, $panah, $ket])
                            @php $n = count($status[$kunci]); @endphp
                            <li>
                                <button type="button" class="sp-kartu-ringkas sp-kartu-tombol" data-status-kartu="{{ $kodeStatus[$kunci] }}"
                                        data-saring="status" data-nilai="{{ $kodeStatus[$kunci] }}" aria-pressed="false" @disabled($n === 0)>
                                    <span class="sp-kartu-ringkas-label">{{ $judul }}</span>
                                    <strong class="sp-kartu-ringkas-nilai">{{ $panah }} {{ $n }} item</strong>
                                    <span class="sp-kartu-ringkas-sub">
                                        @if ($kunci === 'stabil' && $n > 0 && $n <= 4)
                                            {{ $ket }}: {{ implode(', ', $status['stabil']) }}
                                        @elseif ($n === 0 && $kunci === 'menurun')
                                            Tidak ada item yang turun {{ $f($ambangStabil, 0) }}% atau lebih
                                        @else
                                            {{ $ket }}
                                        @endif
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    <p class="sp-bantuan mt-3" data-info="Batas {{ $f($ambangStabil, 0) }}%">
                        Batas {{ $f($ambangStabil, 0) }}% sementara untuk uji coba (demo).
                        @if (count($status['tanpa_pembanding']) > 0)
                            {{ count($status['tanpa_pembanding']) }} item belum punya pembanding (baru satu sesi atau belum diuji).
                        @endif
                    </p>
                @endif

                @if ($perKelompok->count() > 1)
                    <div class="sp-segmen sp-segmen-tab mt-4" role="group" aria-label="Saring menurut komponen fisik">
                        <button type="button" class="sp-segmen-item" data-saring-reset aria-pressed="true">Semua {{ count($aktif) }}</button>
                        @foreach ($kelompok as $g)
                            <button type="button" class="sp-segmen-item" data-saring="kelompok" data-nilai="{{ $g }}" aria-pressed="false">{{ $g }}</button>
                        @endforeach
                    </div>
                @endif

                <p class="sp-saring-hitung" data-saring-hitung role="status" aria-live="polite"></p>

                <div class="sp-bio mt-3" data-saring-tabel="item">
                    <div class="sp-bio-kepala" aria-hidden="true">
                        <span>Item</span>
                        <span>Rata-rata tim ({{ $sesiAkhir['label'] }})</span>
                        <span>Tren</span>
                        <span>Perubahan{{ $sesiBanding ? ' dari '.$namaPembanding : '' }}</span>
                        <span>Status</span>
                    </div>

                    @foreach ($perKelompok as $namaKelompok => $isi)
                        <section class="sp-bio-grup" data-saring-grup aria-label="{{ $namaKelompok }}">
                            <h3 class="sp-bio-grup-judul">{{ $namaKelompok }} &middot; {{ $isi->count() }} item</h3>

                            @foreach ($isi as $k)
                                @include('dasbor._baris-biomotor', ['k' => $k])
                            @endforeach
                        </section>
                    @endforeach
                </div>

                <p class="sp-tabel-kosong" data-tabel-kosong hidden>Tidak ada item dengan penanda itu.</p>
            </section>

            @if ($lama !== [])
                <h2 class="sp-hari-subjudul mt-8">Item lama</h2>
                <p class="sp-hari-bantuan">
                    Sudah tidak dipakai. Riwayatnya tetap ditampilkan dan tidak digabung dengan item penggantinya,
                    karena alat ukurnya berbeda dan angkanya tidak sebanding.
                </p>
                <div class="sp-bio mt-3">
                    @foreach ($lama as $k)
                        @include('dasbor._baris-biomotor', ['k' => $k])
                    @endforeach
                </div>
            @endif
        </details>

        @foreach ($kartu as $k)
            @if ($k['ada_data'])
                @include('dasbor._rinci-biomotor', ['k' => $k])
            @endif
        @endforeach
    @endif
@endsection
