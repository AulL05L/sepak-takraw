<?php

use App\Http\Controllers\AthleteAccountController;
use App\Http\Controllers\AthleteController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// CB-5: tidak ada rute registrasi publik.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/ganti-sandi', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/ganti-sandi', [PasswordController::class, 'update'])->name('password.update');

    Route::middleware('password.changed')->group(function () {
        Route::view('/beranda', 'beranda')->name('beranda');

        Route::get('/atlet', [AthleteController::class, 'index'])->name('athletes.index');
        Route::get('/atlet/create', [AthleteController::class, 'create'])->name('athletes.create');
        Route::post('/atlet', [AthleteController::class, 'store'])->name('athletes.store');
        Route::get('/atlet/{athlete}', [AthleteController::class, 'show'])->name('athletes.show');
        Route::get('/atlet/{athlete}/edit', [AthleteController::class, 'edit'])->name('athletes.edit');
        Route::put('/atlet/{athlete}', [AthleteController::class, 'update'])->name('athletes.update');
        Route::delete('/atlet/{athlete}', [AthleteController::class, 'destroy'])->name('athletes.destroy');

        Route::post('/atlet/{athlete}/akun', [AthleteAccountController::class, 'store'])
            ->name('athletes.account.store');
    });
});
