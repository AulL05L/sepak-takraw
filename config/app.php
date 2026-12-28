<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'PeakLab'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Peran manajemen
    |--------------------------------------------------------------------------
    |
    | Selama uji coba peran manajemen disembunyikan: tombol masuk cepatnya
    | hilang, akun manajemen tidak bisa masuk, dan halaman depan tidak
    | menyebutnya. Kode dan layar /ringkasan tetap ada. Nyalakan dengan
    | PERAN_MANAJEMEN=true.
    |
    */

    'peran_manajemen' => (bool) env('PERAN_MANAJEMEN', false),

    /*
    | Akses per cabor (20 Desember 2026). Nyala: tiap pelatih terkunci pada
    | cabor akunnya dan ditolak membuka data cabor lain. Mati (selama uji
    | coba, keputusan Aulia): pelatih memilih cabor di sidebar dan membuka
    | semua cabor, seperti sebelumnya. Pengelola selalu melihat semua cabor.
    */

    'kunci_cabor_pelatih' => (bool) env('KUNCI_CABOR_PELATIH', false),

    /*
    | Pemegang pengaturan global (batas warna, kuesioner, uji efektivitas):
    | hanya Aulia dan Ka Naufal (keputusan 20 Desember 2026). Isi dengan email
    | akun pelatih fisik mereka, dipisah koma. '*' berarti semua pelatih fisik;
    | kosong berarti tidak ada, supaya lupa mengisi tidak membuka pengaturan.
    */

    'email_pengaturan' => array_values(array_filter(array_map(
        fn (string $e) => mb_strtolower(trim($e)),
        explode(',', (string) env('EMAIL_PENGATURAN', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'id'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
