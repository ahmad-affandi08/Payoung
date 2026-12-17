<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Pembelian\Enum\StatusPermintaanPembelian;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PermintaanPembelian;
use Illuminate\Support\Facades\DB;

/**
 * Menandai permintaan pembelian yang Disetujui sebagai sudah dibelanjakan langsung (D-437, izin `pembelian.kelola`):
 * belanja stok tanpa pemasok dari barang-barang permintaan itu. Tidak mengubah stok atau jurnal, itu sudah dilakukan
 * belanja stoknya. Satu permintaan paling banyak satu belanja. Audit `permintaan-pembelian.belanja-langsung`.
 */
final class TautkanBelanjaKePermintaan
{
    public function __construct(
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly PencatatAudit $audit,
    ) {}

    /**
     * @throws PelanggaranAturanBisnis StatusTidakSesuai
     */
    public function Jalankan(PermintaanPembelian $permintaan, PenerimaanBarang $penerimaan, int $idPengguna): void
    {
        DB::transaction(function () use ($permintaan, $penerimaan, $idPengguna): void {
            $terkunci = PermintaanPembelian::query()->whereKey($permintaan->Id)->lockForUpdate()->firstOrFail();

            if ($terkunci->Status !== StatusPermintaanPembelian::Disetujui) {
                throw new PelanggaranAturanBisnis('StatusTidakSesuai', "Permintaan pembelian berstatus {$terkunci->Status->AmbilLabel()} tidak bisa dibelanjakan. Hanya yang disetujui.");
            }

            $terkunci->UbahStatus(StatusPermintaanPembelian::Dibelanjakan);
            $terkunci->fill(['IdPenerimaanBarang' => $penerimaan->Id, 'DiubahOleh' => $idPengguna])->save();

            $this->riwayat->Catat(PermintaanPembelian::JENIS_DOKUMEN, $terkunci->Id, StatusPermintaanPembelian::Disetujui->value, StatusPermintaanPembelian::Dibelanjakan->value, $idPengguna);
            $this->audit->Catat('permintaan-pembelian.belanja-langsung', $terkunci, ['Status' => StatusPermintaanPembelian::Disetujui->value], [
                'Status' => StatusPermintaanPembelian::Dibelanjakan->value,
                'NomorPenerimaan' => $penerimaan->Nomor,
            ], idPengguna: $idPengguna);
        }, 3);
    }
}
