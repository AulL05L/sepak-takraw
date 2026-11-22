@extends('layouts.app')

@section('title', 'Masuk · AMS Sepaktakraw')

@section('content')
    <div class="mx-auto max-w-sm">
        <span class="sp-kicker">AMS Sepaktakraw</span>
        <h1 class="sp-judul mt-1">Masuk</h1>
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

            <label class="flex items-center gap-2 text-sm text-redup">
                <input type="checkbox" name="remember" value="1" class="w-auto">
                Ingat saya
            </label>

            <button type="submit" class="sp-tombol sp-tombol-utama w-full">Masuk</button>
        </form>
    </div>
@endsection
