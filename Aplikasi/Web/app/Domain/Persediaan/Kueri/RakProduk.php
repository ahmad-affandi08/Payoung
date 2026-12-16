<?php

declare(strict_types=1);

namespace App\Domain\Persediaan\Kueri;

use App\Domain\Katalog\Kueri\InfoProdukStok;
use App\Domain\Persediaan\Model\ProdukRak;
use App\Domain\Persediaan\Model\RakGudang;

/**
 * Kueri publik domain Persediaan (F-05c INV-07): kode rak gudang tempat produk ditempatkan, untuk label rak (PRD-10).
 * Produk yang ditempatkan di beberapa rak hanya dilaporkan satu, yaitu penempatan tertua. Rak nonaktif dilewati.
 */
final class RakProduk
{
    public function __construct(private readonly InfoProdukStok $infoProduk) {}

    /**
     * @param  list<string>  $uuidProduk
     * @return array<string, string> kunci = Uuid produk, nilai = kode rak
     */
    public function KodePerProduk(array $uuidProduk): array
    {
        if ($uuidProduk === []) {
            return [];
        }

        $uuidDariId = [];

        foreach ($this->infoProduk->AmbilDariUuid($uuidProduk) as $uuid => $info) {
            $uuidDariId[$info->id] = $uuid;
        }

        if ($uuidDariId === []) {
            return [];
        }

        $kode = RakGudang::query()->where('Aktif', true)->pluck('Kode', 'Id');
        $hasil = [];

        foreach (ProdukRak::query()->whereIn('IdProduk', array_keys($uuidDariId))->orderBy('Id')->get() as $penempatan) {
            $uuid = $uuidDariId[$penempatan->IdProduk] ?? null;

            if ($uuid !== null && ! isset($hasil[$uuid]) && isset($kode[$penempatan->IdRak])) {
                $hasil[$uuid] = (string) $kode[$penempatan->IdRak];
            }
        }

        return $hasil;
    }
}
