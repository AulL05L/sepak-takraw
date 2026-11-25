@extends('layouts.app')

@section('title', 'Sesi tes · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Sesi tes</span>
            <h1 class="sp-judul mt-1">{{ $sesi->total() }} sesi</h1>
        </div>

        @can('create', App\Models\TestSession::class)
            <a href="/tes/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Buat sesi tes</a>
        @endcan
    </div>

    <section class="sp-kartu sp-gulung mt-6">
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Nama</th>
                    @foreach ($kolom as $k)
                        <th>{{ $k['judul'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($sesi as $item)
                    <tr>
                        <td class="font-bold">
                            <a href="/tes/{{ $item->id }}">{{ $item->test_date->translatedFormat('D, j M Y') }}</a>
                        </td>
                        <td>{{ $item->label }}</td>
                        @foreach ($kolom as $k)
                            <td>{{ $k['jumlah'][$item->id] ?? 0 }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 2 + count($kolom) }}" class="text-center text-redup">Belum ada sesi tes.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $sesi->links() }}</div>
@endsection
