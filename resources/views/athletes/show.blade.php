@extends('layouts.app')

@section('title', 'Atlet '.$athlete->code.' · AMS Sepaktakraw')

@section('content')
    <div class="flex flex-wrap items-center gap-4">
        <h1 class="text-2xl font-semibold">Atlet {{ $athlete->code }}</h1>

        @can('update', $athlete)
            <a href="/atlet/{{ $athlete->id }}/edit" class="ml-auto rounded border border-slate-300 px-4 py-2 text-sm">
                Ubah
            </a>
        @endcan
    </div>

    @if (session('initial_password'))
        <div class="mt-6 rounded border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-medium">Sandi awal, tampil sekali saja</p>
            <p class="mt-1">
                Serahkan ke atlet lewat jalur pribadi:
                <code class="rounded bg-white px-2 py-1 font-mono">{{ session('initial_password') }}</code>
            </p>
            <p class="mt-1 text-amber-800">Atlet wajib menggantinya saat login pertama.</p>
        </div>
    @endif

    <dl class="mt-6 grid gap-4 rounded border border-slate-200 bg-white px-4 py-4 text-sm sm:grid-cols-2">
        <div>
            <dt class="text-slate-500">Gender</dt>
            <dd class="mt-1">{{ $athlete->gender ?? 'Belum diisi' }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">Posisi</dt>
            <dd class="mt-1">{{ $athlete->position ? ucfirst($athlete->position) : 'Belum diisi' }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">Tanggal lahir</dt>
            <dd class="mt-1">
                {{ $athlete->birth_date?->translatedFormat('j F Y') ?? 'Belum diisi' }}
                @if ($athlete->ageOn())
                    <span class="text-slate-500">({{ $athlete->ageOn() }} tahun)</span>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-slate-500">Tinggi</dt>
            <dd class="mt-1">{{ $athlete->height_cm ? $athlete->height_cm.' cm' : 'Belum diisi' }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">Status</dt>
            <dd class="mt-1">{{ $athlete->is_active ? 'Aktif' : 'Nonaktif' }}</dd>
        </div>
        <div>
            <dt class="text-slate-500">Persetujuan wali</dt>
            <dd class="mt-1">
                @if ($athlete->requiresGuardianConsent())
                    {{ $athlete->consent?->guardian_consent ? 'Sudah ada' : 'Wajib, belum ada' }}
                @else
                    Tidak wajib (18 tahun atau lebih)
                @endif
            </dd>
        </div>
    </dl>

    @can('createAccount', $athlete)
        <section class="mt-8">
            <h2 class="text-lg font-semibold">Akun</h2>

            @if ($athlete->user)
                <p class="mt-2 text-sm text-slate-600">
                    Akun sudah ada: {{ $athlete->user->email }}
                    @if ($athlete->user->must_change_password)
                        <span class="text-amber-700">(belum ganti sandi awal)</span>
                    @endif
                </p>
            @else
                @if ($errors->any())
                    <div class="mt-2 rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="/atlet/{{ $athlete->id }}/akun" class="mt-2 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="email" class="block text-sm font-medium">Email akun</label>
                        <input id="email" name="email" type="email" required value="{{ old('email') }}"
                               class="mt-1 rounded border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm text-white">Buat akun</button>
                </form>
            @endif
        </section>
    @endcan

    @can('delete', $athlete)
        @if ($athlete->is_active)
            <form method="POST" action="/atlet/{{ $athlete->id }}" class="mt-8">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm text-rose-700 underline">Nonaktifkan atlet</button>
                <span class="text-sm text-slate-500">Data dan riwayatnya tetap tersimpan.</span>
            </form>
        @endif
    @endcan
@endsection
