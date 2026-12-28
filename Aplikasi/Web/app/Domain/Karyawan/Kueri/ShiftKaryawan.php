<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\ShiftKerja;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;

/**
 * Shift terbit satu karyawan pada satu tanggal (F-18, D-458): petunjuk di formulir catat dan koreksi absensi. Pengguna yang
 * dibatasi outlet hanya melihat shift di outletnya. Jadwal yang jamnya diketik sendiri tidak punya nama shift.
 */
final class ShiftKaryawan
{
    public function __construct(private readonly PetaUuidOutlet $outlet) {}

    /**
     * @param  list<int>|null  $idOutletBoleh
     * @return list<array{Nama: string|null, Jam: string, NamaOutlet: string|null}>
     */
    public function Ambil(int $idKaryawan, string $tanggal, ?array $idOutletBoleh): array
    {
        $jadwal = JadwalKerja::query()->terbit()
            ->where('IdKaryawan', $idKaryawan)
            ->where('Tanggal', $tanggal)
            ->when($idOutletBoleh !== null, fn ($k) => $k->whereIn('IdOutlet', $idOutletBoleh ?? []))
            ->orderBy('JamMulai')
            ->get();

        if ($jadwal->isEmpty()) {
            return [];
        }

        $namaShift = ShiftKerja::query()->whereKey($jadwal->pluck('IdShiftKerja')->filter()->unique()->all())->pluck('Nama', 'Id');
        $namaOutlet = array_column($this->outlet->AmbilRingkas(array_values(array_unique(array_map('intval', $jadwal->pluck('IdOutlet')->all())))), 'Nama', 'Id');

        return array_values($jadwal->map(fn (JadwalKerja $j): array => [
            'Nama' => $j->IdShiftKerja === null ? null : $namaShift->get($j->IdShiftKerja),
            'Jam' => "{$j->JamMulai}–{$j->JamSelesai}",
            'NamaOutlet' => $namaOutlet[$j->IdOutlet] ?? null,
        ])->all());
    }
}
