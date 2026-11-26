<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CB-5: selama sandi awal dari pelatih belum diganti, pengguna hanya boleh
 * membuka form ganti sandi dan logout.
 */
class EnsurePasswordChanged
{
    /**
     * Rute yang tetap boleh dibuka walau sandi belum diganti.
     *
     * @var list<string>
     */
    protected array $except = [
        'ganti-sandi',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->is(...$this->except)) {
            return redirect('/ganti-sandi');
        }

        return $next($request);
    }
}
