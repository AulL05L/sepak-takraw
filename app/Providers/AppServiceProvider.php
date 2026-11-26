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
        //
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
