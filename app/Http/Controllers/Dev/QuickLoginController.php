<?php

namespace App\Http\Controllers\Dev;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Masuk cepat untuk pengembangan. BUKAN fitur aplikasi.
 *
 * Rutenya hanya didaftarkan di routes/web.php ketika APP_ENV=local, jadi di
 * lingkungan lain rute ini TIDAK ADA sama sekali, bukan sekadar ditolak.
 * Pemeriksaan di bawah adalah lapis kedua, untuk kasus rute terlanjur
 * ter-cache dari mesin pengembangan.
 */
class QuickLoginController extends Controller
{
    public function store(Request $request, string $role): RedirectResponse
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Masuk cepat hanya tersedia di lingkungan local.');
        }

        $peran = Role::tryFrom($role);

        if ($peran === null || ! $peran->aktif()) {
            abort(404);
        }

        $user = User::where('role', $peran)->first();

        if ($user === null) {
            // Akun atlet tidak dibuat oleh impor data asli, dan db:seed hanya akan
            // menambah atlet contoh. Jalannya lewat halaman atlet.
            return back()->withErrors([
                'email' => $peran->isAtlet()
                    ? 'Belum ada akun atlet di database ini. Masuk sebagai Pelatih Fisik, buka salah satu atlet, lalu buat akunnya di sana.'
                    : "Belum ada akun dengan peran {$peran->label()}. Jalankan php artisan db:seed.",
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect($user->homePath());
    }
}
