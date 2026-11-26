@extends('layouts.app')

@section('title', 'Ganti sandi · '.config('app.name'))

@section('content')
    <div class="mx-auto max-w-sm">
        <h1 class="sp-judul">Ganti sandi</h1>

        @if (auth()->user()->must_change_password)
            <p class="sp-pesan sp-pesan-ingat mt-4">
                Sandi awal dari pelatih wajib diganti sebelum memakai aplikasi.
            </p>
        @endif

        @if ($errors->any())
            <div class="sp-pesan sp-pesan-galat mt-4">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="/ganti-sandi" class="sp-kartu mt-6 space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="sp-label-isian">Sandi sekarang</label>
                <input id="current_password" name="current_password" type="password" required
                       autocomplete="current-password">
            </div>

            <div>
                <label for="password" class="sp-label-isian">Sandi baru</label>
                <input id="password" name="password" type="password" required autocomplete="new-password">
                <p class="sp-bantuan">Minimal 8 karakter dan berbeda dari sandi lama.</p>
            </div>

            <div>
                <label for="password_confirmation" class="sp-label-isian">Ulangi sandi baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                       autocomplete="new-password">
            </div>

            <button type="submit" class="sp-tombol sp-tombol-utama w-full">Simpan sandi</button>
        </form>
    </div>
@endsection
