@extends('layouts.app')

@section('title', 'Sesi latihan · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Sesi latihan &middot; {{ $sesi->label }}</span>
            <h1 class="sp-judul mt-1">{{ $sesi->session_date->translatedFormat('l, j F Y') }}</h1>
            <p class="sp-redup mt-1">{{ $sesi->duration_minutes }} menit</p>
        </div>

        @can('update', $sesi)
            <a href="/latihan/{{ $sesi->id }}/edit" class="sp-tombol sp-tombol-kedua sp-tombol-blok ml-auto">Ubah sesi</a>
        @endcan
    </div>

    @if ($sesi->notes)
        <p class="sp-kartu mt-4">{{ $sesi->notes }}</p>
    @endif

    @if ($errors->any())
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="sp-kartu sp-gulung mt-6">
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>Atlet</th>
                    <th>Kehadiran</th>
                    <th>RPE</th>
                    <th>Beban (AU)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($partisipasi as $p)
                    <tr>
                        <td class="font-bold">{{ $p->athlete->code }}</td>
                        <td>
                            @if ($p->attendance->countsAsPresent())
                                <span class="sp-lencana sp-lencana-sukses">{{ $p->attendance->label() }}</span>
                            @else
                                <span class="sp-lencana">{{ $p->attendance->label() }}</span>
                            @endif
                        </td>
                        <td>
                            @can('updateRpe', [App\Models\TrainingSession::class, $p])
                                @if ($p->attendance->countsAsPresent())
                                    <form method="POST" action="/latihan/{{ $sesi->id }}/partisipasi/{{ $p->id }}" class="flex items-end gap-2">
                                        @csrf
                                        @method('PUT')
                                        <div>
                                            <label for="rpe-{{ $p->id }}" class="sp-label-isian">RPE saya (1 sampai 10)</label>
                                            <select id="rpe-{{ $p->id }}" name="rpe" required>
                                                <option value="">Pilih</option>
                                                @foreach (range(1, 10) as $nilai)
                                                    <option value="{{ $nilai }}" @selected($p->rpe === $nilai)>{{ $nilai }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <button type="submit" class="sp-tombol sp-tombol-utama">Simpan</button>
                                    </form>
                                @else
                                    —
                                @endif
                            @else
                                {{ $p->rpe ?? '—' }}
                            @endcan
                        </td>
                        <td>{{ $p->load_au ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endsection
