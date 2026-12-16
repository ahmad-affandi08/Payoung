<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Kueri;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Pembelian\Enum\StatusFakturPembelian;
use App\Domain\Pembelian\Model\FakturPembelian;
use App\Domain\Pembelian\Model\Pemasok;

/**
 * Kueri publik domain Pembelian (D-422): pemasok yang masih berhutang di satu outlet beserta total sisa hutangnya, untuk
 * pilihan pemasok di kas keluar "Bayar hutang pemasok dari uang laci" di aplikasi Kasir. Faktur belanja stok langsung
 * dan faktur dibatalkan atau lunas tidak dihitung. Urut nama pemasok.
 */
final class HutangPemasokOutlet
{
    public const MAKS_PEMASOK = 200;

    /**
     * @return list<array{Uuid: string, Nama: string, SisaHutang: string}>
     */
    public function Ambil(int $idOutlet): array
    {
        $sisa = [];

        foreach (FakturPembelian::query()
            ->where('IdOutlet', $idOutlet)
            ->where('BelanjaStok', false)
            ->whereNotIn('Status', [StatusFakturPembelian::Dibatalkan->value, StatusFakturPembelian::Lunas->value])
            ->get() as $faktur) {
            $sisa[$faktur->IdPemasok] = ($sisa[$faktur->IdPemasok] ?? Uang::Nol())->Tambah($faktur->AmbilSisa());
        }

        $sisa = array_filter($sisa, fn (Uang $u): bool => $u->Bandingkan(Uang::Nol()) > 0);

        if ($sisa === []) {
            return [];
        }

        return array_values(Pemasok::query()->whereIn('Id', array_keys($sisa))->orderBy('Nama')->limit(self::MAKS_PEMASOK)->get()
            ->map(fn (Pemasok $p): array => ['Uuid' => $p->Uuid, 'Nama' => $p->Nama, 'SisaHutang' => $sisa[$p->Id]->KeString()])
            ->all());
    }
}
