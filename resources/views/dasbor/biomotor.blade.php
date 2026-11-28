@extends('layouts.app')

@section('title', 'Biomotor · '.config('app.name'))

@php use App\Support\Biomotor\Sparkline; @endphp
@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    // Kata selalu menyertai warna dan panah: panah menunjuk arah angka, kata menyatakan baik atau buruknya.
    $lencana = ['membaik' => 'sp-lencana-sukses', 'memburuk' => 'sp-lencana-galat', 'tetap' => ''];

    $namaSisi = ['' => '', 'kanan' => 'Kanan', 'kiri' => 'Kiri'];

    // Kartu ringkas hanya dibuat untuk arah yang punya minimal satu item. Chip
    // yang menyaring nol baris tidak berguna, dan kata "memburuk" terpampang
    // saat tak satu pun item memburuk membuat pelatih mencari yang tidak ada.
    $kataArah = [
        'memburuk' => ['kata' => 'memburuk', 'ket' => 'turun sejak sesi sebelumnya'],
        'membaik' => ['kata' => 'membaik', 'ket' => 'naik sejak sesi sebelumnya'],
        'tetap' => ['kata' => 'tetap', 'ket' => 'selisih nol setelah dibulatkan'],
        'tanpa_pembanding' => ['kata' => 'belum berpembanding', 'ket' => 'baru satu sesi atau belum diuji'],
    ];
    $kartuRingkas = array_filter($kataArah, fn ($_, $kunci) => ($ringkas[$kunci] ?? 0) > 0, ARRAY_FILTER_USE_BOTH);

    $aktif = array_values(array_filter($kartu, fn ($k) => $k['aktif']));
    $lama = array_values(array_filter($kartu, fn ($k) => ! $k['aktif']));
@endphp

@section('content')
    <span class="sp-kicker">Dasbor Biomotor</span>
    <h1 class="sp-judul mt-1">Kondisi fisik tim</h1>
    <p class="sp-bantuan">
        Pada setiap grafik, titik yang lebih tinggi selalu berarti lebih baik, termasuk untuk item yang
        makin kecil makin baik. Garis memakai semua atlet yang hadir di tiap sesi; perubahan hanya
        memakai atlet yang ikut kedua sesi, dan jumlahnya tertulis di kartu masing-masing.
    </p>

    @if ($sesi === [])
        <p class="sp-pesan mt-6">Belum ada hasil tes dari atlet aktif.</p>
    @else
        <p class="sp-bantuan mt-2">
            Skuad punya {{ $jumlahAtlet }} atlet aktif dan {{ count($sesi) }} sesi tes
            (terakhir {{ end($sesi)['tanggal']->translatedFormat('j F Y') }}).
            Tiap rerata hanya memakai atlet yang punya nilai pada sesi itu; jumlahnya tertulis di setiap kartu.
        </p>

        {{--
            Ringkasan seluruh item lebih dulu.

            Tanpa ini layar setinggi hampir empat ribu piksel: tujuh belas kartu
            yang masing-masing setinggi enam ratus piksel, dan pertanyaan
            "kondisi fisik tim bagaimana" baru terjawab setelah menggulung empat
            layar. Tabel ini memakai angka yang sama persis dengan kartunya,
            termasuk arah perubahan yang dihitung berpasangan, jadi tidak ada
            angka baru yang diperkenalkan di sini. Kartunya tetap di bawah untuk
            item yang ingin dilihat lebih dalam.
        --}}
        <section class="sp-ikhtisar sp-hanya-lebar mt-6" aria-labelledby="ikhtisar-judul" data-saring-wilayah>
            <h2 class="sp-kepala-bagian" id="ikhtisar-judul">Seluruh item, sesi terakhir</h2>

            {{--
                Kartu hitungan sekaligus penyaring.

                Sengaja BUKAN satu skor gabungan seperti "84 OVR" di dasbor
                olahraga kebanyakan: K-18 melarang menjumlahkan item yang
                satuannya berbeda, dan kilogram squat memang tidak sebanding
                dengan detik sprint. Yang dihitung di sini cuma BANYAKNYA item
                per arah, dan tiap angkanya bisa dicek ulang dengan tangan
                dengan menghitung kata berwarna di kolom paling kanan.
            --}}
            @if ($kartuRingkas !== [])
                <ul class="sp-ikhtisar-kartu mt-3">
                    @foreach ($kartuRingkas as $kunci => $r)
                        <li>
                            <button type="button" class="sp-ikhtisar-tombol"
                                    data-saring="arah" data-nilai="{{ str_replace('_', '-', $kunci) }}" aria-pressed="false">
                                <span class="sp-ikhtisar-angka" data-arah="{{ str_replace('_', '-', $kunci) }}">{{ $ringkas[$kunci] }}</span>
                                <span class="sp-ikhtisar-label">item {{ $r['kata'] }}</span>
                                <span class="sp-ikhtisar-ket">{{ $r['ket'] }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (count($kelompok) > 1)
                <div class="sp-saring mt-3" role="group" aria-label="Saring menurut kelompok biomotor">
                    @foreach ($kelompok as $g)
                        <button type="button" class="sp-chip" data-saring="kelompok" data-nilai="{{ $g }}" aria-pressed="false">{{ $g }}</button>
                    @endforeach
                </div>
            @endif

            {{--
                Keterangan penyaring ditulis JavaScript, bukan Blade. Kalau
                berkasnya gagal dimuat, tombol di atas memang tidak bekerja --
                dan kalimat yang menyuruh menekannya tidak ikut muncul. Seluruh
                baris tetap terlihat, jadi tidak ada data yang hilang.
            --}}
            <p class="sp-saring-hitung" data-saring-hitung role="status" aria-live="polite"></p>

            <table class="sp-tabel-ringkas mt-3" data-saring-tabel="item">
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Rerata</th>
                        <th scope="col">Tren tiap sesi</th>
                        <th scope="col">Sejak sesi sebelumnya</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($aktif as $k)
                        <tr data-kelompok="{{ $k['biomotor'] }}" data-arah="{{ $k['arah_item'] ?? 'tanpa-pembanding' }}">
                            <th scope="row">
                                <a href="#kartu-{{ $k['id'] }}">{{ $k['nama'] }}</a>
                                <span>{{ $k['satuan'] }}</span>
                            </th>
                            <td>
                                @if (! $k['ada_data'])
                                    <span class="sp-redup">belum diuji</span>
                                @else
                                    @foreach ($k['sisi'] as $sisi)
                                        <span>
                                            @if ($namaSisi[$sisi] !== ''){{ $namaSisi[$sisi] }} @endif
                                            {{ $k['rerata'][$sisi] === null ? '-' : $f($k['rerata'][$sisi], $k['desimal']) }}
                                        </span>
                                    @endforeach
                                @endif
                            </td>
                            {{--
                                Sparkline memakai KOORDINAT YANG SAMA PERSIS dengan
                                grafik di kartu item ini -- dihitung sekali di
                                controller, ditampilkan dua kali. Mustahil tabel dan
                                kartu menggambar tren yang berbeda.

                                aria-hidden: pembaca layar sudah menerima seluruh
                                nilai per sesi lewat judul grafik di kartu, dan
                                mengulangnya tujuh belas kali di tabel hanya
                                memperpanjang jalan menuju angkanya.
                            --}}
                            <td class="sp-sparkline-sel">
                                @if ($k['ada_data'])
                                    <svg class="sp-sparkline" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}"
                                         aria-hidden="true" focusable="false">
                                        @foreach ($k['sisi'] as $sisi)
                                            @foreach ($k['grafik']['ruas'][$sisi] as $ruas)
                                                <polyline data-sisi="{{ $sisi }}" class="sp-grafik-garis" points="{{ $ruas }}" />
                                            @endforeach
                                            @foreach ($k['grafik']['garis'][$sisi] as $t)
                                                @if ($t['y'] !== null)
                                                    <circle data-sisi="{{ $sisi }}" class="sp-grafik-titik" cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                                                @endif
                                            @endforeach
                                        @endforeach
                                    </svg>
                                @else
                                    <span class="sp-redup">-</span>
                                @endif
                            </td>
                            <td>
                                @foreach ($k['sisi'] as $sisi)
                                    @php $p = $k['perubahan'][$sisi] ?? null; @endphp
                                    @if ($p === null)
                                        <span class="sp-redup">baru satu sesi</span>
                                    @else
                                        {{--
                                            Sengaja bukan komponen lencana dan tanpa
                                            atribut data-perubahan: lencana itu milik
                                            kartu, dan di tabel sepadat ini kata
                                            berwarna lebih mudah dipindai daripada pil.
                                            Atributnya juga dipakai test untuk
                                            menghitung berapa item yang punya
                                            perubahan, dan penanda itu tetap bermakna
                                            kalau hanya kartu yang memakainya.
                                        --}}
                                        <span class="sp-arah" data-arah="{{ $p['arah'] }}">
                                            @if ($p['arah'] === 'tetap')
                                                tetap
                                            @else
                                                {{ $p['naik'] ? "↑" : "↓" }} {{ $f(abs($p['selisih']), $k['desimal']) }} {{ $p['arah'] }}
                                            @endif
                                        </span>
                                    @endif
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p class="sp-tabel-kosong" data-tabel-kosong hidden>Tidak ada item dengan penanda itu.</p>
        </section>

        <h2 class="sp-kepala-bagian sp-hanya-lebar mt-8">Rincian tiap item</h2>
        <div class="sp-grid-biomotor mt-3">
            @foreach ($aktif as $k)
                @include('dasbor._kartu-biomotor', ['k' => $k])
            @endforeach
        </div>

        @if ($lama !== [])
            <h2 class="sp-kepala-bagian mt-8">Item lama</h2>
            <p class="sp-bantuan">
                Sudah tidak dipakai. Riwayatnya tetap ditampilkan dan tidak digabung dengan item penggantinya,
                karena alat ukurnya berbeda dan angkanya tidak sebanding.
            </p>
            <div class="sp-grid-biomotor mt-4">
                @foreach ($lama as $k)
                    @include('dasbor._kartu-biomotor', ['k' => $k])
                @endforeach
            </div>
        @endif
    @endif
@endsection
