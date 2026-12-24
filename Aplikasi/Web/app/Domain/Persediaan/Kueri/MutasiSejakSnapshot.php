<?php

declare(strict_types=1);

namespace App\Domain\Persediaan\Kueri;

use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Persediaan\Model\MutasiStok;
use App\Domain\Persediaan\Model\StokOpnameDetail;
use Brick\Math\BigDecimal;

/**
 * BR-05.3: Σ mutasi produk (atau batch/nomor seri) di satu lokasi sesudah penanda snapshot tiap baris opname. Baris yang
 * penanda snapshot-nya sama (umumnya semua baris satu opname) dihitung dalam satu kueri `GROUP BY`, bukan satu kueri per
 * baris selagi saldo semua produk terkunci.
 */
final class MutasiSejakSnapshot
{
    public const PRODUK = 'IdProduk';

    public const BATCH = 'IdBatchStok';

    public const SERI = 'IdNomorSeri';

    /**
     * @param  iterable<StokOpnameDetail>  $baris
     * @param  callable(StokOpnameDetail): (self::PRODUK|self::BATCH|self::SERI)  $kolom  tingkat pelacakan baris
     * @return array<int, Kuantitas> Σ mutasi per Id baris opname
     */
    public function Hitung(iterable $baris, int $idGudang, callable $kolom): array
    {
        $kelompok = [];

        foreach ($baris as $d) {
            $kelompok[$kolom($d)][$d->IdMutasiSnapshot][] = $d;
        }

        $hasil = [];

        foreach ($kelompok as $namaKolom => $perSnapshot) {
            foreach ($perSnapshot as $snapshot => $isi) {
                $jumlah = [];

                foreach (array_chunk(array_values(array_unique(array_map(fn (StokOpnameDetail $d): int => $d->IdProduk, $isi))), 1000) as $potongan) {
                    foreach (MutasiStok::query()
                        ->where('IdGudang', $idGudang)
                        ->where('Id', '>', $snapshot)
                        ->whereIn('IdProduk', $potongan)
                        ->groupBy(array_values(array_unique(['IdProduk', $namaKolom])))
                        ->selectRaw("IdProduk, {$namaKolom} as Kunci, SUM(Jumlah) as Total")
                        ->toBase()
                        ->get() as $m) {
                        $jumlah["{$m->IdProduk}|{$m->Kunci}"] = (string) $m->Total;
                    }
                }

                foreach ($isi as $d) {
                    // Batch/nomor seri yang belum pernah tercatat (null) tidak punya mutasi.
                    $kunci = "{$d->IdProduk}|".($d->getAttribute($namaKolom) ?? 0);
                    $hasil[$d->Id] = Kuantitas::Dari(BigDecimal::of($jumlah[$kunci] ?? '0')->toScale(Kuantitas::SKALA));
                }
            }
        }

        return $hasil;
    }
}
