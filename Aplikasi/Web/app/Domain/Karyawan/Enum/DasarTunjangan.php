<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/**
 * Dasar tunjangan tetap karyawan (F-18, D-376). `Tetap` = jumlah sama tiap siklus gaji (tunjangan jabatan), ikut prorata
 * bila mulai atau berhenti kerja di tengah periode. `PerHariMasuk` = jumlah × hari masuk periode itu (uang makan, uang
 * transport), hari masuk sama dengan dasar upah harian: tanggal berabsen + cuti berbayar berjadwal.
 */
enum DasarTunjangan: string
{
    case Tetap = 'Tetap';
    case PerHariMasuk = 'PerHariMasuk';

    public function AmbilLabel(): string
    {
        return match ($this) {
            self::Tetap => 'Per siklus gaji',
            self::PerHariMasuk => 'Per hari masuk',
        };
    }
}
