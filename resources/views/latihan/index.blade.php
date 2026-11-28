@extends('layouts.app')

@section('title', 'Sesi latihan · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Sesi latihan</span>
            <h1 class="sp-judul mt-1">{{ $sesi->total() }} sesi</h1>
        </div>

        @can('create', App\Models\TrainingSession::class)
            <a href="/latihan/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Catat sesi</a>
        @endcan
    </div>

    <section class="sp-kartu sp-gulung mt-6">
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Jenis</th>
                    <th>Durasi</th>
                    <th>Hadir</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sesi as $item)
                    <tr>
                        <td class="font-bold">
                            <a href="/latihan/{{ $item->id }}">{{ $item->session_date->translatedFormat('D, j M Y') }}</a>
                        </td>
                        <td>{{ $item->label }}</td>
                        <td>{{ $item->duration_minutes }} menit</td>
                        <td>
                            @if ($bolehTim)
                                {{ $item->hadir_count }} dari {{ $item->participations_count }}
                            @else
                                {{-- Kedua angka menghitung seluruh skuad; atlet tidak melihatnya (lihat show). --}}
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center text-redup">Belum ada sesi latihan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $sesi->links() }}</div>
@endsection
