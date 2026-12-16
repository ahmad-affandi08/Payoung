<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Katalog;

use App\Domain\Katalog\Aksi\BuatBarcodeInternalBanyak;
use App\Domain\Katalog\Kueri\BarisLabelProduk;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\NamaTampilUsaha;
use App\Domain\Persediaan\Kueri\RakProduk;
use App\Http\Permintaan\Kelola\Katalog\BuatBarcodeLabelPermintaan;
use App\Http\Permintaan\Kelola\Katalog\HalamanLabelProdukPermintaan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PRD-10 (F-03): halaman Cetak label harga/barcode. Cetaknya sendiri di peramban (lembar A4 stiker atau label gulung);
 * server hanya menyediakan baris (satuan produk + barcode + harga dasar), pencarian untuk menambah baris, dan pembuatan
 * barcode internal atas pilihan sadar pengguna.
 */
final class LabelProdukKontroler extends DasarKatalogKontroler
{
    public function Halaman(HalamanLabelProdukPermintaan $permintaan, BarisLabelProduk $baris, RakProduk $rak, NamaTampilUsaha $namaUsaha): Response
    {
        $dariProduk = $baris->DariProduk($permintaan->AmbilUuidProduk());
        $dariItem = $baris->DariItem($permintaan->AmbilItem());
        $gabungan = [];

        foreach ([...$dariItem['Baris'], ...$dariProduk['Baris']] as $b) {
            $gabungan[$b['Uuid']] ??= $b;
        }

        return Inertia::render('Kelola/Produk/Label', [
            'Baris' => $this->DenganRak(array_slice(array_values($gabungan), 0, BarisLabelProduk::MAKS_BARIS), $rak),
            'Terpotong' => $dariProduk['Terpotong'] || $dariItem['Terpotong'] || count($gabungan) > BarisLabelProduk::MAKS_BARIS,
            'Batas' => ['Baris' => BarisLabelProduk::MAKS_BARIS, 'JumlahPerBaris' => BarisLabelProduk::MAKS_JUMLAH, 'Total' => 5000],
            'Izin' => ['Kelola' => $this->CekIzin(IzinTenant::ProdukKelola)],
            'NamaUsaha' => $namaUsaha->UntukTenant($this->IdTenant()),
        ]);
    }

    public function Cari(Request $permintaan, BarisLabelProduk $baris, RakProduk $rak): JsonResponse
    {
        return response()->json([
            'Data' => $this->DenganRak($baris->Cari(mb_substr(trim($permintaan->string('kata')->toString()), 0, 100), $permintaan->integer('batas', 20)), $rak),
        ]);
    }

    public function BuatBarcode(BuatBarcodeLabelPermintaan $permintaan, BuatBarcodeInternalBanyak $buat): JsonResponse
    {
        /** @var list<string> $satuan */
        $satuan = array_values(array_map(strval(...), (array) $permintaan->validated('Satuan')));

        return response()->json(['Data' => $buat->Jalankan($satuan)]);
    }

    /**
     * Nomor rak datang dari domain Persediaan, jadi digabung di sini, bukan di kueri Katalog.
     *
     * @param  list<array<string, mixed>>  $baris
     * @return list<array<string, mixed>>
     */
    private function DenganRak(array $baris, RakProduk $rak): array
    {
        $kode = $rak->KodePerProduk(array_values(array_unique(array_map(fn (array $b): string => (string) $b['UuidProduk'], $baris))));

        return array_map(fn (array $b): array => $b + ['Rak' => $kode[(string) $b['UuidProduk']] ?? null], $baris);
    }
}
