@extends('layouts.app')

@section('title', 'Atlet '.$athlete->code.' · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Atlet</span>
            <h1 class="sp-judul mt-1">{{ $athlete->code }}</h1>
            <p class="sp-redup mt-1">
                {{ $athlete->is_active ? 'Aktif' : 'Nonaktif' }}
                @if ($athlete->position) &middot; {{ ucfirst($athlete->position) }} @endif
            </p>
        </div>

        <a href="/atlet/{{ $athlete->id }}/detail" class="sp-tombol sp-tombol-kedua ml-auto">Grafik &amp; detail</a>

        @can('createOnBehalf', [\App\Models\ReadinessEntry::class, $athlete])
            <a href="/readiness/atlet/{{ $athlete->id }}" class="sp-tombol sp-tombol-kedua">Isi readiness</a>
        @endcan

        @can('update', $athlete)
            <a href="/atlet/{{ $athlete->id }}/edit" class="sp-tombol sp-tombol-kedua">Ubah</a>
        @endcan
    </div>

    @if (session('initial_password'))
        <div class="sp-pesan sp-pesan-ingat mt-6">
            <p class="font-bold">Sandi awal, tampil sekali saja</p>
            <p class="mt-1">
                Serahkan ke atlet lewat jalur pribadi:
                <code class="rounded bg-latar px-2 py-1 font-mono text-aksen">{{ session('initial_password') }}</code>
            </p>
            <p class="mt-1 text-redup">Atlet wajib menggantinya saat login pertama.</p>
        </div>
    @endif

    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sp-kartu-angka">
            <span class="sp-label">Usia</span>
            <span class="sp-nilai">{{ $athlete->ageOn() ?? '—' }}</span>
            <span class="sp-sub">{{ $athlete->birth_date?->translatedFormat('j M Y') ?? 'tanggal lahir belum diisi' }}</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-label">Tinggi</span>
            <span class="sp-nilai">{{ $athlete->height_cm ?? '—' }}</span>
            <span class="sp-sub">cm</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-label">Gender</span>
            <span class="sp-nilai">{{ $athlete->gender ?? '—' }}</span>
            <span class="sp-sub">{{ $athlete->gender === 'P' ? 'putri' : ($athlete->gender === 'L' ? 'putra' : 'belum diisi') }}</span>
        </div>
        <div class="sp-kartu-angka" data-keadaan="{{ $athlete->requiresGuardianConsent() && ! $athlete->consent?->guardian_consent ? 'perhatian' : 'aman' }}">
            <span class="sp-label">Persetujuan wali</span>
            <span class="sp-nilai">
                @if ($athlete->requiresGuardianConsent())
                    {{ $athlete->consent?->guardian_consent ? 'Ada' : 'Belum' }}
                @else
                    Tidak wajib
                @endif
            </span>
            <span class="sp-sub">{{ $athlete->requiresGuardianConsent() ? 'di bawah 18 tahun' : '18 tahun atau lebih' }}</span>
        </div>
    </div>

    @can('createAccount', $athlete)
        <section class="sp-kartu mt-6">
            <h2 class="sp-kepala-bagian">Akun</h2>

            @if ($athlete->user)
                <p class="text-sm">
                    {{ $athlete->user->email }}
                    @if ($athlete->user->must_change_password)
                        <span class="sp-lencana sp-lencana-aksen">belum ganti sandi awal</span>
                    @endif
                </p>
            @else
                @if ($errors->any())
                    <div class="sp-pesan sp-pesan-galat mb-3">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="/atlet/{{ $athlete->id }}/akun"
                      class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="email" class="sp-label-isian">Email akun</label>
                        <input id="email" name="email" type="email" required value="{{ old('email') }}">
                    </div>
                    <button type="submit" class="sp-tombol sp-tombol-utama">Buat akun</button>
                </form>
            @endif
        </section>
    @endcan

    @can('delete', $athlete)
        @if ($athlete->is_active)
            <form method="POST" action="/atlet/{{ $athlete->id }}" class="mt-6 flex items-center gap-3"
                  data-confirm="Nonaktifkan atlet {{ $athlete->code }}? Data dan riwayatnya tetap tersimpan.">
                @csrf
                @method('DELETE')
                <button type="submit" class="sp-tautan-bahaya">Nonaktifkan atlet</button>
                <span class="sp-redup">Data dan riwayatnya tetap tersimpan.</span>
            </form>
        @endif
    @endcan
@endsection
