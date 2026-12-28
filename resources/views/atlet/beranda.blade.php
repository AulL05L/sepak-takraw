@extends('layouts.app')

@section('title', 'Hari ini · '.config('app.name'))

@php
    $simbol = ['merah' => '◆', 'kuning' => '▲', 'hijau' => '●', 'belum_ada_baseline' => '◇'];
    $kelasStatus = ['merah' => 'sp-lencana-merah', 'kuning' => 'sp-lencana-kuning', 'hijau' => 'sp-lencana-hijau', 'belum_ada_baseline' => ''];
    $skor = fn ($v) => number_format((float) $v, 2, ',', '.');
    $status = $hariIni?->status;
    $terisi = collect($tujuhHari)->whereNotNull('status')->count();
@endphp

@section('content')
    <p class="sp-konteks">{{ $tanggal->translatedFormat('l, j F Y') }} &middot; {{ $atlet->label }}</p>

    {{-- Tugas pertama: kesiapan harian. Satu pertanyaan, satu tombol. --}}
    <section class="sp-hero-hari mt-4" aria-labelledby="judul-tugas">
        @if ($hariIni === null)
            <span class="sp-lencana">○ Belum diisi</span>
            <h1 id="judul-tugas" class="sp-hero-hari-judul">Kesiapan hari ini belum diisi</h1>
            <p class="sp-hero-hari-kalimat">
                Isi sebelum latihan, sekitar satu menit. Pelatih memakai jawabanmu untuk menyesuaikan latihan hari ini.
            </p>
            <div class="sp-hero-hari-aksi">
                <a href="{{ route('readiness.create') }}" class="sp-tombol sp-tombol-utama">Isi kesiapan sekarang</a>
            </div>
        @else
            <span class="sp-lencana {{ $kelasStatus[$status->value] ?? '' }}">
                {{ $simbol[$status->value] ?? '' }} {{ $status->label() }}
            </span>
            <h1 id="judul-tugas" class="sp-hero-hari-judul">Kesiapan hari ini sudah diisi</h1>
            <p class="sp-hero-hari-kalimat">
                Diisi pukul {{ $hariIni->created_at->timezone(config('app.timezone'))->format('H.i') }}
                @if ($hariIni->score !== null)
                    &middot; skor {{ $skor($hariIni->score) }}
                @endif
                &middot; status dibandingkan dengan kebiasaanmu sendiri, bukan dengan atlet lain.
            </p>
        @endif
    </section>

    @include('readiness._ambang-sementara')

    @if ($arah !== null)
        <div class="mt-5">@include('pemulihan._arah', ['arah' => $arah])</div>
    @endif

    <div class="sp-grid-dua mt-5">
        {{-- Tugas kedua: RPE latihan yang ia hadiri. --}}
        <section class="sp-kartu-ringkas" aria-labelledby="judul-rpe">
            <span id="judul-rpe" class="sp-kartu-ringkas-label">RPE latihan</span>
            @if ($rpeTertunda->isEmpty())
                <strong class="sp-kartu-ringkas-nilai sp-teks-hijau">● Semua sudah diisi</strong>
                <p class="sp-kartu-ringkas-sub">Tidak ada sesi {{ $hariRpe }} hari terakhir yang menunggu RPE-mu.</p>
            @else
                <strong class="sp-kartu-ringkas-nilai">{{ $rpeTertunda->count() }} sesi menunggu RPE</strong>
                <ul class="sp-daftar-tugas">
                    @foreach ($rpeTertunda as $p)
                        <li>
                            <a href="{{ route('latihan.show', $p->session) }}">
                                <span>{{ $p->session->session_date->translatedFormat('D, j M') }} &middot; {{ ucfirst($p->session->label) }}</span>
                                <span class="sp-tautan-profil">Isi RPE ›</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="sp-kartu-ringkas-sub">RPE = seberat apa latihan terasa, 1 sampai 10. Isi setelah latihan selesai.</p>
            @endif
        </section>

        {{-- Tujuh hari terakhir: kebiasaan mengisi dan statusnya. --}}
        <section class="sp-kartu-ringkas" aria-labelledby="judul-tujuh">
            <span id="judul-tujuh" class="sp-kartu-ringkas-label">7 hari terakhir</span>
            <strong class="sp-kartu-ringkas-nilai">{{ $terisi }} dari 7 hari diisi</strong>
            <ol class="sp-hari-deret">
                @foreach ($tujuhHari as $h)
                    @php $s = $h['status']?->value; @endphp
                    <li data-status="{{ $s ?? 'kosong' }}"
                        title="{{ $h['tanggal']->translatedFormat('l, j M') }}: {{ $h['status']?->label() ?? 'belum mengisi' }}">
                        <span class="sp-hari-deret-tanda" aria-hidden="true">{{ $s ? $simbol[$s] : '–' }}</span>
                        <span class="sp-hari-deret-tgl">{{ $h['tanggal']->translatedFormat('D') }}</span>
                        <span class="sr-only">{{ $h['tanggal']->translatedFormat('j M') }}: {{ $h['status']?->label() ?? 'belum mengisi' }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="sp-kartu-ringkas-sub">● hijau · ▲ kuning · ◆ merah · ◇ belum ada data awal · – belum mengisi</p>
        </section>
    </div>

    <section class="mt-6" aria-labelledby="judul-data-saya">
        <h2 id="judul-data-saya" class="sp-hari-subjudul">Data saya</h2>
        <div class="sp-grid-dua mt-3">
            <a href="{{ route('athletes.detail', $atlet) }}" class="sp-kartu-ringkas sp-kartu-tautan">
                <span class="sp-kartu-ringkas-label">Profil & grafik</span>
                <span class="sp-kartu-ringkas-teks">Kesiapan 14 hari, beban latihan, dan perkembangan hasil tesmu dibanding target.</span>
            </a>
            <a href="{{ route('tes.index') }}" class="sp-kartu-ringkas sp-kartu-tautan">
                <span class="sp-kartu-ringkas-label">Hasil tes</span>
                <span class="sp-kartu-ringkas-teks">Nilai tiap sesi tes fisik yang sudah kamu ikuti.</span>
            </a>
        </div>
    </section>
@endsection
