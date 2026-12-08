<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/** Tingkat risiko lingkungan kerja untuk iuran JKK (PP 44/2015), dipilih sekali per usaha (D-380). */
enum TingkatRisikoJkk: string
{
    case SangatRendah = 'SangatRendah';
    case Rendah = 'Rendah';
    case Sedang = 'Sedang';
    case Tinggi = 'Tinggi';
    case SangatTinggi = 'SangatTinggi';

    public function AmbilLabel(): string
    {
        return match ($this) {
            self::SangatRendah => 'Sangat rendah (toko, kantor, kafe)',
            self::Rendah => 'Rendah',
            self::Sedang => 'Sedang',
            self::Tinggi => 'Tinggi',
            self::SangatTinggi => 'Sangat tinggi',
        };
    }
}
