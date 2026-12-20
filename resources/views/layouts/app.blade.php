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

                /*
                 * Menu per peran, mengikuti tugasnya:
                 * - Atlet: tugas hari ini lebih dulu (isi kesiapan, isi RPE), lalu data dirinya.
                 * - Pelatih teknik: hanya membaca. Latihan dan tes ditaruh di "Riwayat",
                 *   bukan "Input data", karena ia tidak bisa mengisi apa pun.
                 * - Pelatih fisik: Pantau, Input data, Analisis.
                 * - Manajemen: satu ringkasan skuad.
                 * Hak aksesnya tetap dari Policy; yang berubah hanya susunan dan nama butirnya.
                 */
                if ($u->role->isAtlet()) {
                    $kelompokNav = [
                        'Hari ini' => array_filter([
                            $u->athlete_id ? ['/saya', 'Beranda', request()->is('saya')] : null,
                        ]),
                        'Isi data' => array_filter([
                            $u->can('create', App\Models\ReadinessEntry::class)
                                ? ['/readiness', 'Kesiapan harian', request()->is('readiness*')] : null,
                            $u->can('viewAny', App\Models\TrainingSession::class)
                                ? ['/latihan', 'Latihan & RPE', request()->is('latihan*')] : null,
                        ]),
                        'Data saya' => array_filter([
                            $u->athlete_id ? ['/atlet/'.$u->athlete_id.'/detail', 'Profil & grafik', request()->is('atlet/*')] : null,
                            $u->can('viewAny', App\Models\TestSession::class)
                                ? ['/tes', 'Hasil tes', request()->is('tes*')] : null,
                            $u->athlete_id ? ['/atlet/'.$u->athlete_id.'/laporan', 'Laporan saya', request()->is('atlet/*/laporan*')] : null,
                        ]),
                        'Akun' => [['/ganti-sandi', 'Ganti sandi', request()->is('ganti-sandi')]],
                    ];
                } else {
                    $bolehIsi = $u->role->managesAthletes();
                    $kelompokNav = [
                        'Pantau' => array_filter([
                            $u->can('viewTeam', App\Models\ReadinessEntry::class)
                                ? ['/dasbor', 'Hari ini', request()->is('dasbor')] : null,
                            $u->can('viewTeam', App\Models\ReadinessEntry::class)
                                ? ['/dasbor/pemulihan', 'Pemulihan', request()->is('dasbor/pemulihan')] : null,
                            ($bolehRingkasanTim || $bolehRingkasanAgregat)
                                ? [$bolehRingkasanTim ? '/dasbor/ringkasan-tim' : '/ringkasan', 'Ringkasan', request()->is('dasbor/ringkasan-tim') || request()->is('ringkasan')] : null,
                            $u->can('viewAny', App\Models\Athlete::class)
                                ? ['/atlet', 'Atlet', request()->is('atlet*')] : null,
                        ]),
                        ($bolehIsi ? 'Input data' : 'Riwayat') => array_filter([
                            $u->can('viewAny', App\Models\ReadinessQuestionnaire::class)
                                ? ['/kuesioner', 'Kuesioner', request()->is('kuesioner*')] : null,
                            $u->can('viewAny', App\Models\TrainingPhase::class)
                                ? ['/periodisasi', 'Periodisasi', request()->is('periodisasi*')] : null,
                            $u->can('viewAny', App\Models\TrainingSession::class)
                                ? ['/latihan', 'Latihan', request()->is('latihan*')] : null,
                            $u->can('viewAny', App\Models\TestSession::class)
                                ? ['/tes', 'Tes', request()->is('tes*')] : null,
                        ]),
                        'Analisis' => array_filter([
                            $u->can('viewTeam', App\Models\TestResult::class)
                                ? ['/dasbor/biomotor', 'Biomotor', request()->is('dasbor/biomotor')] : null,
                            $u->can('viewTeam', App\Models\TestResult::class)
                                ? ['/dasbor/kekuatan', 'Kekuatan', request()->is('dasbor/kekuatan')] : null,
                            $u->can('viewAny', App\Models\Athlete::class)
                                ? ['/laporan', 'Laporan', request()->is('laporan*')] : null,
                            ['/dasar-ilmiah', 'Dasar ilmiah', request()->is('dasar-ilmiah')],
                            $bolehIsi ? ['/pengaturan/ambang', 'Ambang', request()->is('pengaturan/ambang')] : null,
                            ['/efektivitas', 'Uji efektivitas', request()->is('efektivitas')],
                        ]),
                        'Akun' => [['/ganti-sandi', 'Ganti sandi', request()->is('ganti-sandi')]],
                    ];
                }
            @endphp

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

            @foreach ($kelompokNav as $judulKelompok => $butir)
                @if ($butir !== [])
                    <span class="sp-nav-kelompok" aria-hidden="true">{{ $judulKelompok }}</span>
                    @foreach ($butir as [$href, $label, $aktif])
                        <a href="{{ $href }}" class="sp-nav-item" data-ikon="{{ \Illuminate\Support\Str::slug($label) }}"
                           @if ($aktif) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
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
                <form method="POST" action="/logout" class="ml-auto">
                    @csrf
                    <button type="submit" class="sp-nav-keluar">Keluar</button>
                </form>
            </div>
        </nav>

        <main class="sp-isi">
            @if (session('status'))
                <p class="sp-pesan sp-pesan-sukses mb-6">{{ session('status') }}</p>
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
