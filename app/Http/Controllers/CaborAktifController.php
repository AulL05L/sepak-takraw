<?php

namespace App\Http\Controllers;

use App\Support\Cabor\Cabor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Memilih cabor aktif dari sidebar. Pilihan disimpan di sesi dan menyaring
 * semua layar tim. Atlet tidak memakainya: ia hanya melihat datanya sendiri.
 */
class CaborAktifController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_if($request->user()->role->isAtlet(), 403);

        $kunci = $request->input('cabor');
        Cabor::pilih(is_string($kunci) ? $kunci : null);

        return back();
    }
}
