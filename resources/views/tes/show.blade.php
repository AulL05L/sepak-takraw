@extends('layouts.app')

@section('title', $sesi->label.' · AMS Sepaktakraw')

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Sesi tes</span>
            <h1 class="sp-judul mt-1">{{ $sesi->label }}</h1>
            <p class="sp-redup mt-1">{{ $sesi->test_date->translatedFormat('l, j F Y') }}</p>
        </div>

        @can('update', $sesi)
            <a href="/tes/{{ $sesi->id }}/edit" class="sp-tombol sp-tombol-kedua sp-tombol-blok ml-auto">Ubah sesi tes</a>
        @endcan
    </div>

    @if ($errors->any())
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="sp-kartu sp-gulung mt-6">
        <h2 class="sp-kepala-bagian">Antropometri</h2>
        <table class="sp-tabel">
            <thead>
                <tr>
                    <th>Atlet</th>
                    <th>Tinggi (cm)</th>
                    <th>Berat (kg)</th>
                    <th>BMI</th>
                    <th>Kategori</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($baris as $b)
                    <tr>
                        <td class="font-bold">
                            <a href="/tes/{{ $sesi->id }}/antropometri/{{ $b->id }}">{{ $b->athlete->code }}</a>
                        </td>
                        <td>{{ $b->height_cm }}</td>
                        <td>{{ number_format((float) $b->weight_kg, 1, ',', '.') }}</td>
                        <td>{{ number_format((float) $b->bmi, 2, ',', '.') }}</td>
                        <td>@include('tes._kategori', ['baris' => $b])</td>
                        <td>
                            @can('update', $b)
                                <a href="/tes/{{ $sesi->id }}/antropometri/{{ $b->id }}/edit">Ubah</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-redup">
                            @if (auth()->user()->role->isAtlet())
                                Kamu belum diukur pada sesi tes ini.
                            @else
                                Belum ada atlet yang diukur pada sesi tes ini.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @can('create', [App\Models\Anthropometric::class, $sesi])
        <section class="sp-kartu mt-6">
            <h2 class="sp-kepala-bagian">Catat antropometri</h2>

            @if ($belumDiukur->isEmpty())
                <p class="sp-bantuan">Semua atlet aktif sudah diukur pada sesi tes ini.</p>
            @else
                <form method="POST" action="/tes/{{ $sesi->id }}/antropometri" class="mt-3 grid gap-4 sm:grid-cols-3">
                    @csrf
                    <div>
                        <label for="athlete_id" class="sp-label-isian">Atlet</label>
                        <select id="athlete_id" name="athlete_id" required>
                            <option value="">Pilih atlet</option>
                            @foreach ($belumDiukur as $atlet)
                                <option value="{{ $atlet->id }}" @selected((string) old('athlete_id') === (string) $atlet->id)>{{ $atlet->code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="height_cm" class="sp-label-isian">Tinggi (cm)</label>
                        <input type="number" id="height_cm" name="height_cm" required inputmode="numeric"
                               min="120" max="230" step="1" value="{{ old('height_cm') }}">
                    </div>
                    <div>
                        <label for="weight_kg" class="sp-label-isian">Berat (kg)</label>
                        <input type="number" id="weight_kg" name="weight_kg" required inputmode="decimal"
                               min="30" max="200" step="0.1" value="{{ old('weight_kg') }}">
                    </div>
                    <div class="sm:col-span-3">
                        <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan antropometri</button>
                    </div>
                </form>
            @endif
        </section>
    @endcan
@endsection
