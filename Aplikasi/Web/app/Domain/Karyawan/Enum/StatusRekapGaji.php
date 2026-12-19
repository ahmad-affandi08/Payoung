<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Enum;

/**
 * Status rekap gaji (F-18 bagian 3, D-376): `Draf` masih bisa diubah/dihapus, `Disetujui` terkunci dan siap dibayar
 * (bisa dikembalikan ke draf), `Dibayar` sudah dijurnal (append-only,
 * koreksinya lewat pembatalan yang membalik jurnal, D-441).
 */
enum StatusRekapGaji: string
{
    case Draf = 'Draf';
    case Disetujui = 'Disetujui';
    case Dibayar = 'Dibayar';

    public function AmbilLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Disetujui => 'Disetujui',
            self::Dibayar => 'Dibayar',
        };
    }

    public function BisaBerubahKe(self $tujuan): bool
    {
        return match ($this) {
            self::Draf => $tujuan === self::Disetujui,
            self::Disetujui => $tujuan === self::Dibayar || $tujuan === self::Draf,
            // D-441: hanya lewat `BatalkanPembayaranRekapGaji` (jurnal dibalik).
            self::Dibayar => $tujuan === self::Draf,
        };
    }
}
