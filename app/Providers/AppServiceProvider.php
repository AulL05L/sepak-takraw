<?php

namespace App\Providers;

use App\Models\Anthropometric;
use App\Observers\AnthropometricObserver;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Klien laporan Google Sheets membaca kredensial dari config/services.php.
        // Tidak singleton: konfigurasi dibaca ulang tiap kali, jadi tes bisa mengubahnya.
        $this->app->bind(
            \App\Support\Laporan\GoogleSheetsClient::class,
            fn () => \App\Support\Laporan\GoogleSheetsClient::dariKonfigurasi(),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // RAST yang menunggu berat badan dihitung ulang saat antropometri tersimpan.
        Anthropometric::observe(AnthropometricObserver::class);

        if ($this->app->isProduction()) {
            // Gagal keras kalau debug mode terbawa ke produksi (temuan R-1).
            if (config('app.debug')) {
                throw new RuntimeException('APP_DEBUG harus false di produksi.');
            }

            // Paksa seluruh URL yang dibuat aplikasi memakai https (temuan S-3).
            URL::forceScheme('https');
        }
    }
}
