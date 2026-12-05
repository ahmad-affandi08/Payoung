<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/** Jawaban karyawan atas shift yang sudah terbit (F-18, D-361). Belum dijawab = null. */
enum KonfirmasiJadwal: string
{
    case Diterima = 'Diterima';
    case Ditolak = 'Ditolak';
}
