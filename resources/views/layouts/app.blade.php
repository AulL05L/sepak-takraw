<!DOCTYPE html>
{{--
    Keadaan sidebar layar lebar dirender dari KUE, bukan dibaca JavaScript saat
    halaman sudah tampil. Kalau dibaca belakangan, sidebar sempat terbuka lalu
    mengatup sendiri tiap kali pindah halaman — kedipan yang terlihat seperti
    cacat. Kuenya ditulis JavaScript; yang membacanya server.
--}}
<html lang="id" class="h-full" @if (request()->cookie('nav') === 'tutup') data-nav="tutup" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>@yield('title', config('app.name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full">
@auth
    {{-- Pemicu laci: kotak centang CSS, tanpa satu baris JavaScript. --}}
    <input type="checkbox" id="laci" class="sp-laci-pemicu" aria-label="Buka navigasi">

    <header class="sp-kepala">
        {{-- Label sengaja tanpa role atau tabindex: tanpa JavaScript, Enter di
             elemen ber-role tidak akan menggerakkannya. Yang bisa difokus dan
             ditekan dengan Spasi adalah kotak centangnya sendiri. --}}
        <label for="laci" class="sp-laci-tombol" aria-hidden="true">
            <span></span><span></span><span></span>
        </label>

        {{--
            Tombol kedua, hanya untuk layar lebar. Di layar sempit laci dibuka
            kotak centang di atas: murni CSS, jadi tetap jalan tanpa JavaScript.
            Di layar lebar sidebar permanen, dan "permanen" tidak bisa dibatalkan
            kotak centang yang arti ":checked"-nya berlawanan di dua lebar — itu
            membingungkan di CSS maupun di pembaca layar. Jadi lebarnya pakai
            tombol sendiri: kalau JavaScript mati, sidebar tetap terbuka seperti
            sekarang, bukan hilang.
        --}}
        <button type="button" class="sp-laci-lebar" data-laci-lebar
                aria-controls="nav-utama"
                aria-expanded="{{ request()->cookie('nav') === 'tutup' ? 'false' : 'true' }}">
            <span class="sr-only">Tampilkan atau sembunyikan navigasi</span>
            <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
        </button>

        {{--
            Merek tepat di samping tombol ☰: keduanya satu kesatuan, jadi
            tombol itu terbaca sebagai "buka-tutup navigasi PeakLab". Logo
            digambar CSS. Tagline disembunyikan di layar sempit.
        --}}
        <a href="{{ auth()->user()->homePath() }}" class="sp-kepala-merek">
            <span class="sp-nav-logo" aria-hidden="true"></span>
            <span class="sp-nav-merek-teks">
                <strong>{{ config('app.name') }}</strong>
                <span>PPLM DKI Jakarta</span>
            </span>
        </a>

    </header>

    <div class="sp-badan">
        <nav id="nav-utama" class="sp-nav" aria-label="Navigasi utama">
            {{-- Susunan dan nama butir per peran: App\Support\Tampilan\Menu. --}}
            @php($u = auth()->user())

            @if (App\Support\Cabor\Cabor::terkunci())
                {{-- Pelatih terkunci pada cabor akunnya: nama cabor saja, tanpa pilihan. --}}
                <div class="sp-nav-cabor">
                    <span class="sp-nav-kelompok">Cabor</span>
                    <span>{{ App\Support\Cabor\Cabor::namaAktif() }}</span>
                </div>
            @elseif (! $u->role->isAtlet())
                {{-- Cabor aktif: menyaring semua layar tim sekaligus (Cabor::terapkan). --}}
                <form method="POST" action="/cabor-aktif" class="sp-nav-cabor" data-kirim-otomatis>
                    @csrf
                    <label for="cabor-aktif" class="sp-nav-kelompok">Cabor</label>
                    <select id="cabor-aktif" name="cabor">
                        <option value="">Semua cabor</option>
                        @foreach (App\Support\Cabor\Cabor::daftar() as $kunciCabor => $namaCabor)
                            <option value="{{ $kunciCabor }}" @selected(App\Support\Cabor\Cabor::aktif() === $kunciCabor)>{{ $namaCabor }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="sp-tombol">Terapkan</button></noscript>
                </form>
            @endif

            @foreach (App\Support\Tampilan\Menu::untuk($u) as $kelompok)
                @if ($kelompok['lipat'])
                    {{-- Tertutup sampai dibuka, kecuali salah satu layarnya sedang dibuka. --}}
                    <details class="sp-nav-lipat" @if (in_array(true, array_column($kelompok['butir'], 'aktif'), true)) open @endif>
                        <summary>{{ $kelompok['judul'] }}</summary>
                        @each('partials.butir-menu', $kelompok['butir'], 'butir')
                    </details>
                @else
                    @if ($kelompok['judul'] !== null)
                        <span class="sp-nav-kelompok" aria-hidden="true">{{ $kelompok['judul'] }}</span>
                    @endif
                    @each('partials.butir-menu', $kelompok['butir'], 'butir')
                @endif
            @endforeach
            {{--
                Siapa yang masuk dan tombol Keluar, di dasar sidebar: bilah
                atas cukup memuat ☰ dan merek. Di ponsel ikut di laci navigasi.
            --}}
            <div class="sp-nav-pengguna">
                <span class="sp-nav-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="sp-nav-pengguna-teks">
                    <strong>{{ auth()->user()->name }}</strong>
                    <span>{{ auth()->user()->role->label() }}</span>
                </span>
                <div class="sp-nav-akun">
                    <a href="/ganti-sandi" class="sp-nav-sandi" @if (request()->is('ganti-sandi')) aria-current="page" @endif>Ganti sandi</a>
                    <form method="POST" action="/logout">
                        @csrf
                        <button type="submit" class="sp-nav-keluar">Keluar</button>
                    </form>
                </div>
            </div>
        </nav>

        <main class="sp-isi">
            @if (session('status'))
                <p class="sp-pesan sp-pesan-sukses mb-6">{{ session('status') }}</p>
            @endif

            {{-- Layar yang digabung di satu butir menu (Hari ini, Tes fisik) dipilih di sini. --}}
            @if ($tabLayar = App\Support\Tampilan\Menu::tab($u))
                <nav class="sp-tab-layar" aria-label="{{ $tabLayar['nama'] }}">
                    @foreach ($tabLayar['butir'] as $butir)
                        <a href="{{ $butir['href'] }}" @if ($butir['aktif']) aria-current="page" @endif>{{ $butir['label'] }}</a>
                    @endforeach
                </nav>
            @endif

            @yield('content')
        </main>
    </div>
@else
    {{-- Halaman tamu yang menyatakan @section('halaman-penuh') (halaman depan) memakai lebar penuh. --}}
    <main class="{{ View::hasSection('halaman-penuh') ? 'sp-depan' : 'sp-isi mx-auto max-w-5xl' }}">
        @if (session('status'))
            <p class="sp-pesan sp-pesan-sukses mb-6">{{ session('status') }}</p>
        @endif

        @yield('content')
    </main>
@endauth
</body>
</html>
