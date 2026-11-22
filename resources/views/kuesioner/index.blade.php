@extends('layouts.app')

@section('title', 'Kuesioner readiness · AMS Sepaktakraw')

@section('content')
    <div class="flex flex-wrap items-center gap-4">
        <h1 class="text-2xl font-semibold">Kuesioner readiness</h1>

        <a href="/kuesioner/create" class="ml-auto rounded bg-slate-900 px-4 py-2 text-sm text-white">
            Buat versi baru
        </a>
    </div>

    <p class="mt-2 max-w-2xl text-sm text-slate-600">
        Tiap perubahan pertanyaan membuat versi baru. Entri harian menyimpan versi yang dipakai saat mengisi,
        jadi data lama tidak pernah tertimpa.
    </p>

    <div class="mt-6 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-slate-600">
                <tr>
                    <th class="px-4 py-3 font-medium">Versi</th>
                    <th class="px-4 py-3 font-medium">Judul</th>
                    <th class="px-4 py-3 font-medium">Pertanyaan</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium">Dikunci</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($questionnaires as $questionnaire)
                    @php($status = $questionnaire->status())
                    <tr class="border-b border-slate-100 last:border-0">
                        <td class="px-4 py-3 font-medium">
                            <a href="/kuesioner/{{ $questionnaire->id }}" class="underline">
                                v{{ $questionnaire->version }}
                            </a>
                        </td>
                        <td class="px-4 py-3">{{ $questionnaire->title }}</td>
                        <td class="px-4 py-3">{{ $questionnaire->questions_count }}</td>
                        <td class="px-4 py-3">
                            <span @class([
                                'rounded px-2 py-1 text-xs',
                                'bg-slate-100 text-slate-700' => $status->value === 'draft',
                                'bg-emerald-100 text-emerald-800' => $status->value === 'aktif',
                                'bg-amber-100 text-amber-900' => $status->value === 'terkunci',
                                'bg-slate-100 text-slate-500' => $status->value === 'arsip',
                            ])>{{ $status->label() }}</span>
                        </td>
                        <td class="px-4 py-3 text-slate-500">
                            {{ $questionnaire->locked_at?->translatedFormat('j M Y H:i') ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-slate-500">
                            Belum ada kuesioner. Buat versi pertama untuk mulai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
