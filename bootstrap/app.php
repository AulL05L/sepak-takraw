<?php

use App\Http\Middleware\CatatWaktuProses;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\PastikanPeranAktif;
use App\Http\Middleware\PastikanSatuCabor;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Header keamanan dasar untuk semua respons web (temuan S-3).
        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        /*
         * Kue 'nav' menyimpan satu hal: sidebar di layar lebar sedang dibuka
         * atau ditutup. Ia DIKECUALIKAN dari enkripsi karena yang menulisnya
         * JavaScript di browser dan yang membacanya Blade saat merender; kue
         * terenkripsi tidak bisa ditulis dari sisi browser, dan tanpa dibaca
         * server sidebarnya berkedip tiap pindah halaman.
         *
         * Aman dikecualikan justru karena isinya tidak bernilai: ia tidak
         * pernah dipakai untuk otorisasi, tidak menyimpan identitas, dan satu-
         * satunya akibat kalau seseorang memalsukannya adalah sidebar miliknya
         * sendiri tertutup. Jangan tambahkan kue lain ke daftar ini tanpa
         * alasan yang sama kuatnya.
         */
        $middleware->encryptCookies(except: ['nav']);

        $middleware->alias([
            'password.changed' => EnsurePasswordChanged::class,
            'peran.aktif' => PastikanPeranAktif::class,
            'satu.cabor' => PastikanSatuCabor::class,
            'catat.waktu' => CatatWaktuProses::class,
        ]);

        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
