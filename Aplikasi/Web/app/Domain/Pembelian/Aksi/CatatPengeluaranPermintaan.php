<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Kasir\Aksi\CatatPengeluaranPemilik;
use App\Domain\Kasir\Kueri\InfoKategoriKas;
use App\Domain\Pembelian\Enum\StatusPermintaanPembelian;
use App\Domain\Pembelian\Model\PermintaanPembelian;
use App\Domain\Pembelian\Model\PermintaanPembelianDetail;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat pembelian satu baris bebas permintaan pembelian (D-436, izin `pembelian.kelola`): satu transaksi kas & bank
 * pengeluaran (`CatatPengeluaranPemilik`: Dr akun beban kategori baris, Cr kas/bank sumber, foto nota sebagai lampiran)
 * sebesar nominal nota. Baris menyimpan transaksi dan nominalnya, jadi perkiraan dan kenyataan bisa dibandingkan. Hanya
 * baris bebas dari permintaan yang Disetujui atau sudah DijadikanPo, dan satu baris hanya sekali. Bila permintaan tidak
 * punya barang stok dan semua baris bebasnya sudah dibeli, status menjadi Selesai. Audit `permintaan-pembelian.catat-pengeluaran`.
 */
final class CatatPengeluaranPermintaan
{
    public function __construct(
        private readonly CatatPengeluaranPemilik $catat,
        private readonly InfoKategoriKas $kategori,
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly PencatatAudit $audit,
    ) {}

    /**
     * @throws PelanggaranAturanBisnis StatusTidakSesuai, BarisTidakDikenal, SudahDicatat, JumlahTidakValid, serta galat `CatatPengeluaranPemilik`
     */
    public function Jalankan(PermintaanPembelian $permintaan, int $idBaris, Uang $nominal, string $uuidAkunSumber, CarbonImmutable $tanggal, ?UploadedFile $foto, int $idPengguna): PermintaanPembelianDetail
    {
        if ($nominal->Bandingkan(Uang::Nol()) <= 0) {
            throw new PelanggaranAturanBisnis('JumlahTidakValid', 'Isi nominal sesuai nota, lebih dari Rp 0.', 'Jumlah');
        }

        return DB::transaction(function () use ($permintaan, $idBaris, $nominal, $uuidAkunSumber, $tanggal, $foto, $idPengguna): PermintaanPembelianDetail {
            $terkunci = PermintaanPembelian::query()->whereKey($permintaan->Id)->lockForUpdate()->firstOrFail();

            if (! in_array($terkunci->Status, [StatusPermintaanPembelian::Disetujui, StatusPermintaanPembelian::DijadikanPo, StatusPermintaanPembelian::Dibelanjakan], true)) {
                throw new PelanggaranAturanBisnis('StatusTidakSesuai', "Permintaan berstatus {$terkunci->Status->AmbilLabel()}. Pengeluaran hanya bisa dicatat setelah permintaan disetujui.");
            }

            $baris = PermintaanPembelianDetail::query()->where('IdPermintaanPembelian', $terkunci->Id)->whereKey($idBaris)->lockForUpdate()->first();

            if ($baris === null || ! $baris->BarisBebas() || $baris->IdKategoriKas === null) {
                throw new PelanggaranAturanBisnis('BarisTidakDikenal', 'Baris ini bukan kebutuhan non-stok dari permintaan ini.');
            }

            if ($baris->IdTransaksiKasBank !== null) {
                throw new PelanggaranAturanBisnis('SudahDicatat', "{$baris->NamaProduk} sudah dicatat pengeluarannya.");
            }

            $kategori = $this->kategori->AmbilBanyak([$baris->IdKategoriKas])[$baris->IdKategoriKas] ?? throw new PelanggaranAturanBisnis('KategoriTidakDikenal', 'Kategori biaya baris ini tidak ditemukan.');
            $jumlah = Kuantitas::Dari($baris->Jumlah)->KeDesimal()->strippedOfTrailingZeros();
            $transaksi = $this->catat->Jalankan(
                $kategori['Uuid'],
                $uuidAkunSumber,
                $nominal,
                "{$terkunci->Nomor}, {$baris->NamaProduk} {$jumlah} {$baris->SimbolSatuan}",
                $tanggal,
                $terkunci->IdOutlet,
                $foto,
                $idPengguna,
            );

            $baris->fill(['IdTransaksiKasBank' => $transaksi->Id, 'Realisasi' => $nominal->KeString(), 'DibeliOleh' => $idPengguna, 'DibeliPada' => now()])->save();

            $selesai = $terkunci->Status === StatusPermintaanPembelian::Disetujui
                && ! PermintaanPembelianDetail::query()->where('IdPermintaanPembelian', $terkunci->Id)->where(fn ($q) => $q->whereNotNull('IdProduk')->orWhereNull('IdTransaksiKasBank'))->exists();

            if ($selesai) {
                $terkunci->UbahStatus(StatusPermintaanPembelian::Selesai);
                $terkunci->fill(['DiubahOleh' => $idPengguna])->save();
                $this->riwayat->Catat(PermintaanPembelian::JENIS_DOKUMEN, $terkunci->Id, StatusPermintaanPembelian::Disetujui->value, StatusPermintaanPembelian::Selesai->value, $idPengguna);
            }

            $this->audit->Catat('permintaan-pembelian.catat-pengeluaran', $terkunci, nilaiBaru: [
                'Baris' => $baris->NamaProduk,
                'Perkiraan' => $baris->HargaPerkiraan,
                'Realisasi' => $nominal->KeString(),
                'NomorTransaksi' => $transaksi->Nomor,
                'Selesai' => $selesai,
            ], idPengguna: $idPengguna);

            return $baris;
        }, 3);
    }
}
