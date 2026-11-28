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

        <a href="{{ auth()->user()->homePath() }}" class="sp-kepala-merek">
            {{-- Satu bentuk saja: "PeakLab" muat di 360px, jadi tidak ada lagi
                 singkatan untuk layar sempit. --}}
            {{ config('app.name') }}
        </a>

        <span class="ml-auto flex flex-none items-center gap-2">
            <span class="sp-kepala-chip">
                {{ auth()->user()->name }} &middot; {{ auth()->user()->role->label() }}
            </span>
            <form method="POST" action="/logout">
                @csrf
                <button type="submit" class="sp-kepala-keluar">Keluar</button>
            </form>
        </span>
    </header>

    <div class="sp-badan">
        <nav id="nav-utama" class="sp-nav" aria-label="Navigasi utama">
            @can('viewTeam', App\Models\ReadinessEntry::class)
                <a href="/dasbor" class="sp-nav-item"
                   @if (request()->is('dasbor')) aria-current="page" @endif>Hari ini</a>
            @endcan

            @can('viewTeam', App\Models\TestResult::class)
                <a href="/dasbor/biomotor" class="sp-nav-item"
                   @if (request()->is('dasbor/biomotor')) aria-current="page" @endif>Biomotor</a>
            @endcan

            @can('viewTeam', App\Models\TestResult::class)
                <a href="/dasbor/kekuatan" class="sp-nav-item"
                   @if (request()->is('dasbor/kekuatan')) aria-current="page" @endif>Kekuatan</a>
            @endcan

            {{--
                Satu butir untuk DUA layar ringkasan, bukan dua butir.

                Isinya tetap terpisah dan hak aksesnya tidak berubah: agregat
                skuad terbuka untuk manajemen dan tertutup untuk pelatih
                teknik; heatmap per atlet kebalikannya (CB-4). Yang digabung
                hanya pintunya, dan tiap peran masuk ke layar yang memang
                boleh ia lihat. Pelatih fisik — satu-satunya yang berhak atas
                keduanya — mendarat di layar per atlet dan berpindah lewat
                tombol di dalam halaman.
            --}}
            @php
                $bolehRingkasanTim = auth()->user()->can('viewTeam', App\Models\TestResult::class);
                $bolehRingkasanAgregat = auth()->user()->can('viewSummary', App\Models\ReadinessEntry::class);
            @endphp
            @if ($bolehRingkasanTim || $bolehRingkasanAgregat)
                <a href="{{ $bolehRingkasanTim ? '/dasbor/ringkasan-tim' : '/ringkasan' }}" class="sp-nav-item"
                   @if (request()->is('dasbor/ringkasan-tim') || request()->is('ringkasan')) aria-current="page" @endif>Ringkasan</a>
            @endif

            @can('viewAny', App\Models\Athlete::class)
                <a href="/atlet" class="sp-nav-item"
                   @if (request()->is('atlet*')) aria-current="page" @endif>Atlet</a>
            @endcan

            @can('viewAny', App\Models\ReadinessQuestionnaire::class)
                <a href="/kuesioner" class="sp-nav-item"
                   @if (request()->is('kuesioner*')) aria-current="page" @endif>Kuesioner</a>
            @endcan

            @can('viewAny', App\Models\TrainingSession::class)
                <a href="/latihan" class="sp-nav-item"
                   @if (request()->is('latihan*')) aria-current="page" @endif>Latihan</a>
            @endcan

            @can('viewAny', App\Models\TestSession::class)
                <a href="/tes" class="sp-nav-item"
                   @if (request()->is('tes*')) aria-current="page" @endif>Tes</a>
            @endcan

            @can('create', App\Models\ReadinessEntry::class)
                <a href="/readiness" class="sp-nav-item"
                   @if (request()->is('readiness*')) aria-current="page" @endif>Readiness</a>
            @endcan

            @if (auth()->user()->role->isAtlet() && auth()->user()->athlete_id)
                <a href="/atlet/{{ auth()->user()->athlete_id }}" class="sp-nav-item"
                   @if (request()->is('atlet/*')) aria-current="page" @endif>Data saya</a>
            @endif

            <a href="/ganti-sandi" class="sp-nav-item"
               @if (request()->is('ganti-sandi')) aria-current="page" @endif>Ganti sandi</a>
        </nav>

        <main class="sp-isi">
            @if (session('status'))
                <p class="sp-pesan sp-pesan-sukses mb-6">{{ session('status') }}</p>
            @endif

            @yield('content')
        </main>
    </div>
@else
    <main class="sp-isi mx-auto max-w-5xl">
        @if (session('status'))
            <p class="sp-pesan sp-pesan-sukses mb-6">{{ session('status') }}</p>
        @endif

        @yield('content')
    </main>
@endauth
</body>
</html>
