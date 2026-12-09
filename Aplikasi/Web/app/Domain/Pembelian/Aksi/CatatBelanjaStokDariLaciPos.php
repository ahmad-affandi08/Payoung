<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Organisasi\Kueri\OutletPenjualan;
use App\Domain\Pembelian\Data\DataBarisPenerimaanBarang;
use App\Domain\Pembelian\Data\DataBelanjaStok;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Belanja stok yang dicatat kasir bersamaan dengan kas keluar "Belanja stok dari uang laci" (D-381): barang masuk lokasi
 * Toko outlet, dibayar dari uang laci (melunasi akun penampung yang baru saja diisi kas keluar itu), tanpa pemasok. Kasir
 * mengisi total per barang dari nota, jadi harga per satuan = total ÷ jumlah dibulatkan ke atas dan selisih pembulatannya
 * jadi diskon baris supaya total baris sama persis dengan nota. Total semua barang tidak boleh melebihi uang yang keluar.
 * Dipanggil `CatatMutasiKas` di transaksi yang sama.
 */
final class CatatBelanjaStokDariLaciPos
{
    public function __construct(
        private readonly SimpanBelanjaStok $simpan,
        private readonly OutletPenjualan $outlet,
    ) {}

    /**
     * @param  list<array{UuidProduk: string, UuidProdukSatuan: string|null, Jumlah: Kuantitas, Total: Uang}>  $barang
     *
     * @throws PelanggaranAturanBisnis BelanjaMelebihiUangLaci, LokasiStokTidakAda, dan galat `SimpanBelanjaStok`
     */
    public function Jalankan(int $idOutlet, int $idPerangkat, CarbonImmutable $tanggal, Uang $uangKeluar, array $barang, string $namaPencatat, int $idPengguna): PenerimaanBarang
    {
        $total = array_reduce($barang, fn (Uang $t, array $b): Uang => $t->Tambah($b['Total']), Uang::Nol());

        if ($total->Bandingkan($uangKeluar) > 0) {
            throw new PelanggaranAturanBisnis('BelanjaMelebihiUangLaci', 'Total barang '.$total->FormatRupiah().' melebihi uang laci yang keluar '.$uangKeluar->FormatRupiah().'.', 'Barang');
        }

        $idGudang = $this->outlet->Ambil($idOutlet, $idPerangkat)?->idGudangToko;

        if ($idGudang === null) {
            throw new PelanggaranAturanBisnis('LokasiStokTidakAda', 'Outlet belum punya lokasi stok Toko untuk menerima barang.', 'Barang');
        }

        return $this->simpan->Jalankan(new DataBelanjaStok(
            uuidPemasok: null,
            idGudang: $idGudang,
            tanggal: $tanggal,
            uuidAkun: '',
            nomorNota: null,
            ongkir: Uang::Nol(),
            catatan: "Dicatat {$namaPencatat} di kasir saat mengambil uang laci",
            baris: array_map(self::Baris(...), $barang),
            lampiran: null,
            idPengguna: $idPengguna,
            dariUangLaci: true,
        ));
    }

    /**
     * Harga = total ÷ jumlah dibulatkan ke atas ke sen; diskon = (harga × jumlah, dibulatkan seperti baris pembelian) − total.
     *
     * @param  array{UuidProduk: string, UuidProdukSatuan: string|null, Jumlah: Kuantitas, Total: Uang}  $b
     */
    public static function Baris(array $b): DataBarisPenerimaanBarang
    {
        $jumlah = $b['Jumlah']->KeDesimal();

        if ($jumlah->isNegativeOrZero()) {
            throw new PelanggaranAturanBisnis('JumlahTidakValid', 'Jumlah barang harus lebih dari 0.', 'Barang');
        }

        $harga = Uang::Dari(BigRational::of($b['Total']->KeString())->dividedBy($jumlah)->toScale(Uang::SKALA, RoundingMode::Up));
        $bruto = Uang::Dari(BigDecimal::of($harga->KeString())->multipliedBy($jumlah)->toScale(Uang::SKALA, RoundingMode::HalfUp));

        return new DataBarisPenerimaanBarang(null, $b['UuidProduk'], $b['UuidProdukSatuan'], $b['Jumlah'], $harga, $bruto->Kurangi($b['Total']));
    }
}
