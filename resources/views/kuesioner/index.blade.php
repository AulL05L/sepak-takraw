@extends('layouts.app')

@section('title', 'Kuesioner readiness · '.config('app.name'))

@php
    $lencana = [
        'draft' => 'sp-lencana',
        'aktif' => 'sp-lencana sp-lencana-aktif',
        'terkunci' => 'sp-lencana sp-lencana-aksen',
        'arsip' => 'sp-lencana',
    ];
    $simbolStatus = ['aktif' => '● ', 'draft' => '', 'terkunci' => '', 'arsip' => ''];
    $f1 = fn (float $v) => number_format($v, 1, ',', '.');
@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Kesiapan harian</span>
            <h1 class="sp-judul mt-1">Kuesioner</h1>
            <p class="sp-bantuan sp-bantuan-lebar mt-1">
                Pertanyaan yang diisi atlet tiap hari. Skor kesiapan dihitung dari jawaban ini.
            </p>
        </div>

        <a href="/kuesioner/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Buat versi baru</a>
    </div>

    <p class="sp-catatan-info mt-4">
        <span aria-hidden="true">ⓘ</span>
        Mengubah pertanyaan membuat versi baru. Skor dan jawaban lama tetap aman dan tetap memakai versi lamanya.
    </p>

    <section class="sp-kartu sp-gulung mt-3 p-0">
        <table class="sp-tabel sp-tabel-atlet">
            <thead>
                <tr>
                    <th scope="col">Versi</th>
                    <th scope="col">Judul</th>
                    <th scope="col">Pertanyaan</th>
                    <th scope="col">Status</th>
                    <th scope="col">Terkunci</th>
                    <th scope="col"><span class="sr-only">Buka</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($questionnaires as $questionnaire)
                    @php($status = $questionnaire->status())
                    <tr>
                        <td>
                            <span class="sp-tabel-atlet-kode">v{{ $questionnaire->version }}</span>
                        </td>
                        <td class="font-bold">{{ $questionnaire->title }}</td>
                        <td>{{ $questionnaire->questions_count }}</td>
                        <td><span class="{{ $lencana[$status->value] }}">{{ $simbolStatus[$status->value] }}{{ $status->label() }}</span></td>
                        <td class="text-redup">
                            {{ $questionnaire->locked_at?->translatedFormat('j M Y H:i') ?? 'Belum' }}
                        </td>
                        <td class="text-right">
                            <a href="/kuesioner/{{ $questionnaire->id }}" class="sp-tautan-profil">Lihat pertanyaan ›</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-redup">
                            Belum ada kuesioner. Buat versi pertama untuk mulai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <details class="sp-penjelasan mt-6">
    <summary>Cara menghitung skor dan ambang warna</summary>
    <div class="sp-grid-dua">
        <section class="sp-kartu-ringkas" aria-labelledby="judul-cara-skor">
            <span id="judul-cara-skor" class="sp-kartu-ringkas-label">Cara menghitung skor</span>
            <p class="sp-kartu-ringkas-teks">
                Rata-rata semua jawaban, setelah pertanyaan yang "semakin tinggi lebih buruk" dibalik arahnya.
                Lalu dibandingkan dengan kebiasaan atlet itu sendiri ({{ $aturan['jendela'] }} hari terakhir,
                minimal {{ $aturan['minimal'] }} isian) sebagai z-score.
            </p>
            <p class="sp-kartu-ringkas-sub">Skor ini yang muncul di halaman Hari ini.</p>
        </section>

        <section class="sp-kartu-ringkas" aria-labelledby="judul-ambang">
            <span id="judul-ambang" class="sp-kartu-ringkas-label">Ambang warna{{ $aturan['berujukan'] ? '' : ' (sementara)' }}</span>
            <p class="sp-kartu-ringkas-teks">
                <span class="sp-teks-merah">◆ Merah</span>: z ≤ {{ $f1($aturan['z_merah']) }} &middot;
                <span class="sp-teks-kuning">▲ Kuning</span>: z ≤ {{ $f1($aturan['z_kuning']) }} &middot;
                <span class="sp-teks-hijau">● Hijau</span>: di atasnya.
                Status akhir adalah yang terburuk dari z-score, jawaban paling buruk (nilai terburuk skala = merah,
                satu di atasnya = kuning), dan keluhan fisik.
            </p>
            <p class="sp-kartu-ringkas-sub">
                {{ $aturan['berujukan'] ? 'Sudah berujukan.' : 'Ambang masih contoh untuk uji coba (demo).' }}
                Atlet dengan isian kurang dari {{ $aturan['minimal'] }} berstatus "Belum ada baseline".
            </p>
        </section>
    </div>
    </details>
@endsection
