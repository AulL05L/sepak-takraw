<?php

namespace App\Enums;

/**
 * Fase periodisasi tahunan (Bompa & Buzzichelli, 2019): dua fase persiapan,
 * prakompetisi, kompetisi, dan transisi. Disimpan sebagai string.
 */
enum FasePeriodisasi: string
{
    case PersiapanUmum = 'persiapan_umum';
    case PersiapanKhusus = 'persiapan_khusus';
    case Prakompetisi = 'prakompetisi';
    case Kompetisi = 'kompetisi';
    case Transisi = 'transisi';

    public function label(): string
    {
        return match ($this) {
            self::PersiapanUmum => 'Persiapan umum',
            self::PersiapanKhusus => 'Persiapan khusus',
            self::Prakompetisi => 'Prakompetisi',
            self::Kompetisi => 'Kompetisi',
            self::Transisi => 'Transisi',
        };
    }

    /** Tujuan fase dalam satu kalimat, untuk layar periodisasi. */
    public function tujuan(): string
    {
        return match ($this) {
            self::PersiapanUmum => 'Membangun dasar: daya tahan, kekuatan umum, volume tinggi dengan intensitas sedang.',
            self::PersiapanKhusus => 'Mengubah dasar menjadi kemampuan khusus cabor: kekuatan maksimal, power, teknik.',
            self::Prakompetisi => 'Uji coba dan menajamkan: intensitas tinggi, volume mulai turun.',
            self::Kompetisi => 'Menjaga performa puncak: volume rendah, pemulihan diutamakan di antara pertandingan.',
            self::Transisi => 'Istirahat aktif: memulihkan fisik dan mental sebelum musim berikutnya.',
        };
    }

    /** Fase yang adaptasi latihannya dijaga: pendinginan setelah latihan kekuatan ditahan. */
    public function membangun(): bool
    {
        return $this === self::PersiapanUmum || $this === self::PersiapanKhusus;
    }

    /** Fase yang mengutamakan pulih cepat di antara sesi atau pertandingan. */
    /**
     * Fase yang masih memuat latihan kekuatan: ice bath dan contrast bath
     * ditahan, kecuali pertandingan sudah dekat. Prakompetisi termasuk.
     */
    public function adaLatihanKekuatan(): bool
    {
        return $this->membangun() || $this === self::Prakompetisi;
    }

    public function bertanding(): bool
    {
        return $this === self::Prakompetisi || $this === self::Kompetisi;
    }
}
