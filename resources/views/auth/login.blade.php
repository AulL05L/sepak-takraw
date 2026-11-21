@extends('layouts.app')

@section('title', 'Masuk · AMS Sepaktakraw')

@section('content')
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-semibold">Masuk</h1>
        <p class="mt-2 text-sm text-slate-600">
            Akun dibuat pelatih fisik. Tidak ada pendaftaran sendiri.
        </p>

        @if ($errors->any())
            <div class="mt-6 rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="/login" class="mt-6 space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" required autofocus autocomplete="username"
                       value="{{ old('email') }}"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">Sandi</label>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                Ingat saya
            </label>

            <button type="submit" class="w-full rounded bg-slate-900 px-4 py-2 text-white">Masuk</button>
        </form>
    </div>
@endsection
