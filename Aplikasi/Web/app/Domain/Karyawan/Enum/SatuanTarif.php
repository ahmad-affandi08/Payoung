<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/**
 * Satuan tarif lembur dan potongan kehadiran karyawan (F-18, D-358). `Nominal` = rupiah per jam/menit/hari.
 * `Persen` = persen dari upah: lembur dan terlambat dari upah sejam (upah per menit = upah sejam ÷ 60), tidak masuk dari
 * upah sehari. Cara menghitung upah sejam dan sehari ada di `PenghitungTarifKehadiran`.
 */
enum SatuanTarif: string
{
    case Nominal = 'Nominal';
    case Persen = 'Persen';
}
