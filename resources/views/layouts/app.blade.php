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
            {{--
                Menu dikelompokkan menurut maksud: PANTAU (dibuka tiap hari),
                INPUT DATA (tempat mencatat), dan ANALISIS (dibuka sesekali).
                Kelompok yang tidak punya satu butir pun untuk peran ini tidak
                ditampilkan judulnya.

                "Ringkasan" adalah satu butir untuk DUA layar: hak aksesnya
                tidak berubah, agregat skuad terbuka untuk manajemen dan
                tertutup untuk pelatih teknik; heatmap per atlet kebalikannya
                (CB-4). Tiap peran masuk ke layar yang memang boleh ia lihat.
            --}}
            @php
                $u = auth()->user();
                $bolehRingkasanTim = $u->can('viewTeam', App\Models\TestResult::class);
                $bolehRingkasanAgregat = $u->can('viewSummary', App\Models\ReadinessEntry::class);

                $kelompokNav = [
                    'Pantau' => array_filter([
                        $u->can('viewTeam', App\Models\ReadinessEntry::class)
                            ? ['/dasbor', 'Hari ini', request()->is('dasbor')] : null,
                        ($bolehRingkasanTim || $bolehRingkasanAgregat)
                            ? [$bolehRingkasanTim ? '/dasbor/ringkasan-tim' : '/ringkasan', 'Ringkasan', request()->is('dasbor/ringkasan-tim') || request()->is('ringkasan')] : null,
                        $u->can('viewAny', App\Models\Athlete::class)
                            ? ['/atlet', 'Atlet', request()->is('atlet*')] : null,
                    ]),
                    'Input data' => array_filter([
                        $u->can('viewAny', App\Models\ReadinessQuestionnaire::class)
                            ? ['/kuesioner', 'Kuesioner', request()->is('kuesioner*')] : null,
                        $u->can('viewAny', App\Models\TrainingSession::class)
                            ? ['/latihan', 'Latihan', request()->is('latihan*')] : null,
                        $u->can('viewAny', App\Models\TestSession::class)
                            ? ['/tes', 'Tes', request()->is('tes*')] : null,
                        $u->can('create', App\Models\ReadinessEntry::class)
                            ? ['/readiness', 'Readiness', request()->is('readiness*')] : null,
                    ]),
                    'Analisis' => array_filter([
                        $u->can('viewTeam', App\Models\TestResult::class)
                            ? ['/dasbor/biomotor', 'Biomotor', request()->is('dasbor/biomotor')] : null,
                        $u->can('viewTeam', App\Models\TestResult::class)
                            ? ['/dasbor/kekuatan', 'Kekuatan', request()->is('dasbor/kekuatan')] : null,
                    ]),
                    'Akun' => array_filter([
                        $u->role->isAtlet() && $u->athlete_id
                            ? ['/atlet/'.$u->athlete_id, 'Data saya', request()->is('atlet/*')] : null,
                        ['/ganti-sandi', 'Ganti sandi', request()->is('ganti-sandi')],
                    ]),
                ];
            @endphp

            {{-- Merek di kepala sidebar. Logo dan ikon menu digambar CSS (data-ikon), bukan <svg> di HTML. --}}
            <a href="{{ $u->homePath() }}" class="sp-nav-merek">
                <span class="sp-nav-logo" aria-hidden="true"></span>
                <span class="sp-nav-merek-teks">
                    <strong>{{ config('app.name') }}</strong>
                    <span>Sepak Takraw PPLM</span>
                </span>
            </a>

            @foreach ($kelompokNav as $judulKelompok => $butir)
                @if ($butir !== [])
                    <span class="sp-nav-kelompok" aria-hidden="true">{{ $judulKelompok }}</span>
                    @foreach ($butir as [$href, $label, $aktif])
                        <a href="{{ $href }}" class="sp-nav-item" data-ikon="{{ \Illuminate\Support\Str::slug($label) }}"
                           @if ($aktif) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                @endif
            @endforeach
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
