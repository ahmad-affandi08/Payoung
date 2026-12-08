<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/** Program iuran BPJS di rekap gaji (D-380). Kesehatan = BPJS Kesehatan, sisanya BPJS Ketenagakerjaan. */
enum ProgramBpjs: string
{
    case Kesehatan = 'Kesehatan';
    case Jht = 'Jht';
    case Jp = 'Jp';
    case Jkk = 'Jkk';
    case Jkm = 'Jkm';

    public function AmbilLabel(): string
    {
        return match ($this) {
            self::Kesehatan => 'BPJS Kesehatan',
            self::Jht => 'JHT',
            self::Jp => 'JP',
            self::Jkk => 'JKK',
            self::Jkm => 'JKM',
        };
    }
}
