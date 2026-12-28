@extends('layouts.app')

@section('title', 'Uji efektivitas · '.config('app.name'))

@php
    $waktu = function (?float $detik): string {
        if ($detik === null) {
            return '–';
        }

        return $detik < 90 ? number_format($detik, 0, ',', '.').' detik' : number_format($detik / 60, 1, ',', '.').' menit';
    };
@endphp

@section('content')
    <span class="sp-kicker">Riset &amp; pengaturan</span>
    <h1 class="sp-judul mt-1">Uji efektivitas</h1>
    <p class="sp-bantuan">
        Waktu website dicatat otomatis: formulir dari dibuka sampai tersimpan, laporan dari diminta sampai tersusun.
        Waktu cara manual (kertas dan Excel) masih contoh sampai diukur di PPLM; pelatih fisik bisa menggantinya.
        Isi formulir tidak ikut tercatat.
    </p>

    @if ($errors->any())
        <div class="sp-pesan sp-pesan-galat mt-4">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('efektivitas.update') }}" class="mt-6">
        @csrf
        @method('PUT')
        <div class="sp-kartu sp-gulung">
            <table class="sp-tabel">
                <thead>
                    <tr>
                        <th scope="col">Proses</th>
                        <th scope="col">Catatan</th>
                        <th scope="col">Website (rata-rata)</th>
                        <th scope="col">Cara manual</th>
                        <th scope="col">Lebih cepat</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($baris as $k => $b)
                        <tr>
                            <td><strong>{{ $b['nama'] }}</strong> <small class="sp-redup">{{ $b['per'] }}</small></td>
                            <td>{{ $b['n'] }}</td>
                            <td>{{ $waktu($b['web']) }}</td>
                            <td>
                                @if ($boleh)
                                    <label class="sr-only" for="manual-{{ $k }}">Waktu manual {{ $b['nama'] }}, menit</label>
                                    <span class="sp-efektif-manual">
                                        <input id="manual-{{ $k }}" type="number" name="manual[{{ $k }}]" min="0.1" step="0.5"
                                               value="{{ old('manual.'.$k, round($b['manual'] / 60, 1)) }}"> menit
                                    </span>
                                @else
                                    {{ $waktu($b['manual']) }}
                                @endif
                                @unless ($b['diubah'])<small class="sp-redup">contoh</small>@endunless
                            </td>
                            <td>
                                @if ($b['hemat'] === null)
                                    <span class="sp-redup">belum ada catatan</span>
                                @else
                                    <strong>{{ round($b['hemat'] * 100) }}%</strong>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($boleh)
            <button type="submit" class="sp-tombol sp-tombol-utama mt-4">Simpan waktu manual</button>
        @endif
    </form>
@endsection
