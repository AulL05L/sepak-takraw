@extends('layouts.app')

@section('title', 'Masuk · '.config('app.name'))

@section('halaman-penuh', '1')

@section('content')
    {{--
        Latar terbelah dua (terang dan oranye) dengan satu bingkai yang
        melintasi keduanya: cincin kesiapan skuad di sisi terang, formulir di panel gelap.
    --}}
    <div class="sp-masuk">
        <span class="sp-masuk-titik" aria-hidden="true"></span>

        <div class="sp-masuk-bingkai">
            <div class="sp-masuk-gambar" aria-hidden="true">
                <a href="/" class="sp-masuk-merek" tabindex="-1">
                    <span class="sp-nav-logo"></span>
                    {{ config('app.name') }}
                </a>
                @include('partials._cincin-kesiapan', ['tema' => 'terang'])
            </div>

            <div class="sp-masuk-panel">
                <h1 class="sp-masuk-judul">Masuk</h1>
                {{-- Nama skuad tetap di layar masuk: ia menjelaskan data siapa yang ada di dalam. --}}
                <p class="sp-masuk-tim">PPLM DKI Jakarta</p>

                @if ($errors->any())
                    <div class="sp-pesan sp-pesan-galat mt-4">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="/login" class="sp-masuk-form">
                    @csrf

                    <div>
                        <label for="email" class="sp-label-isian">Email</label>
                        <input id="email" name="email" type="email" required autofocus autocomplete="username"
                               value="{{ old('email') }}" placeholder="nama@pplm.test">
                    </div>

                    <div>
                        <label for="password" class="sp-label-isian">Sandi</label>
                        <input id="password" name="password" type="password" required autocomplete="current-password">
                    </div>

                    <label class="sp-masuk-ingat">
                        <input type="checkbox" name="remember" value="1">
                        Ingat saya
                    </label>

                    <button type="submit" class="sp-tombol sp-tombol-utama sp-masuk-kirim">Masuk</button>
                </form>

                @if (app()->environment('local'))
                    <section class="sp-masuk-dev">
                        <h2 class="sp-masuk-dev-judul">Masuk cepat · hanya mesin pengembangan</h2>
                        <p class="sp-bantuan">
                            Pintasan untuk berpindah peran tanpa mengetik sandi. Rutenya tidak pernah
                            didaftarkan di luar lingkungan local.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @foreach (App\Enums\Role::tersedia() as $peran)
                                <form method="POST" action="/dev/masuk/{{ $peran->value }}">
                                    @csrf
                                    <button type="submit" class="sp-tombol sp-tombol-garis">{{ $peran->label() }}</button>
                                </form>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        </div>
    </div>
@endsection
