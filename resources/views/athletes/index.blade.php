@extends('layouts.app')

@section('title', 'Master atlet · AMS Sepaktakraw')

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Master atlet</span>
            <h1 class="sp-judul mt-1">{{ $athletes->count() }} atlet</h1>
            <p class="sp-redup mt-1">Identitas memakai kode, tanpa nama asli.</p>
        </div>

        @can('create', App\Models\Athlete::class)
            <a href="/atlet/create" class="sp-tombol sp-tombol-utama ml-auto">Tambah atlet</a>
        @endcan
    </div>

    <section class="sp-kartu sp-gulung mt-6">
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Gender</th>
                    <th>Posisi</th>
                    <th>Usia</th>
                    <th>Tinggi</th>
                    <th>Status</th>
                    <th>Akun</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($athletes as $athlete)
                    <tr>
                        <td class="font-bold">
                            <a href="/atlet/{{ $athlete->id }}">{{ $athlete->code }}</a>
                        </td>
                        <td>{{ $athlete->gender ?? '—' }}</td>
                        <td>{{ $athlete->position ? ucfirst($athlete->position) : '—' }}</td>
                        <td>{{ $athlete->ageOn() ?? '—' }}</td>
                        <td>{{ $athlete->height_cm ? $athlete->height_cm.' cm' : '—' }}</td>
                        <td>
                            @if ($athlete->is_active)
                                <span class="sp-lencana sp-lencana-sukses">Aktif</span>
                            @else
                                <span class="sp-lencana">Nonaktif</span>
                            @endif
                        </td>
                        <td>
                            @if ($athlete->user)
                                <span class="sp-lencana sp-lencana-aksen">Ada</span>
                            @else
                                <span class="text-redup">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-redup">Belum ada atlet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
