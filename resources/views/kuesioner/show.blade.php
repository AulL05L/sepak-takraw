@extends('layouts.app')

@section('title', 'Kuesioner v'.$questionnaire->version.' · AMS Sepaktakraw')

@php($status = $questionnaire->status())

@section('content')
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-semibold">Kuesioner v{{ $questionnaire->version }}</h1>
        <span class="rounded bg-slate-100 px-2 py-1 text-xs text-slate-700">{{ $status->label() }}</span>

        @can('update', $questionnaire)
            <a href="/kuesioner/{{ $questionnaire->id }}/edit"
               class="ml-auto rounded border border-slate-300 px-4 py-2 text-sm">Ubah draft</a>
        @endcan
    </div>

    <p class="mt-2 text-sm text-slate-600">{{ $questionnaire->title }}</p>

    @if ($status->value === 'draft' && $questionnaire->version > 1)
        <div class="mt-6 rounded border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-medium">Menerbitkan versi ini membuat baseline dihitung dari nol</p>
            <p class="mt-1">
                Baseline tiap atlet terikat pada versi kuesioner, karena skor dari daftar pertanyaan yang
                berbeda bukan besaran yang sama. Setelah versi ini terbit, status warna tidak tersedia
                sampai terkumpul 14 entri baru, sekitar dua minggu.
            </p>
        </div>
    @endif

    <div class="mt-6 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-slate-600">
                <tr>
                    <th class="px-4 py-3 font-medium">#</th>
                    <th class="px-4 py-3 font-medium">Pertanyaan</th>
                    <th class="px-4 py-3 font-medium">Skala</th>
                    <th class="px-4 py-3 font-medium">Arah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($questionnaire->questions as $question)
                    <tr class="border-b border-slate-100 last:border-0">
                        <td class="px-4 py-3 text-slate-500">{{ $question->order }}</td>
                        <td class="px-4 py-3">{{ $question->text }}</td>
                        <td class="px-4 py-3">{{ $question->scale_min }}–{{ $question->scale_max }}</td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $question->higher_is_better ? 'Makin tinggi makin baik' : 'Makin tinggi makin buruk' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-6 flex flex-wrap items-center gap-3">
        @can('publish', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}/terbitkan">
                @csrf
                <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm text-white">
                    Terbitkan versi ini
                </button>
            </form>
        @endcan

        @can('lock', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}/kunci"
                  data-confirm="Setelah dikunci, versi ini tidak bisa diubah lagi dan tidak bisa dibuka kembali. Lanjutkan?">
                @csrf
                <button type="submit" class="rounded border border-amber-400 px-4 py-2 text-sm text-amber-900">
                    Kunci untuk pengambilan data
                </button>
            </form>
        @endcan

        @can('newVersion', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}/versi-baru">
                @csrf
                <button type="submit" class="rounded border border-slate-300 px-4 py-2 text-sm">
                    Salin jadi draft baru
                </button>
            </form>
        @endcan

        @can('delete', $questionnaire)
            <form method="POST" action="/kuesioner/{{ $questionnaire->id }}"
                  data-confirm="Hapus draft ini?">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm text-rose-700 underline">Hapus draft</button>
            </form>
        @endcan
    </div>

    @if ($status->value === 'terkunci')
        <p class="mt-6 text-sm text-slate-500">
            Dikunci {{ $questionnaire->locked_at->translatedFormat('j F Y H:i') }}.
            Perubahan hanya bisa lewat versi baru.
        </p>
    @endif
@endsection
