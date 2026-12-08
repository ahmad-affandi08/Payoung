<?php

declare(strict_types=1);

namespace App\Domain\Kasir\Penangan;

use App\Domain\Bersama\Peristiwa\PeristiwaIntegrasi;
use App\Domain\Kasir\Tugas\BeritahuSelisihKasShiftTugas;

/**
 * D-366 (OWN-03): penutupan shift berselisih kas → tugas antrean `BeritahuSelisihKasShiftTugas`. Penyaring ini berjalan
 * sinkron setelah commit (peristiwa `ShouldDispatchAfterCommit`), sama seperti `AntrekanWebhookIntegrasi`: peristiwa
 * integrasi lain (perubahan produk, posting stok, penjualan) tidak lagi mengirim tugas antrean yang kosong (D-374).
 */
final class BeritahuSelisihKasShift
{
    public function handle(PeristiwaIntegrasi $peristiwa): void
    {
        if ($peristiwa->jenis !== 'shift.ditutup' || ! is_string($peristiwa->data['Selisih'] ?? null)) {
            return;
        }

        BeritahuSelisihKasShiftTugas::dispatch($peristiwa->idTenant, $peristiwa->idDokumen, $peristiwa->kunci, $peristiwa->data);
    }
}
