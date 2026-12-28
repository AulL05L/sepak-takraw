@extends('layouts.app')

@section('title', 'Kuesioner v'.$questionnaire->version.' · '.config('app.name'))

@php
    $status = $questionnaire->status();
    $lencana = [
        'draft' => 'sp-lencana',
        'aktif' => 'sp-lencana sp-lencana-sukses',
        'terkunci' => 'sp-lencana sp-lencana-aksen',
        'arsip' => 'sp-lencana',
    ][$status->value];
@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Kesiapan</span>
            <h1 class="sp-judul mt-1">
                Kuesioner v{{ $questionnaire->version }}
                <span class="{{ $lencana }} align-middle">{{ $status->label() }}</span>
            </h1>
            <p class="sp-redup mt-1">{{ $questionnaire->title }}</p>
        </div>

        @can('update', $questionnaire)
            <a href="/kuesioner/{{ $questionnaire->id }}/edit" class="sp-tombol sp-tombol-kedua ml-auto">
                Ubah draft
            </a>
        @endcan
    </div>

    @if ($status->value === 'draft' && $questionnaire->version > 1)
        <div class="sp-pesan sp-pesan-ingat mt-6 max-w-2xl">
            <p class="font-bold">Menerbitkan versi ini membuat kebiasaan atlet dihitung dari nol</p>
            <p class="mt-1 text-redup">
                Data kebiasaan (baseline) tiap atlet terikat pada versi kuesioner, karena skor dari daftar pertanyaan yang
                berbeda bukan besaran yang sama. Setelah versi ini terbit, status warna tidak tersedia
                sampai terkumpul 14 entri baru, sekitar dua minggu.
            </p>
        </div>
    @endif

    <section class="sp-kartu sp-gulung mt-6">
        <h2 class="sp-kepala-bagian">Pertanyaan</h2>
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Pertanyaan</th>
                    <th>Skala</th>
                    <th>Arah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($questionnaire->questions as $question)
                    <tr>
                        <td class="text-redup">{{ $question->order }}</td>
                        <td>{{ $question->text }}</td>
                        <td>
                            {{ $question->scale_min }}–{{ $question->scale_max }}
                            @if ($question->label_min || $question->label_max)
                                <small class="sp-redup">{{ $question->label_min }} → {{ $question->label_max }}</small>
                            @endif
                        </td>
                        <td class="text-redup">
                            {{ $question->higher_is_better ? 'Makin tinggi makin baik' : 'Makin tinggi makin buruk' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="mt-6 flex flex-wrap items-center gap-3">
        @can('publish', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}/terbitkan">
                @csrf
                <button type="submit" class="sp-tombol sp-tombol-utama">Terbitkan versi ini</button>
            </form>
        @endcan

        @can('lock', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}/kunci"
                  data-confirm="Setelah dikunci, versi ini tidak bisa diubah lagi dan tidak bisa dibuka kembali. Lanjutkan?">
                @csrf
                <button type="submit" class="sp-tombol sp-tombol-kedua">Kunci untuk pengambilan data</button>
            </form>
        @endcan

        @can('newVersion', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}/versi-baru">
                @csrf
                <button type="submit" class="sp-tombol">Salin jadi draft baru</button>
            </form>
        @endcan

        @can('delete', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}"
                  data-confirm="Hapus draft ini?">
                @csrf
                @method('DELETE')
                <button type="submit" class="sp-tautan-bahaya">Hapus draft</button>
            </form>
        @endcan
    </div>

    @if ($status->value === 'terkunci')
        <p class="sp-redup mt-6">
            Dikunci {{ $questionnaire->locked_at->translatedFormat('j F Y H:i') }}.
            Perubahan hanya bisa lewat versi baru.
        </p>
    @endif
@endsection
