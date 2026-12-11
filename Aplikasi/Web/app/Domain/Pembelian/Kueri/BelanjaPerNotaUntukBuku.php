<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Kueri;

use App\Domain\Bersama\Dokumen\Enum\StatusDokumenTerposting;
use App\Domain\Pembelian\Model\FakturPembelian;
use App\Domain\Pembelian\Model\PenerimaanBarang;

/**
 * Belanja per nota beserta barangnya untuk lembar "Belanja per nota" di buku Excel laporan keuangan (D-401). Satu
 * baris per barang pada penerimaan barang yang tercatat (belanja stok juga lewat penerimaan), diurut tanggal lalu
 * nomor, tanpa dokumen yang dibatalkan.
 */
final class BelanjaPerNotaUntukBuku
{
    /** Baris paling banyak dalam satu lembar. */
    public const BATAS_BARIS = 20000;

    public function __construct(private readonly PetaNamaPembelian $peta) {}

    /**
     * @param  list<int>|null  $idOutlet  null = semua outlet
     * @return array{Baris: list<array<string, mixed>>, Terpotong: bool}
     */
    public function Ambil(string $dari, string $sampai, ?array $idOutlet): array
    {
        $nota = PenerimaanBarang::query()
            ->where('Status', StatusDokumenTerposting::Diposting->value)
            ->whereBetween('Tanggal', [$dari, $sampai])
            ->when($idOutlet !== null, fn ($k) => $k->whereIn('IdOutlet', $idOutlet === [] ? [0] : $idOutlet))
            ->with('Detail')
            ->orderBy('Tanggal')
            ->orderBy('Nomor')
            ->get();

        if ($nota->isEmpty()) {
            return ['Baris' => [], 'Terpotong' => false];
        }

        $pemasok = $this->peta->Pemasok($nota->pluck('IdPemasok')->all());
        $faktur = FakturPembelian::query()->whereIn('Id', array_values(array_filter($nota->pluck('IdFakturPembelian')->all(), 'is_int')))->pluck('Nomor', 'Id');
        $hasil = [];

        foreach ($nota as $n) {
            foreach ($n->Detail as $d) {
                if (count($hasil) >= self::BATAS_BARIS) {
                    return ['Baris' => $hasil, 'Terpotong' => true];
                }

                $hasil[] = [
                    'Tanggal' => $n->Tanggal->toDateString(),
                    'Nomor' => $n->Nomor,
                    'NomorSuratJalan' => $n->NomorSuratJalan ?? '',
                    'Pemasok' => $n->IdPemasok === null ? '' : ($pemasok[$n->IdPemasok]['Nama'] ?? ''),
                    'IdOutlet' => $n->IdOutlet,
                    'Jenis' => $n->BelanjaStok ? 'Belanja stok' : ($n->IdPesananPembelian === null ? 'Tanpa pesanan' : 'Dari pesanan'),
                    'Faktur' => $n->IdFakturPembelian === null ? '' : (string) ($faktur[$n->IdFakturPembelian] ?? ''),
                    'Barang' => $d->NamaProduk,
                    'Sku' => $d->Sku ?? '',
                    'Jumlah' => $d->Jumlah,
                    'Satuan' => $d->SimbolSatuan,
                    'Harga' => $d->Harga,
                    'Diskon' => $d->Diskon,
                    'Subtotal' => $d->Subtotal,
                ];
            }
        }

        return ['Baris' => $hasil, 'Terpotong' => false];
    }
}
