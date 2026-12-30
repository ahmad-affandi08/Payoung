<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusAturanKomisi;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Model\AturanKomisi;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\TargetPenjualan;

/**
 * Staf yang bisa dipilih sebagai pelayan baris penjualan di POS (F-18, data awal `Karyawan`): karyawan aktif
 * berpangkalan di outlet ini atau tanpa outlet utama, urut nama. Kosong bila toko tidak punya aturan komisi aktif maupun
 * target per karyawan (D-461): tanpa keduanya pilihan itu tidak berguna, dan kasir versi lama pun ikut menyembunyikannya.
 */
final class KaryawanPos
{
    /**
     * @return list<array{Uuid: string, Nama: string, Jabatan: string|null}>
     */
    public function Ambil(int $idOutlet): array
    {
        // Target bulan lalu ke belakang sudah lewat. Mundur satu hari supaya aman di pergantian bulan semua zona waktu.
        $dipakai = AturanKomisi::query()->where('Status', StatusAturanKomisi::Aktif->value)->exists()
            || TargetPenjualan::query()->whereNotNull('IdKaryawan')->where('Periode', '>=', now()->subDay()->format('Y-m'))->exists();

        if (! $dipakai) {
            return [];
        }

        return array_values(Karyawan::query()
            ->where('Status', StatusKaryawan::Aktif->value)
            ->where(fn ($k) => $k->whereNull('IdOutlet')->orWhere('IdOutlet', $idOutlet))
            ->orderBy('Nama')
            ->get(['Uuid', 'Nama', 'Jabatan'])
            ->map(fn (Karyawan $k): array => ['Uuid' => $k->Uuid, 'Nama' => $k->Nama, 'Jabatan' => $k->Jabatan])
            ->all());
    }
}
