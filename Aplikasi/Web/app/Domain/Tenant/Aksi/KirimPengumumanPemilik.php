<?php

declare(strict_types=1);

namespace App\Domain\Tenant\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Tenant\Kueri\PengumumanPemilikAktif;
use App\Domain\Tenant\Model\PengumumanPemilik;

/**
 * Pemilik mengirim pengumuman ke layar kasir semua outlet (D-391) atau mencabutnya. Paling banyak `MAKS_AKTIF`
 * pengumuman aktif sekaligus supaya banner kasir tetap ringkas.
 */
final class KirimPengumumanPemilik
{
    public const MAKS_AKTIF = 5;

    public function __construct(private readonly PengumumanPemilikAktif $aktif) {}

    public function Kirim(int $idPengguna, string $judul, string $isi, int $lamaHari): PengumumanPemilik
    {
        if ($this->aktif->Kueri()->count() >= self::MAKS_AKTIF) {
            throw new PelanggaranAturanBisnis('PengumumanTerlaluBanyak', 'Sudah ada '.self::MAKS_AKTIF.' pengumuman aktif. Cabut salah satu dulu.', 'Judul', 422);
        }

        return PengumumanPemilik::query()->create([
            'IdTenant' => app(KonteksTenant::class)->Wajib(),
            'IdPengguna' => $idPengguna,
            'Judul' => $judul,
            'Isi' => $isi,
            'TampilSampai' => now()->addDays($lamaHari),
        ]);
    }

    public function Cabut(string $uuid): void
    {
        $baris = $this->aktif->Kueri()->where('Uuid', strtoupper($uuid))->first();
        abort_if($baris === null, 404);
        $baris->update(['DicabutPada' => now()]);
    }
}
