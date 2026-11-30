<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TestSession;
use App\Support\Laporan\GoogleSheetsClient;
use App\Support\Laporan\LaporanSesiTes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * "Tandai selesai" pada sesi tes: menandai sesi selesai, lalu mengirim
 * hasilnya ke laporan Google Sheets. Tombol yang sama dipakai untuk mengirim
 * ulang sesudah hasil dibetulkan; tab di Sheets ditimpa, tidak digandakan.
 *
 * Pengiriman dikerjakan langsung di permintaan ini, bukan antrean: pelatih
 * perlu tahu saat itu juga apakah laporannya sudah masuk, dan satu tab untuk
 * dua puluhan atlet selesai dalam beberapa detik. Kalau Google menolak,
 * sesi tetap tercatat selesai dan galatnya disimpan untuk ditampilkan.
 */
class TestSessionReportController extends Controller
{
    public function __invoke(Request $request, TestSession $tes): RedirectResponse
    {
        $this->authorize('update', $tes);

        $baru = $tes->completed_at === null;
        if ($baru) {
            $tes->completed_at = now();
        }

        $klien = app(GoogleSheetsClient::class);

        if (! $klien->siap()) {
            $tes->sheets_error = 'Google Sheets belum disetel di server.';
            $tes->save();

            AuditLog::record($request->user(), 'tes.sesi_selesai', $tes, ['sheets' => 'belum_disetel']);

            return redirect("/tes/{$tes->id}")->with('status', ($baru ? 'Sesi tes ditandai selesai. ' : '')
                .'Laporan belum dikirim: Google Sheets belum disetel di server.');
        }

        try {
            $klien->tulisTab(LaporanSesiTes::judulTab($tes), LaporanSesiTes::baris($tes));
            $tes->sheets_sent_at = now();
            $tes->sheets_error = null;
            $pesan = 'Laporan terkirim ke Google Sheets.';
        } catch (Throwable $e) {
            // Pesan galat disimpan untuk layar, dipotong supaya muat di kolomnya.
            $tes->sheets_error = mb_substr($e->getMessage(), 0, 500);
            $pesan = 'Laporan GAGAL dikirim ke Google Sheets. Coba kirim ulang; keterangannya ada di bawah.';
            report($e);
        }

        $tes->save();

        AuditLog::record($request->user(), $baru ? 'tes.sesi_selesai' : 'tes.laporan_dikirim_ulang', $tes, [
            'sheets' => $tes->sheets_error === null ? 'terkirim' : 'gagal',
        ]);

        return redirect("/tes/{$tes->id}")->with('status', ($baru ? 'Sesi tes ditandai selesai. ' : '').$pesan);
    }
}
