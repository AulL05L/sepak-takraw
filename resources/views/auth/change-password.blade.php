@extends('layouts.app')

@section('title', 'Ganti sandi · AMS Sepaktakraw')

@section('content')
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-semibold">Ganti sandi</h1>

        @if (auth()->user()->must_change_password)
            <p class="mt-2 text-sm text-amber-700">
                Sandi awal dari pelatih wajib diganti sebelum memakai aplikasi.
            </p>
        @endif

        @if ($errors->any())
            <div class="mt-6 rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="/ganti-sandi" class="mt-6 space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="block text-sm font-medium">Sandi sekarang</label>
                <input id="current_password" name="current_password" type="password" required
                       autocomplete="current-password"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">Sandi baru</label>
                <input id="password" name="password" type="password" required autocomplete="new-password"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                <p class="mt-1 text-xs text-slate-500">Minimal 8 karakter dan berbeda dari sandi lama.</p>
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium">Ulangi sandi baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                       autocomplete="new-password"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <button type="submit" class="w-full rounded bg-slate-900 px-4 py-2 text-white">Simpan sandi</button>
        </form>
    </div>
@endsection
