<?php

declare(strict_types=1);

namespace App\Domain\Penjualan\Kueri;

use App\Domain\Organisasi\Kueri\OutletPenjualan;
use App\Domain\Penjualan\Model\PengaturanTokoOnline;

/**
 * F-17: apakah toko online melayani satu outlet — pengaturan tenant aktif **dan** sakelar outletnya hidup. Dipakai
 * data awal POS supaya aplikasi kasir tidak menampilkan menu Pesanan toko online di outlet yang tidak melayaninya.
 * `CekMenerimaPesanan` (D-374) juga menghitung QR meja dan kios.
 */
final class StatusTokoOnlineOutlet
{
    public function __construct(private readonly OutletPenjualan $outlet) {}

    public function CekAktif(?int $idOutlet): bool
    {
        if ($idOutlet === null || PengaturanTokoOnline::query()->value('Aktif') !== true) {
            return false;
        }

        return $this->outlet->CekTokoOnlineAktif($idOutlet);
    }

    /**
     * D-374: apakah kasir outlet ini perlu memantau pesanan online. Pesanan bayar QRIS dari QR meja dan kios masuk lewat
     * jalur pesanan online (`PesananOnline.Sumber` Meja/Kios), jadi kasir tetap perlu diberi tahu walau toko onlinenya
     * mati.
     */
    public function CekMenerimaPesanan(?int $idOutlet): bool
    {
        return $idOutlet !== null && ($this->CekAktif($idOutlet) || $this->outlet->CekPesanSendiriAtauKiosAktif($idOutlet));
    }
}
