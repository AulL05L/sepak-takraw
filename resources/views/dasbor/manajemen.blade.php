@extends('layouts.app')

@section('title', 'Ringkasan · '.config('app.name'))

@php
    use App\Support\Biomotor\Sparkline;

    $f = fn (float $v): string => number_format($v, 2, ',', '.');
    $tutup = 'terlalu sedikit untuk ditampilkan';

    $rincian = $tren === null ? [] : array_map(
        fn ($h) => $h['label'].': '.($h['rerata'] === null ? $tutup : $f($h['rerata']).' ('.$h['n'].' atlet)'),
        $tren['hari'],
    );
    $ringkasanGrafik = $tren === null ? '' : 'Rata-rata skor kesiapan skuad 14 hari sampai kemarin, makin tinggi makin baik. '.implode('; ', $rincian).'.';

    // Jumlah yang mengisi hari ini sudah terbit per posisi di bawah, jadi menjumlahkannya
    // di kepala halaman tidak membuka apa pun yang baru.
    $mengisi = array_sum(array_column($posisi, 'mengisi'));
    $persenIsi = $aktif === 0 ? 0 : round($mengisi / $aktif * 100);
    $simbol = ['merah' => '◆', 'kuning' => '▲', 'hijau' => '●', 'belum_isi' => '○', 'belum_ada_baseline' => '◇'];
@endphp

@section('content')
    <span class="sp-kicker">Ringkasan &middot; {{ App\Support\Cabor\Cabor::namaAktif() }}</span>
    <h1 class="sp-judul mt-1">Kondisi skuad</h1>
    <p class="sp-bantuan">
        Gambaran skuad secara keseluruhan, {{ $tanggal->translatedFormat('l, j F Y') }}.
        Layar ini tidak memuat data per atlet. Setiap angka kelompok hanya tampil bila dihitung
        dari minimal {{ $ambang }} atlet; di bawah itu angkanya akan mengungkap seseorang,
        sehingga tertulis &quot;{{ $tutup }}&quot;.
    </p>

    <p class="sp-konteks mt-2">
        {{ $tanggal->translatedFormat('l, j F Y') }} &middot; {{ $aktif }} atlet aktif &middot; tanpa data per atlet
    </p>

    {{-- Pertanyaan manajemen pagi ini: seberapa banyak skuad yang sudah melapor, dan bagaimana kondisinya. --}}
    <section class="sp-hero-hari mt-4" aria-labelledby="judul-skuad">
        @if ($total === null)
            <span class="sp-lencana">○ Menunggu data</span>
        @elseif ($total['merah'] + $total['kuning'] > 0)
            <span class="sp-lencana sp-lencana-kuning">▲ {{ $total['merah'] + $total['kuning'] }} atlet perlu perhatian pelatih</span>
        @else
            <span class="sp-lencana sp-lencana-hijau">● Tidak ada yang perlu perhatian</span>
        @endif

        <h2 id="judul-skuad" class="sp-hero-hari-judul">{{ $mengisi }} dari {{ $aktif }} atlet sudah mengisi hari ini</h2>
        <div class="sp-hero-hari-bar" aria-hidden="true"><span style="width: {{ $persenIsi }}%"></span></div>
        <p class="sp-hero-hari-kalimat">
            @if ($total === null)
                Hitungan status {{ $tutup }} sampai minimal {{ $ambang }} atlet sudah mengisi hari ini.
            @else
                Tindak lanjut per atlet ditangani pelatih fisik; di sini hanya jumlahnya.
            @endif
        </p>
    </section>

    @include('readiness._ambang-sementara')

    @if ($total !== null)
        <ul class="sp-hitung-hari mt-4" aria-label="Jumlah atlet per status hari ini">
            @foreach ([
                'merah' => ['Merah', 'Perlu dicek pelatih'],
                'kuning' => ['Kuning', 'Dipantau'],
                'hijau' => ['Hijau', 'Normal'],
                'belum_ada_baseline' => ['Belum ada data awal', 'Atlet baru'],
                'belum_isi' => ['Belum mengisi', 'dari '.$total['semua'].' atlet aktif'],
            ] as $status => [$judul, $keterangan])
                <li class="sp-hitung-hari-kartu" data-tingkat="{{ $status }}">
                    <span class="sp-hitung-hari-label">{{ $simbol[$status] }} {{ $judul }}</span>
                    <strong class="sp-hitung-hari-angka">{{ $total[$status] }}</strong>
                    <span class="sp-hitung-hari-sub">{{ $keterangan }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="sp-grid-dua mt-6">
        <section class="sp-kartu-ringkas" aria-labelledby="judul-posisi">
            <span id="judul-posisi" class="sp-kartu-ringkas-label">Rata-rata skor per posisi, hari ini</span>
            @if ($posisiDitahan)
                <p class="sp-pesan mt-3">
                    Rata-rata seluruh posisi hari ini {{ $tutup }}, karena ada posisi yang kurang dari
                    {{ $ambang }} atlet mengisi. Bila posisi lain tetap tampil, rata-rata skuad yang
                    terbit besok pada tren bisa dikurangi dengan rata-rata yang tampil hari ini, dan
                    nilai kelompok kecil itu terhitung kembali. Jumlah yang mengisi tetap ditampilkan:
                    tanpa satu pun rata-rata, angka itu tidak mengungkap skor siapa pun.
                </p>
            @endif
            <ul class="sp-posisi-skuad">
                @foreach ($posisi as $p)
                    <li data-posisi="{{ $p['posisi'] }}">
                        <span class="sp-posisi-skuad-nama">
                            <strong>{{ $p['label'] }}</strong>
                            <span class="sp-redup">{{ $p['aktif'] }} atlet aktif, {{ $p['mengisi'] }} mengisi</span>
                        </span>
                        @if ($p['rerata'] === null)
                            <span class="sp-posisi-skuad-tutup">{{ $tutup.($posisiDitahan ? '' : ' (minimal '.$ambang.' atlet)') }}</span>
                        @else
                            <span class="sp-posisi-skuad-nilai">{{ $f($p['rerata']) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Jendela disebut eksplisit: halaman detail atlet memakai [D-13, D] dan
             layar ini [D-14, D-1]. Hari ini tidak ikut karena masih diisi. --}}
        <section class="sp-kartu-ringkas" aria-labelledby="judul-tren">
            <span id="judul-tren" class="sp-kartu-ringkas-label">Tren rata-rata skor, 14 hari sampai kemarin [D&minus;14, D&minus;1]</span>
            @if ($tren === null)
                <p class="sp-kartu-ringkas-teks">{{ ucfirst($tutup) }} (minimal {{ $ambang }} atlet aktif).</p>
            @else
                <svg class="sp-grafik sp-grafik-skuad mt-3" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}" role="img"
                     aria-labelledby="tren-judul" focusable="false" preserveAspectRatio="none">
                    <title id="tren-judul">{{ $ringkasanGrafik }}</title>
                    <line class="sp-grafik-dasar" x1="0" y1="{{ Sparkline::TINGGI - 1 }}" x2="{{ Sparkline::LEBAR }}" y2="{{ Sparkline::TINGGI - 1 }}" />
                    @foreach ($tren['ruas'] as $ruas)
                        <polyline class="sp-grafik-garis" points="{{ $ruas }}" />
                    @endforeach
                    @foreach ($tren['hari'] as $h)
                        @if ($h['y'] !== null)
                            <circle class="sp-grafik-titik" cx="{{ $h['x'] }}" cy="{{ $h['y'] }}" r="3" />
                        @endif
                    @endforeach
                </svg>
                <p class="sp-kartu-ringkas-sub">
                    Titik lebih tinggi berarti skor lebih baik. Hari tanpa titik: {{ $tutup }}.
                </p>

                <details class="sp-kartu-biomotor-rinci">
                    <summary>Nilai per hari</summary>
                    <dl>
                        @foreach ($tren['hari'] as $h)
                            <div>
                                <dt>{{ $h['label'] }}</dt>
                                <dd>{{ $h['rerata'] === null ? $tutup : $f($h['rerata']).' ('.$h['n'].' atlet)' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </details>
            @endif
        </section>
    </div>
@endsection
