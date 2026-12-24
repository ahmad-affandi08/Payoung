<?php

declare(strict_types=1);

namespace App\Domain\Katalog\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Katalog\Enum\JenisProduk;
use App\Domain\Katalog\Harga\Aksi\SimpanHargaProduk;
use App\Domain\Katalog\Harga\Data\DataBarisHarga;
use App\Domain\Katalog\Harga\Enum\SumberPerubahanHarga;
use App\Domain\Katalog\Model\Produk;
use App\Domain\Katalog\Model\ProdukHarga;
use App\Domain\Katalog\Model\ProdukSatuan;
use App\Domain\Tenant\Layanan\PenguncianTenant;
use Illuminate\Support\Facades\DB;

/**
 * Audit kemudahan pakai #18 (F-03): ubah harga dasar & tambah barcode banyak varian sekaligus dari tabel varian di
 * halaman produk induk. Per varian, harga yang diubah hanya baris harga dasar jumlah minimum 1 pada satuan jual
 * bawaan (harga bertingkat lain dipertahankan) lewat `SimpanHargaProduk` (riwayat & audit harga sama); barcode
 * ditambahkan lewat `TambahBarcodeProduk` (barcode milik produk lain ditolak BR-03.1). Semua atau tidak sama sekali.
 */
final class SimpanVarianMassal
{
    public function __construct(
        private readonly SimpanHargaProduk $simpanHarga,
        private readonly TambahBarcodeProduk $tambahBarcode,
        private readonly KonteksTenant $konteks,
        private readonly PenguncianTenant $penguncian,
    ) {}

    /**
     * @param  list<array{Uuid: string, Harga: ?Uang, Barcode: ?string}>  $baris
     *
     * @throws PelanggaranAturanBisnis BukanIndukVarian, VarianTidakDikenal, IzinHargaDiperlukan, aturan harga/barcode
     */
    public function Jalankan(Produk $induk, array $baris, bool $bolehUbahHarga): int
    {
        if ($induk->Jenis !== JenisProduk::IndukVarian) {
            throw new PelanggaranAturanBisnis('BukanIndukVarian', 'Produk ini tidak punya varian.', 'Baris');
        }

        return DB::transaction(function () use ($induk, $baris, $bolehUbahHarga): int {
            // Harga lama dibaca sesudah kunci tenant supaya perubahan harga yang baru tersimpan tidak tertimpa.
            $this->penguncian->Kunci($this->konteks->Wajib());
            $anak = Produk::query()->where('IdInduk', $induk->Id)->get()->keyBy('Uuid');
            $satuanVarian = ProdukSatuan::query()->whereIn('IdProduk', $anak->whereIn('Uuid', array_column($baris, 'Uuid'))->pluck('Id')->all())
                ->orderByDesc('DefaultJual')->orderBy('Id')->get()->unique('IdProduk')->keyBy('IdProduk');
            $hargaLama = ProdukHarga::query()->whereIn('IdProdukSatuan', $satuanVarian->pluck('Id')->all())->whereNull('IdDaftarHarga')
                ->orderBy('JumlahMinimum')->lockForUpdate()->get()->groupBy('IdProdukSatuan');
            $diubah = 0;

            foreach ($baris as $i => $b) {
                $varian = $anak->get($b['Uuid']);

                if (! $varian instanceof Produk) {
                    throw new PelanggaranAturanBisnis('VarianTidakDikenal', 'Varian tidak ditemukan. Muat ulang halaman.', "Baris.{$i}.Uuid");
                }

                $satuan = $satuanVarian->get($varian->Id);

                if (! $satuan instanceof ProdukSatuan) {
                    continue;
                }

                if ($b['Harga'] !== null) {
                    if (! $bolehUbahHarga) {
                        throw new PelanggaranAturanBisnis('IzinHargaDiperlukan', 'Anda tidak punya izin mengubah harga jual.', "Baris.{$i}.Harga");
                    }

                    $daftar = [new DataBarisHarga(Kuantitas::Dari('1'), $b['Harga'])];

                    foreach ($hargaLama->get($satuan->Id, []) as $h) {
                        if (! Kuantitas::Dari($h->JumlahMinimum)->SamaDengan(Kuantitas::Dari('1'))) {
                            $daftar[] = new DataBarisHarga(Kuantitas::Dari($h->JumlahMinimum), Uang::Dari($h->Harga));
                        }
                    }

                    if ($this->simpanHarga->Jalankan($varian, [$satuan->Id => $daftar], SumberPerubahanHarga::Manual)->CekAdaPerubahan()) {
                        $diubah++;
                    }
                }

                $barcode = trim((string) $b['Barcode']);

                if ($barcode !== '') {
                    $this->tambahBarcode->Jalankan($satuan, $barcode);
                }
            }

            return $diubah;
        });
    }
}
