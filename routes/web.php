<?php

use App\Http\Controllers\AmbangController;
use App\Http\Controllers\AnthropometricController;
use App\Http\Controllers\Api\ReadinessSeriesController;
use App\Http\Controllers\AthleteAccountController;
use App\Http\Controllers\AthleteController;
use App\Http\Controllers\AthleteDetailController;
use App\Http\Controllers\AthleteHomeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\CaborAktifController;
use App\Http\Controllers\Dashboard\BiomotorController;
use App\Http\Controllers\Dashboard\ManagementController;
use App\Http\Controllers\Dashboard\RecoveryController;
use App\Http\Controllers\Dashboard\StrengthController;
use App\Http\Controllers\Dashboard\StrengthTargetController;
use App\Http\Controllers\Dashboard\TeamSummaryController;
use App\Http\Controllers\Dashboard\TodayController;
use App\Http\Controllers\Dev\QuickLoginController;
use App\Http\Controllers\EfektivitasController;
use App\Http\Controllers\LaporanAtletController;
use App\Http\Controllers\LaporanTimController;
use App\Http\Controllers\PeriodisasiController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\ReadinessOnBehalfController;
use App\Http\Controllers\ReadinessQuestionnaireController;
use App\Http\Controllers\RecoveryDecisionController;
use App\Http\Controllers\TestResultController;
use App\Http\Controllers\TestSessionController;
use App\Http\Controllers\TestSessionReportController;
use App\Http\Controllers\TestTableController;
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
        // Kalender periodisasi per cabor: fase latihan dan hari pertandingan.
        Route::get('/periodisasi', [PeriodisasiController::class, 'index'])->name('periodisasi.index');
        Route::get('/efektivitas', [EfektivitasController::class, 'show'])->name('efektivitas');
        Route::put('/efektivitas', [EfektivitasController::class, 'update'])->name('efektivitas.update');
        Route::get('/pengaturan/ambang', [AmbangController::class, 'show'])->name('ambang');
        Route::put('/pengaturan/ambang', [AmbangController::class, 'update'])->name('ambang.update');
        Route::get('/periodisasi/fase/{fase}', [PeriodisasiController::class, 'showFase'])->name('periodisasi.fase.show');
        Route::post('/periodisasi/fase', [PeriodisasiController::class, 'storeFase'])->name('periodisasi.fase.store')->middleware('satu.cabor:fase_baru');
        Route::delete('/periodisasi/fase/{fase}', [PeriodisasiController::class, 'destroyFase'])->name('periodisasi.fase.destroy');
        Route::post('/periodisasi/pertandingan', [PeriodisasiController::class, 'storePertandingan'])->name('periodisasi.pertandingan.store')->middleware('satu.cabor:pertandingan_baru');
        Route::delete('/periodisasi/pertandingan/{pertandingan}', [PeriodisasiController::class, 'destroyPertandingan'])->name('periodisasi.pertandingan.destroy');

        // Dasar ilmiah: indikator, ambang interpretasi, dasar saran pemulihan, dan pustaka.
        Route::view('/dasar-ilmiah', 'pemulihan.dasar-ilmiah')->name('dasar-ilmiah');
        // Cabor aktif: satu saringan cabor untuk semua layar tim, dipilih di sidebar.
        Route::post('/cabor-aktif', CaborAktifController::class)->name('cabor-aktif');
        // Beranda atlet: tugas hari ini (kesiapan, RPE) lebih dulu, data diri sesudahnya.
        Route::get('/saya', AthleteHomeController::class)->name('saya');

        // Dasbor Hari Ini: kesiapan skuad, yang perlu perhatian di atas.
        Route::get('/dasbor', TodayController::class)->name('dasbor.hari-ini');

        // Rekap pemulihan tim: sebaran arah pemulihan, tema saran, dan tindak lanjut.
        Route::get('/dasbor/pemulihan', RecoveryController::class)->name('dasbor.pemulihan');
        Route::post('/dasbor/pemulihan/keputusan/{athlete}', [RecoveryDecisionController::class, 'store'])->name('pemulihan.keputusan');

        // Dasbor Biomotor: rerata tim per item tes dan trennya, tanpa peringkat dan skor gabungan.
        Route::get('/dasbor/biomotor', BiomotorController::class)->name('dasbor.biomotor')->middleware('satu.cabor:perkembangan_tim');

        // Ringkasan tim: heatmap %Performance terhadap benchmark, satu baris per atlet.
        Route::get('/dasbor/ringkasan-tim', TeamSummaryController::class)->name('dasbor.ringkasan-tim')->middleware('satu.cabor:nilai_per_atlet');

        // Kekuatan: peringkat kekuatan relatif dan beban latihan menurut %1RM.
        Route::get('/dasbor/kekuatan', StrengthController::class)->name('dasbor.kekuatan')->middleware('satu.cabor:kekuatan_(1RM)');
        Route::put('/dasbor/kekuatan/target', StrengthTargetController::class)->name('dasbor.kekuatan.target');

        // Ringkasan manajemen: agregat skuad, tanpa data per atlet (CB-4).
        Route::get('/ringkasan', ManagementController::class)->name('ringkasan')->middleware('satu.cabor:ringkasan');

        Route::get('/atlet', [AthleteController::class, 'index'])->name('athletes.index');
        Route::get('/atlet/create', [AthleteController::class, 'create'])->name('athletes.create')->middleware('satu.cabor:tambah_atlet');
        Route::post('/atlet', [AthleteController::class, 'store'])->name('athletes.store')->middleware('satu.cabor:tambah_atlet');
        Route::get('/atlet/{athlete}', [AthleteController::class, 'show'])->name('athletes.show');
        // Detail: readiness 14 hari, beban, dan grafik tes. Dua segmen, jadi tidak bentrok dengan /atlet/{athlete}.
        Route::get('/atlet/{athlete}/detail', AthleteDetailController::class)->name('athletes.detail');
        // Laporan cetak (PDF lewat dialog cetak) per atlet dan per tim; Excel audit hanya untuk tim.
        Route::get('/atlet/{athlete}/laporan', [LaporanAtletController::class, 'show'])->name('laporan.atlet')->middleware('catat.waktu:buat_laporan');
        Route::get('/atlet/{athlete}/laporan/kesiapan', [LaporanAtletController::class, 'kesiapan'])->name('laporan.atlet.kesiapan')->middleware('catat.waktu:buat_laporan');
        Route::get('/laporan', [LaporanTimController::class, 'show'])->name('laporan.tim')->middleware('satu.cabor:laporan_tim')->middleware('catat.waktu:buat_laporan');
        Route::get('/laporan/kesiapan', [LaporanTimController::class, 'kesiapan'])->name('laporan.tim.kesiapan')->middleware('satu.cabor:laporan_kesiapan_tim')->middleware('catat.waktu:buat_laporan');
        Route::get('/laporan/excel', [LaporanTimController::class, 'excel'])->name('laporan.tim.excel')->middleware('satu.cabor:Excel_Biomotor');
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
        Route::post('/readiness', [ReadinessController::class, 'store'])->name('readiness.store')->middleware('catat.waktu:isi_kesiapan');

        // Pelatih fisik mengisi atas nama atlet yang tidak punya ponsel (P4).
        Route::get('/readiness/atlet/{athlete}', [ReadinessOnBehalfController::class, 'create'])
            ->name('readiness.on-behalf.create');
        Route::post('/readiness/atlet/{athlete}', [ReadinessOnBehalfController::class, 'store'])
            ->name('readiness.on-behalf.store')->middleware('catat.waktu:isi_kesiapan');

        // Sesi latihan, kehadiran, dan RPE (P5). Parameter {latihan} supaya tidak
        // bentrok dengan "session" milik Laravel.
        Route::get('/latihan', [TrainingSessionController::class, 'index'])->name('latihan.index');
        Route::get('/latihan/create', [TrainingSessionController::class, 'create'])->name('latihan.create')->middleware('satu.cabor:sesi_latihan_baru');
        Route::post('/latihan', [TrainingSessionController::class, 'store'])->name('latihan.store')->middleware('satu.cabor:sesi_latihan_baru')->middleware('catat.waktu:isi_sesi_latihan');
        Route::get('/latihan/{latihan}', [TrainingSessionController::class, 'show'])->name('latihan.show');
        Route::get('/latihan/{latihan}/edit', [TrainingSessionController::class, 'edit'])->name('latihan.edit');
        Route::put('/latihan/{latihan}', [TrainingSessionController::class, 'update'])->name('latihan.update')->middleware('catat.waktu:isi_sesi_latihan');
        // Atlet mengisi RPE barisnya sendiri; hanya rpe yang bisa diubah dari rute ini.
        Route::put('/latihan/{latihan}/partisipasi/{partisipasi}', [TrainingSessionController::class, 'updateRpe'])
            ->name('latihan.rpe');

        // Sesi tes dan antropometri (P2). Parameter {tes} dan {antropometri}.
        Route::get('/tes', [TestSessionController::class, 'index'])->name('tes.index');
        Route::get('/tes/create', [TestSessionController::class, 'create'])->name('tes.create')->middleware('satu.cabor:sesi_tes_baru');
        Route::post('/tes', [TestSessionController::class, 'store'])->name('tes.store')->middleware('satu.cabor:sesi_tes_baru');
        Route::get('/tes/{tes}', [TestSessionController::class, 'show'])->name('tes.show');
        Route::get('/tes/{tes}/edit', [TestSessionController::class, 'edit'])->name('tes.edit');
        Route::put('/tes/{tes}', [TestSessionController::class, 'update'])->name('tes.update');
        // Tandai selesai dan kirim (ulang) laporan ke Google Sheets.
        Route::post('/tes/{tes}/selesai', TestSessionReportController::class)->name('tes.selesai');
        Route::post('/tes/{tes}/antropometri', [AnthropometricController::class, 'store'])->name('tes.antropometri.store');
        Route::get('/tes/{tes}/antropometri/{antropometri}', [AnthropometricController::class, 'show'])->name('tes.antropometri.show');
        Route::get('/tes/{tes}/antropometri/{antropometri}/edit', [AnthropometricController::class, 'edit'])->name('tes.antropometri.edit');
        Route::put('/tes/{tes}/antropometri/{antropometri}', [AnthropometricController::class, 'update'])->name('tes.antropometri.update');

        // Isi hasil tes semua atlet sekaligus, model tabel Excel.
        Route::get('/tes/{tes}/isi-tabel', [TestTableController::class, 'show'])->name('tes.tabel.show');
        Route::post('/tes/{tes}/isi-tabel', [TestTableController::class, 'store'])->name('tes.tabel.store')->middleware('catat.waktu:isi_hasil_tes');

        // Hasil tes fisik per atlet pada satu sesi tes (P3).
        Route::get('/tes/{tes}/atlet/{athlete}', [TestResultController::class, 'show'])->name('tes.hasil.show');
        Route::post('/tes/{tes}/atlet/{athlete}', [TestResultController::class, 'store'])->name('tes.hasil.store')->middleware('catat.waktu:isi_hasil_tes');

        // Seri readiness satu atlet sebagai JSON; bentuknya mengikuti Policy (D-1).
        Route::get('/api/readiness/atlet/{athlete}/series', ReadinessSeriesController::class)
            ->middleware('throttle:60,1')
            ->name('api.readiness.series');
    });
});
