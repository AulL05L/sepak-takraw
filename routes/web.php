<?php

use App\Http\Controllers\AnthropometricController;
use App\Http\Controllers\Api\ReadinessSeriesController;
use App\Http\Controllers\AthleteAccountController;
use App\Http\Controllers\AthleteController;
use App\Http\Controllers\AthleteDetailController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Dashboard\BiomotorController;
use App\Http\Controllers\Dashboard\ManagementController;
use App\Http\Controllers\Dashboard\StrengthController;
use App\Http\Controllers\Dashboard\TeamSummaryController;
use App\Http\Controllers\Dashboard\TodayController;
use App\Http\Controllers\Dev\QuickLoginController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\ReadinessOnBehalfController;
use App\Http\Controllers\ReadinessQuestionnaireController;
use App\Http\Controllers\TestResultController;
use App\Http\Controllers\TestSessionController;
use App\Http\Controllers\TrainingSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // Halaman depan hanya untuk tamu; yang sudah masuk langsung ke berandanya.
    return auth()->check()
        ? redirect(auth()->user()->homePath())
        : view('welcome');
});

// CB-5: tidak ada rute registrasi publik.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1');

    /*
     * Masuk cepat untuk pengembangan, supaya tidak perlu mengetik sandi tiap
     * kali berpindah peran. Rutenya hanya ADA ketika APP_ENV=local: di
     * lingkungan lain Laravel tidak pernah mendaftarkannya, jadi tidak ada
     * yang bisa ditembus. Dijaga NoDevRoutesTest.
     */
    if (app()->environment('local')) {
        Route::post('/dev/masuk/{role}', [QuickLoginController::class, 'store'])
            ->name('dev.quick-login');
    }
});

Route::middleware(['auth', 'peran.aktif'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/ganti-sandi', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/ganti-sandi', [PasswordController::class, 'update'])->name('password.update');

    Route::middleware('password.changed')->group(function () {
        Route::view('/beranda', 'beranda')->name('beranda');
        // Beranda atlet: tugas hari ini (kesiapan, RPE) lebih dulu, data diri sesudahnya.
        Route::get('/saya', App\Http\Controllers\AthleteHomeController::class)->name('saya');

        // Dasbor Hari Ini: kesiapan skuad, yang perlu perhatian di atas.
        Route::get('/dasbor', TodayController::class)->name('dasbor.hari-ini');

        // Dasbor Biomotor: rerata tim per item tes dan trennya, tanpa peringkat dan skor gabungan.
        Route::get('/dasbor/biomotor', BiomotorController::class)->name('dasbor.biomotor');

        // Ringkasan tim: heatmap %Performance terhadap benchmark, satu baris per atlet.
        Route::get('/dasbor/ringkasan-tim', TeamSummaryController::class)->name('dasbor.ringkasan-tim');

        // Kekuatan: peringkat kekuatan relatif dan beban latihan menurut %1RM.
        Route::get('/dasbor/kekuatan', StrengthController::class)->name('dasbor.kekuatan');
        Route::put('/dasbor/kekuatan/target', App\Http\Controllers\Dashboard\StrengthTargetController::class)->name('dasbor.kekuatan.target');

        // Ringkasan manajemen: agregat skuad, tanpa data per atlet (CB-4).
        Route::get('/ringkasan', ManagementController::class)->name('ringkasan');

        Route::get('/atlet', [AthleteController::class, 'index'])->name('athletes.index');
        Route::get('/atlet/create', [AthleteController::class, 'create'])->name('athletes.create');
        Route::post('/atlet', [AthleteController::class, 'store'])->name('athletes.store');
        Route::get('/atlet/{athlete}', [AthleteController::class, 'show'])->name('athletes.show');
        // Detail: readiness 14 hari, beban, dan grafik tes. Dua segmen, jadi tidak bentrok dengan /atlet/{athlete}.
        Route::get('/atlet/{athlete}/detail', AthleteDetailController::class)->name('athletes.detail');
        // Laporan cetak (PDF lewat dialog cetak) per atlet dan per tim; Excel audit hanya untuk tim.
        Route::get('/atlet/{athlete}/laporan', [App\Http\Controllers\LaporanAtletController::class, 'show'])->name('laporan.atlet');
        Route::get('/atlet/{athlete}/laporan/kesiapan', [App\Http\Controllers\LaporanAtletController::class, 'kesiapan'])->name('laporan.atlet.kesiapan');
        Route::get('/laporan', [App\Http\Controllers\LaporanTimController::class, 'show'])->name('laporan.tim');
        Route::get('/laporan/kesiapan', [App\Http\Controllers\LaporanTimController::class, 'kesiapan'])->name('laporan.tim.kesiapan');
        Route::get('/laporan/excel', [App\Http\Controllers\LaporanTimController::class, 'excel'])->name('laporan.tim.excel');
        Route::get('/atlet/{athlete}/edit', [AthleteController::class, 'edit'])->name('athletes.edit');
        Route::put('/atlet/{athlete}', [AthleteController::class, 'update'])->name('athletes.update');
        Route::delete('/atlet/{athlete}', [AthleteController::class, 'destroy'])->name('athletes.destroy');

        Route::post('/atlet/{athlete}/akun', [AthleteAccountController::class, 'store'])
            ->name('athletes.account.store');

        // Kuesioner readiness berversi (P4). Mesin statusnya di QuestionnaireStatus.
        Route::get('/kuesioner', [ReadinessQuestionnaireController::class, 'index'])
            ->name('kuesioner.index');
        Route::get('/kuesioner/create', [ReadinessQuestionnaireController::class, 'create'])
            ->name('kuesioner.create');
        Route::post('/kuesioner', [ReadinessQuestionnaireController::class, 'store'])
            ->name('kuesioner.store');
        Route::get('/kuesioner/{questionnaire}', [ReadinessQuestionnaireController::class, 'show'])
            ->name('kuesioner.show');
        Route::get('/kuesioner/{questionnaire}/edit', [ReadinessQuestionnaireController::class, 'edit'])
            ->name('kuesioner.edit');
        Route::put('/kuesioner/{questionnaire}', [ReadinessQuestionnaireController::class, 'update'])
            ->name('kuesioner.update');
        Route::delete('/kuesioner/{questionnaire}', [ReadinessQuestionnaireController::class, 'destroy'])
            ->name('kuesioner.destroy');
        Route::post('/kuesioner/{questionnaire}/terbitkan', [ReadinessQuestionnaireController::class, 'publish'])
            ->name('kuesioner.publish');
        Route::post('/kuesioner/{questionnaire}/kunci', [ReadinessQuestionnaireController::class, 'lock'])
            ->name('kuesioner.lock');
        Route::post('/kuesioner/{questionnaire}/versi-baru', [ReadinessQuestionnaireController::class, 'newVersion'])
            ->name('kuesioner.new-version');

        // Atlet mengisi readiness harian untuk dirinya sendiri (P4).
        Route::get('/readiness', [ReadinessController::class, 'create'])->name('readiness.create');
        Route::post('/readiness', [ReadinessController::class, 'store'])->name('readiness.store');

        // Pelatih fisik mengisi atas nama atlet yang tidak punya ponsel (P4).
        Route::get('/readiness/atlet/{athlete}', [ReadinessOnBehalfController::class, 'create'])
            ->name('readiness.on-behalf.create');
        Route::post('/readiness/atlet/{athlete}', [ReadinessOnBehalfController::class, 'store'])
            ->name('readiness.on-behalf.store');

        // Sesi latihan, kehadiran, dan RPE (P5). Parameter {latihan} supaya tidak
        // bentrok dengan "session" milik Laravel.
        Route::get('/latihan', [TrainingSessionController::class, 'index'])->name('latihan.index');
        Route::get('/latihan/create', [TrainingSessionController::class, 'create'])->name('latihan.create');
        Route::post('/latihan', [TrainingSessionController::class, 'store'])->name('latihan.store');
        Route::get('/latihan/{latihan}', [TrainingSessionController::class, 'show'])->name('latihan.show');
        Route::get('/latihan/{latihan}/edit', [TrainingSessionController::class, 'edit'])->name('latihan.edit');
        Route::put('/latihan/{latihan}', [TrainingSessionController::class, 'update'])->name('latihan.update');
        // Atlet mengisi RPE barisnya sendiri; hanya rpe yang bisa diubah dari rute ini.
        Route::put('/latihan/{latihan}/partisipasi/{partisipasi}', [TrainingSessionController::class, 'updateRpe'])
            ->name('latihan.rpe');

        // Sesi tes dan antropometri (P2). Parameter {tes} dan {antropometri}.
        Route::get('/tes', [TestSessionController::class, 'index'])->name('tes.index');
        Route::get('/tes/create', [TestSessionController::class, 'create'])->name('tes.create');
        Route::post('/tes', [TestSessionController::class, 'store'])->name('tes.store');
        Route::get('/tes/{tes}', [TestSessionController::class, 'show'])->name('tes.show');
        Route::get('/tes/{tes}/edit', [TestSessionController::class, 'edit'])->name('tes.edit');
        Route::put('/tes/{tes}', [TestSessionController::class, 'update'])->name('tes.update');
        // Tandai selesai dan kirim (ulang) laporan ke Google Sheets.
        Route::post('/tes/{tes}/selesai', App\Http\Controllers\TestSessionReportController::class)->name('tes.selesai');
        Route::post('/tes/{tes}/antropometri', [AnthropometricController::class, 'store'])->name('tes.antropometri.store');
        Route::get('/tes/{tes}/antropometri/{antropometri}', [AnthropometricController::class, 'show'])->name('tes.antropometri.show');
        Route::get('/tes/{tes}/antropometri/{antropometri}/edit', [AnthropometricController::class, 'edit'])->name('tes.antropometri.edit');
        Route::put('/tes/{tes}/antropometri/{antropometri}', [AnthropometricController::class, 'update'])->name('tes.antropometri.update');

        // Hasil tes fisik per atlet pada satu sesi tes (P3).
        Route::get('/tes/{tes}/atlet/{athlete}', [TestResultController::class, 'show'])->name('tes.hasil.show');
        Route::post('/tes/{tes}/atlet/{athlete}', [TestResultController::class, 'store'])->name('tes.hasil.store');

        // Seri readiness satu atlet sebagai JSON; bentuknya mengikuti Policy (D-1).
        Route::get('/api/readiness/atlet/{athlete}/series', ReadinessSeriesController::class)
            ->middleware('throttle:60,1')
            ->name('api.readiness.series');
    });
});
