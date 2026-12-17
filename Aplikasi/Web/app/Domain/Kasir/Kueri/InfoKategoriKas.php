<?php

declare(strict_types=1);

namespace App\Domain\Kasir\Kueri;

use App\Domain\Kasir\Enum\JenisKategoriKas;
use App\Domain\Kasir\Model\KategoriKas;

/**
 * Kategori kas untuk domain lain (permintaan pembelian, D-436): cari kategori keluar yang aktif dari Uuid, dan ambil
 * nama kategori dari Id (tetap terbaca walau kategorinya sudah dinonaktifkan).
 */
final class InfoKategoriKas
{
    /**
     * @param  list<string>  $uuid
     * @return array<string, array{Id: int, Uuid: string, Nama: string}> kunci = Uuid
     */
    public function AmbilKeluarAktif(array $uuid): array
    {
        if ($uuid === []) {
            return [];
        }

        $hasil = [];

        foreach (KategoriKas::query()->whereIn('Uuid', $uuid)->where('Jenis', JenisKategoriKas::Keluar->value)->where('Aktif', true)->get() as $k) {
            $hasil[$k->Uuid] = ['Id' => $k->Id, 'Uuid' => $k->Uuid, 'Nama' => $k->Nama];
        }

        return $hasil;
    }

    /**
     * @param  list<int>  $id
     * @return array<int, array{Uuid: string, Nama: string}> kunci = Id
     */
    public function AmbilBanyak(array $id): array
    {
        if ($id === []) {
            return [];
        }

        $hasil = [];

        foreach (KategoriKas::query()->whereIn('Id', $id)->get() as $k) {
            $hasil[$k->Id] = ['Uuid' => $k->Uuid, 'Nama' => $k->Nama];
        }

        return $hasil;
    }
}
