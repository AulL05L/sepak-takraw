@extends('layouts.app')

@section('title', 'Master atlet · AMS Sepaktakraw')

@section('content')
    <div class="flex flex-wrap items-center gap-4">
        <h1 class="text-2xl font-semibold">Master atlet</h1>

        @can('create', App\Models\Athlete::class)
            <a href="/atlet/create" class="ml-auto rounded bg-slate-900 px-4 py-2 text-sm text-white">
                Tambah atlet
            </a>
        @endcan
    </div>

    <p class="mt-2 text-sm text-slate-600">
        {{ $athletes->count() }} atlet. Identitas memakai kode, tanpa nama asli.
    </p>

    <div class="mt-6 overflow-x-auto rounded border border-slate-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-slate-600">
                <tr>
                    <th class="px-4 py-3 font-medium">Kode</th>
                    <th class="px-4 py-3 font-medium">Gender</th>
                    <th class="px-4 py-3 font-medium">Posisi</th>
                    <th class="px-4 py-3 font-medium">Usia</th>
                    <th class="px-4 py-3 font-medium">Tinggi</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium">Akun</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($athletes as $athlete)
                    <tr class="border-b border-slate-100 last:border-0">
                        <td class="px-4 py-3 font-medium">
                            <a href="/atlet/{{ $athlete->id }}" class="underline">{{ $athlete->code }}</a>
                        </td>
                        <td class="px-4 py-3">{{ $athlete->gender ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $athlete->position ? ucfirst($athlete->position) : '—' }}</td>
                        <td class="px-4 py-3">{{ $athlete->ageOn() ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $athlete->height_cm ? $athlete->height_cm.' cm' : '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($athlete->is_active)
                                <span class="text-emerald-700">Aktif</span>
                            @else
                                <span class="text-slate-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $athlete->user ? 'Ada' : '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-slate-500">Belum ada atlet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
