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

    @if ($bolehTim && $ringkas !== null)
        @include('latihan._ringkas')
    @endif

    {{--
        Rumusnya ditulis di layar, bukan disembunyikan di kode.

        Aturan pokok sistem ini: tiap angka harus bisa dihitung ulang dengan
        tangan dan hasilnya sama. Contohnya diambil dari baris NYATA di sesi
        ini — milik pembacanya sendiri kalau ia atlet — jadi yang membaca bisa
        memeriksa rumusnya pada data yang sedang ia lihat, bukan pada contoh
        karangan.
    --}}
    @php
        $contohBaris = $partisipasi->first(fn ($p) => $p->rpe !== null && $p->load_au !== null);
    @endphp
    <section class="sp-kartu sp-rumus mt-6" aria-labelledby="judul-rumus">
        <h2 id="judul-rumus" class="sp-kepala-bagian">Cara beban dihitung</h2>
        <p class="sp-rumus-baris"><strong>Beban (AU) = durasi sesi (menit) × RPE atlet</strong></p>
        @if ($contohBaris !== null)
            <p class="sp-bantuan">
                Dari sesi ini: {{ $contohBaris->athlete->code }} mengisi RPE {{ $contohBaris->rpe }},
                sesinya {{ $sesi->duration_minutes }} menit, jadi
                {{ $sesi->duration_minutes }} × {{ $contohBaris->rpe }} =
                <strong>{{ number_format($contohBaris->load_au, 0, ',', '.') }} AU</strong>.
            </p>
        @else
            <p class="sp-bantuan">
                Belum ada RPE yang masuk di sesi ini, jadi belum ada beban yang bisa dihitung.
                Beban muncul begitu atlet yang hadir mengisi RPE-nya.
            </p>
        @endif
        <p class="sp-bantuan">
            AU singkatan dari <em>arbitrary unit</em>: satuan tanpa dimensi yang hanya berarti
            dibandingkan dengan beban sesi lain pada atlet yang sama. Durasi dipakai apa adanya dari
            sesi, bukan dari lama tiap atlet berlatih.
        </p>
    </section>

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
