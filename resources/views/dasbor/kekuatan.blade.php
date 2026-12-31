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
    <span class="sp-kicker">Tes fisik &middot; {{ App\Support\Cabor\Cabor::namaAktif() }}</span>
    <h1 class="sp-judul mt-1">Kekuatan (1RM)</h1>
    <p class="sp-bantuan sp-bantuan-lebar">
        @if ($tampilkan === 'relatif')
            Siapa yang kuat untuk berat badannya. Kekuatan relatif = 1RM ÷ berat badan, supaya atlet berbeda
            ukuran bisa dibandingkan.
        @else
            1RM tiap atlet dan berapa kg yang diangkat pada tiap persen, seperti sheet "1 RM" di Excel.
        @endif
    </p>

    {{-- D-27. Di atas tabel dan tetap ada: ringkasnya terlihat, rinciannya dibuka bila perlu. --}}
    <details class="sp-catatan-kuning mt-4" role="note" data-keterangan="satu-rm-perkiraan">
        <summary>
            <span aria-hidden="true">ⓘ</span>
            <strong>Angka 1RM adalah perkiraan, bukan beban maksimal yang dicoba langsung.</strong>
            Angka perkiraan ditandai ≈.
            <span class="sp-catatan-kuning-buka">Selengkapnya</span>
        </summary>
        <p>
            Atlet mengangkat beban beberapa kali, lalu 1RM dihitung dengan rumus Epley dari beban dan repetisi itu.
            Makin banyak repetisinya, makin longgar perkiraannya. Bandingkan atlet pada sesi tes yang sama, dan pakai
            angkanya sebagai patokan latihan, bukan sebagai rekor angkatan.
        </p>
    </details>

    @if (! App\Models\TestItem::adaSatuRm(App\Support\Cabor\Cabor::aktif()))
        <p class="sp-pesan mt-6">
            {{ App\Support\Cabor\Cabor::namaAktif() }} tidak punya tes 1RM di daftar tesnya.
            Hasil tes kekuatannya ada di <a href="{{ route('dasbor.ringkasan-tim') }}">Nilai per atlet</a>.
        </p>
    @elseif ($konteks->sesiTersedia === [])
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
                'tampilkan' => $tampilkan === '1rm' ? null : $tampilkan,
                'bulat' => $kunciBulat($bulat),
                'gerakan' => in_array($tampilkan, ['relatif', 'kalkulator'], true) ? $gerakan : null,
            ], fn ($v) => $v !== null),
        ])

        <p class="sp-bantuan mt-3">
            {{ explode(' · ', $sesiAktif['label'])[0] }} dari {{ count($konteks->sesiTersedia) }}
            &middot; {{ $konteks->teksCacahAtlet(count($beban)) }}.
        </p>

        <div class="sp-baris-kontrol mt-4">
            <div>
                <span class="sp-label-isian">Tampilkan</span>
                {{-- Dua tampilan utama, sama dengan isi sheet "1 RM" Excel klien. --}}
                <nav class="sp-segmen" aria-label="Pilih tampilan">
                    <a href="{{ $tautan(['tampilkan' => null, 'gerakan' => null]) }}" class="sp-segmen-item"
                       @if ($tampilkan === '1rm') aria-current="page" @endif>1RM</a>
                    <a href="{{ $tautan(['tampilkan' => 'kalkulator', 'gerakan' => null]) }}" class="sp-segmen-item"
                       @if ($tampilkan === 'kalkulator') aria-current="page" @endif>Kalkulator beban</a>
                </nav>
            </div>

            @if ($tampilkan === 'kalkulator')
                <div>
                    <span class="sp-label-isian">Pembulatan</span>
                    <nav class="sp-segmen" aria-label="Pembulatan beban">
                        @foreach ([0.0, 2.5, 5.0] as $b)
                            <a href="{{ $tautan(['bulat' => $kunciBulat($b)]) }}" class="sp-segmen-item"
                               @if ($b == $bulat) aria-current="page" @endif>{{ $teksBulat($b) }}</a>
                        @endforeach
                    </nav>
                </div>
            @endif
        </div>

        @if ($kolom === [])
            <p class="sp-pesan mt-6">Belum ada gerakan 1RM yang aktif.</p>
        @elseif ($beban === [])
            <p class="sp-pesan mt-6">Tidak ada atlet yang cocok dengan penyaring ini.</p>
        @elseif ($tampilkan === '1rm')
            @include('dasbor._kekuatan-1rm')
            @include('dasbor._kekuatan-target')
        @elseif ($tampilkan === 'kalkulator')
            @include('dasbor._kekuatan-kalkulator')
        @else
            @include('dasbor._kekuatan-relatif')
        @endif

        {{--
            Satu analisis yang TIDAK ada di Excel klien, disimpan tetapi
            dilipat: tampilan utama halaman ini mengikuti sheet "1 RM".
            % performance 1RM tidak diulang di sini; ia dibaca di Ringkasan
            tim bersama item tes lain, begitu targetnya diisi.
        --}}
        @if ($kolom !== [] && $beban !== [])
            <details class="sp-lipat sp-analisis-tambahan mt-4" @if ($tampilkan === 'relatif') open @endif>
                <summary><h2>Analisis tambahan (tidak ada di Excel)</h2></summary>
                @if ($tampilkan === 'relatif')
                    <p class="sp-bantuan">Sedang menampilkan kekuatan relatif. Kembali ke tab 1RM atau Kalkulator beban di atas.</p>
                @else
                    <a href="{{ $tautan(['tampilkan' => 'relatif', 'gerakan' => null]) }}" class="sp-kartu-ringkas sp-kartu-tautan mt-2">
                        <span class="sp-kartu-ringkas-label">Kekuatan relatif</span>
                        <span class="sp-kartu-ringkas-teks">1RM ÷ berat badan. Membandingkan atlet berbeda ukuran; putra dan putri dipisah lewat penyaring "Putra atau putri".</span>
                    </a>
                @endif
            </details>
        @endif
    @endif
@endsection
