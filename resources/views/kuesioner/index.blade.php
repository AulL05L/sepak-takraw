@extends('layouts.app')

@section('title', 'Kuesioner readiness · '.config('app.name'))

@php
    $lencana = [
        'draft' => 'sp-lencana',
        'aktif' => 'sp-lencana sp-lencana-sukses',
        'terkunci' => 'sp-lencana sp-lencana-aksen',
        'arsip' => 'sp-lencana',
    ];
@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Readiness</span>
            <h1 class="sp-judul mt-1">Kuesioner</h1>
            <p class="sp-redup mt-1 max-w-xl">
                Tiap perubahan pertanyaan membuat versi baru. Entri harian menyimpan versi yang dipakai
                saat mengisi, jadi data lama tidak pernah tertimpa.
            </p>
        </div>

        <a href="/kuesioner/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Buat versi baru</a>
    </div>

    <section class="sp-kartu sp-gulung mt-6">
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>Versi</th>
                    <th>Judul</th>
                    <th>Pertanyaan</th>
                    <th>Status</th>
                    <th>Dikunci</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($questionnaires as $questionnaire)
                    @php($status = $questionnaire->status())
                    <tr>
                        <td class="font-bold">
                            <a href="/kuesioner/{{ $questionnaire->id }}">v{{ $questionnaire->version }}</a>
                        </td>
                        <td>{{ $questionnaire->title }}</td>
                        <td>{{ $questionnaire->questions_count }}</td>
                        <td><span class="{{ $lencana[$status->value] }}">{{ $status->label() }}</span></td>
                        <td class="text-redup">
                            {{ $questionnaire->locked_at?->translatedFormat('j M Y H:i') ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-redup">
                            Belum ada kuesioner. Buat versi pertama untuk mulai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
