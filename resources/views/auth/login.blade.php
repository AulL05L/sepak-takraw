@extends('layouts.app')

@section('title', 'Masuk · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-sm">
        <span class="sp-kicker">{{ config('app.name') }}</span>
        <h1 class="sp-judul mt-1">Masuk</h1>
        {{-- Nama skuad tetap di layar masuk: di depan penguji, ia menjelaskan
             data siapa yang ada di dalam, bukan menambah hiasan. --}}
        <p class="sp-redup mt-1">PPLM Sepaktakraw DKI Jakarta</p>
        <p class="sp-redup mt-1">Akun dibuat pelatih fisik. Tidak ada pendaftaran sendiri.</p>

        @if ($errors->any())
            <div class="sp-pesan sp-pesan-galat mt-6">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="/login" class="sp-kartu mt-6 space-y-4">
            @csrf

            <div>
                <label for="email" class="sp-label-isian">Email</label>
                <input id="email" name="email" type="email" required autofocus autocomplete="username"
                       value="{{ old('email') }}">
            </div>

            <div>
                <label for="password" class="sp-label-isian">Sandi</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
            </div>

            <label class="flex min-h-11 items-center gap-3 text-sm text-redup">
                <input type="checkbox" name="remember" value="1">
                Ingat saya
            </label>

            <button type="submit" class="sp-tombol sp-tombol-utama w-full">Masuk</button>
        </form>

        @if (app()->environment('local'))
            <section class="sp-kartu mt-4" style="border-top: 3px solid var(--color-galat)">
                <h2 class="sp-kepala-bagian">Masuk cepat · hanya mesin pengembangan</h2>
                <p class="sp-bantuan mt-0 mb-3">
                    Pintasan untuk berpindah peran tanpa mengetik sandi. Rutenya tidak pernah
                    didaftarkan di luar lingkungan local.
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach (App\Enums\Role::cases() as $peran)
                        <form method="POST" action="/dev/masuk/{{ $peran->value }}">
                            @csrf
                            <button type="submit" class="sp-tombol">{{ $peran->label() }}</button>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
