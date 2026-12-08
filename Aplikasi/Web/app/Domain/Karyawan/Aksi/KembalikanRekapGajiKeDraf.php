<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Model\RekapGaji;
use Illuminate\Support\Facades\DB;

/**
 * Rekap gaji yang sudah disetujui dikembalikan ke draf supaya bisa diubah lagi (F-18, D-376, izin
 * `karyawan.gaji.setujui`). Rekap yang sudah dibayar tidak bisa. Audit `rekap-gaji.kembalikan`, riwayat status dokumen.
 */
final class KembalikanRekapGajiKeDraf
{
    public function __construct(
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly PencatatAudit $audit,
    ) {}

    public function Jalankan(RekapGaji $rekap, int $idPengguna): RekapGaji
    {
        return DB::transaction(function () use ($rekap, $idPengguna): RekapGaji {
            $rekap = $this->KunciDisetujui($rekap);
            $this->riwayat->Catat(RekapGaji::JENIS_DOKUMEN, $rekap->Id, StatusRekapGaji::Disetujui->value, StatusRekapGaji::Draf->value, $idPengguna);
            $rekap->fill(['Status' => StatusRekapGaji::Draf, 'DisetujuiOleh' => null, 'DisetujuiPada' => null])->save();
            $this->audit->Catat('rekap-gaji.kembalikan', $rekap, ['Status' => StatusRekapGaji::Disetujui->value], ['Status' => StatusRekapGaji::Draf->value], idPengguna: $idPengguna);

            return $rekap;
        });
    }

    private function KunciDisetujui(RekapGaji $rekap): RekapGaji
    {
        $rekap = RekapGaji::query()->whereKey($rekap->Id)->lockForUpdate()->firstOrFail();

        if (! $rekap->Status->BisaBerubahKe(StatusRekapGaji::Draf)) {
            throw $rekap->Status === StatusRekapGaji::Dibayar
                ? new PelanggaranAturanBisnis('RekapSudahDibayar', 'Rekap gaji yang sudah dibayar tidak bisa dikembalikan ke draf.')
                : new PelanggaranAturanBisnis('RekapBelumDisetujui', 'Rekap gaji ini masih draf.');
        }

        return $rekap;
    }
}
