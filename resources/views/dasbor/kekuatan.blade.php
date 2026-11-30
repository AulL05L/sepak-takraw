@extends('layouts.app')

@section('title', 'Kekuatan · '.config('app.name'))

@php
    // Pembulatan hanya terjadi di sini, saat tampil; angka di controller tidak dibulatkan.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');

    $namaGender = ['L' => 'Putra', 'P' => 'Putri', '' => 'Tanpa gender'];

    // Judul kolom pendek dan berhuruf kecil: "Leg ext. kanan", "Bench press".
    $judulKolom = function (array $k): string {
        $pendek = ucfirst(mb_strtolower(str_replace('Extension', 'ext.', $k['pendek'])));

        return $pendek.($k['sisi'] === '' ? '' : ' '.$k['sisi']);
    };

    // Tautan yang mengganti satu pilihan dan membawa pilihan lain apa adanya.
    $tautan = function (array $ganti, ?string $jangkar = null) {
        $q = array_filter(array_merge(request()->query(), $ganti), fn ($v) => $v !== null);

        return route('dasbor.kekuatan', $q).($jangkar ? '#'.$jangkar : '');
    };

    $teksBulat = fn (float $b) => $b == 0.0 ? 'Tanpa' : $f($b, $b == floor($b) ? 0 : 1).' kg';
    $kunciBulat = fn (float $b) => $b == 0.0 ? null : ($b == 2.5 ? '2.5' : (string) (int) $b);
@endphp

@section('content')
    <span class="sp-kicker">Dasbor tim</span>
    <h1 class="sp-judul mt-1">Kekuatan</h1>
    <p class="sp-bantuan sp-bantuan-lebar">
        @if ($tampilkan === 'persen')
            Seberapa dekat 1RM tiap atlet dengan target pelatih. 1RM ÷ target × 100: persen lebih tinggi lebih baik.
        @elseif ($tampilkan === 'relatif')
            Siapa yang kuat untuk berat badannya. Kekuatan relatif = 1RM ÷ berat badan, supaya atlet berbeda
            ukuran bisa dibandingkan.
        @else
            Siapa yang kuat untuk berat badannya, dan berapa kg yang harus diangkat tiap atlet hari ini.
        @endif
    </p>

    {{-- D-27. Di atas tabel dan tetap ada: ringkasnya terlihat, rinciannya dibuka bila perlu. --}}
    <details class="sp-catatan-kuning mt-4" role="note" data-keterangan="satu-rm-turunan">
        <summary>
            <span aria-hidden="true">ⓘ</span>
            <strong>Angka 1RM dari data historis belum tentu hasil pengukuran.</strong>
            Sebagian besar adalah perhitungan; angka estimasi ditandai ≈.
            <span class="sp-catatan-kuning-buka">Selengkapnya</span>
        </summary>
        <p>
            Di berkas Excel klien, hanya satu atlet yang tercatat dengan beban dan repetisi sendiri. Baris atlet lain
            yang sudah diperiksa berisi angka atlet itu dikali 0,95, lalu 0,90, 0,85, dan seterusnya sampai 0,60.
            Sampai klien menjelaskan, angka 1RM selain milik atlet tersebut diperlakukan sebagai turunan persentase,
            bukan pengukuran. Semua 1RM di sini dihitung dengan rumus Epley dari beban dan repetisi, jadi tiap angka
            ditandai ≈. Peringkat di bawah hanya sekuat data yang dimuat.
        </p>
    </details>

    @if ($konteks->sesiTersedia === [])
        <p class="sp-pesan mt-6">Belum ada sesi tes.</p>
    @else
        {{-- Pilihan halaman ini ikut sebagai isian tersembunyi: mengganti posisi tidak boleh mengembalikannya ke bawaan. --}}
        @include('dasbor._penyaring', [
            'aksi' => 'dasbor.kekuatan',
            'sesiTersedia' => $konteks->sesiTersedia,
            'sesiId' => $konteks->sesiId,
            'posisi' => $konteks->posisi,
            'gender' => $konteks->gender,
            'sembunyi' => array_filter([
                'persen' => $persen,
                'tampilkan' => $tampilkan,
                'bulat' => $kunciBulat($bulat),
                'gerakan' => $tampilkan === 'relatif' ? $gerakan : null,
            ], fn ($v) => $v !== null),
        ])

        <p class="sp-bantuan mt-3">
            {{ explode(' · ', $sesiAktif['label'])[0] }} dari {{ count($konteks->sesiTersedia) }}
            &middot; {{ $konteks->teksCacahAtlet(count($beban)) }}.
            <span class="sp-hanya-js">Filter langsung berlaku, tanpa tombol.</span>
        </p>

        <div class="sp-baris-kontrol mt-4">
            <div>
                <span class="sp-label-isian">Tampilkan</span>
                <nav class="sp-segmen" aria-label="Pilih tampilan">
                    <a href="{{ $tautan(['tampilkan' => 'beban', 'gerakan' => null]) }}" class="sp-segmen-item"
                       @if ($tampilkan === 'beban') aria-current="page" @endif>Beban latihan</a>
                    <a href="{{ $tautan(['tampilkan' => 'relatif']) }}" class="sp-segmen-item"
                       @if ($tampilkan === 'relatif') aria-current="page" @endif>Kekuatan relatif</a>
                    <a href="{{ $tautan(['tampilkan' => 'persen', 'gerakan' => null]) }}" class="sp-segmen-item"
                       @if ($tampilkan === 'persen') aria-current="page" @endif>% Performance</a>
                </nav>
            </div>

            @if ($tampilkan === 'beban')
                <div>
                    <span class="sp-label-isian">Persen dari 1RM</span>
                    <nav class="sp-segmen" aria-label="Persen dari 1RM">
                        @foreach ($persenTombol as $p)
                            <a href="{{ $tautan(['persen' => $p]) }}" class="sp-segmen-item"
                               @if ($p === $persen) aria-current="page" @endif>{{ $p }}%</a>
                        @endforeach
                    </nav>
                </div>

                <div>
                    <span class="sp-label-isian">Pembulatan</span>
                    <nav class="sp-segmen" aria-label="Pembulatan beban">
                        @foreach ([0.0, 2.5, 5.0] as $b)
                            <a href="{{ $tautan(['bulat' => $kunciBulat($b)]) }}" class="sp-segmen-item"
                               @if ($b == $bulat) aria-current="page" @endif>{{ $teksBulat($b) }}</a>
                        @endforeach
                    </nav>
                </div>
            @elseif ($tampilkan === 'relatif' && $konteks->gender === null && count($kelompokTersedia) > 1)
                <div>
                    <span class="sp-label-isian">Kelompok</span>
                    <nav class="sp-segmen" aria-label="Kelompok">
                        @foreach ($kelompokTersedia as $g)
                            <a href="{{ $tautan(['kelompok' => $g === '' ? 'tanpa' : $g]) }}" class="sp-segmen-item"
                               @if ($g === $kelompok) aria-current="page" @endif>{{ $namaGender[$g] }}</a>
                        @endforeach
                    </nav>
                </div>
            @endif
        </div>

        @if ($kolom === [])
            <p class="sp-pesan mt-6">Belum ada gerakan 1RM yang aktif.</p>
        @elseif ($beban === [])
            <p class="sp-pesan mt-6">Tidak ada atlet yang cocok dengan penyaring ini.</p>
        @elseif ($tampilkan === 'beban')
            @include('dasbor._kekuatan-beban')
        @elseif ($tampilkan === 'persen')
            @include('dasbor._kekuatan-persen')
        @else
            @include('dasbor._kekuatan-relatif')
        @endif
    @endif
@endsection
