<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use Illuminate\Support\Carbon;

/**
 * Barang bukan stok dari nota belanja stok (D-445): satu baris = satu transaksi kas & bank (`IdTransaksiKasBank`)
 * yang dicatat bersama belanjanya. Nominal dan akun biaya ada di transaksi itu.
 *
 * @property int $Id
 * @property int $IdTenant
 * @property int $IdPenerimaanBarang
 * @property int $IdTransaksiKasBank
 * @property string $Nama
 * @property int $Urutan
 * @property Carbon|null $DibuatPada
 * @property Carbon|null $DiubahPada
 */
final class PenerimaanBarangBukanStok extends ModelDasar
{
    use MilikTenant;

    protected $table = 'PenerimaanBarangBukanStok';

    protected bool $pakaiUuid = false;
}
