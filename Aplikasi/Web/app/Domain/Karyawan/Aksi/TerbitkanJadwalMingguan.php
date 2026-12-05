<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Karyawan\Model\JadwalKerja;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Terbitkan semua shift draf satu outlet pada satu minggu (F-18, D-361, izin `karyawan.kelola`). Setelah terbit, shift
 * terlihat di halaman Absen karyawan dan dipakai absensi, gaji, serta notifikasi. Audit `jadwal-kerja.terbit`.
 */
final class TerbitkanJadwalMingguan
{
    public function __construct(private readonly PencatatAudit $audit) {}

    /** @return int jumlah shift yang diterbitkan */
    public function Jalankan(int $idOutlet, CarbonImmutable $senin, int $idPengguna): int
    {
        return DB::transaction(function () use ($idOutlet, $senin, $idPengguna): int {
            $jumlah = JadwalKerja::query()
                ->where('IdOutlet', $idOutlet)
                ->where('Draf', true)
                ->whereBetween('Tanggal', [$senin->toDateString(), $senin->addDays(6)->toDateString()])
                ->update(['Draf' => false]);

            if ($jumlah > 0) {
                $this->audit->Catat('jadwal-kerja.terbit', null, nilaiBaru: ['IdOutlet' => $idOutlet, 'Senin' => $senin->toDateString(), 'Jumlah' => $jumlah], idPengguna: $idPengguna);
            }

            return $jumlah;
        }, 3);
    }
}
