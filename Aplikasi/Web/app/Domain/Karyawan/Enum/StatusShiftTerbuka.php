<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/**
 * Status shift kosong (F-18, D-361): terbuka untuk diambil, diajukan seorang karyawan dan menunggu pengelola, terisi
 * (sudah menjadi jadwal karyawan itu), atau dibatalkan pengelola. Ditolak kembali menjadi terbuka.
 */
enum StatusShiftTerbuka: string
{
    case Terbuka = 'Terbuka';
    case Diajukan = 'Diajukan';
    case Terisi = 'Terisi';
    case Dibatalkan = 'Dibatalkan';

    public function AmbilLabel(): string
    {
        return match ($this) {
            self::Terbuka => 'Belum diambil',
            self::Diajukan => 'Menunggu persetujuan',
            self::Terisi => 'Terisi',
            self::Dibatalkan => 'Dibatalkan',
        };
    }
}
