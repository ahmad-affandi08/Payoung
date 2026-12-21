<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Kasir\Aksi\CatatPengeluaranPemilik;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PenerimaanBarangBukanStok;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Barang bukan stok dari nota belanja yang sama (D-444, F-04): sabun, tusukan, gas, dan sejenisnya dicatat sebagai
 * pengeluaran biaya sesuai kategorinya, dibayar dari akun kas/bank belanja stok, tanpa mendaftarkan produk dan tanpa
 * menyentuh stok. Dipanggil di dalam transaksi belanja stok supaya keduanya berhasil atau batal bersama.
 * Audit `belanja-stok.barang-bukan-stok`.
 */
final class CatatBarangBukanStokBelanja
{
    public const MAKS_BARIS = 50;

    public function __construct(
        private readonly CatatPengeluaranPemilik $catat,
        private readonly PencatatAudit $audit,
    ) {}

    /**
     * @param  list<array{Nama: string, UuidKategori: string, Nominal: Uang}>  $barang
     *
     * @throws PelanggaranAturanBisnis JumlahTidakValid, KategoriTidakDikenal, SumberTidakDikenal
     */
    public function Jalankan(PenerimaanBarang $belanja, array $barang, string $uuidAkun, CarbonImmutable $tanggal, int $idPengguna): void
    {
        if ($barang === []) {
            return;
        }

        DB::transaction(function () use ($belanja, $barang, $uuidAkun, $tanggal, $idPengguna): void {
            $nomor = [];

            foreach (array_values($barang) as $urutan => $b) {
                if ($b['Nominal']->Bandingkan(Uang::Nol()) <= 0) {
                    throw new PelanggaranAturanBisnis('JumlahTidakValid', "Isi jumlah rupiah {$b['Nama']} lebih dari Rp 0.", 'BarangBukanStok');
                }

                $transaksi = $this->catat->Jalankan($b['UuidKategori'], $uuidAkun, $b['Nominal'], mb_substr("Belanja stok {$belanja->Nomor}, {$b['Nama']}", 0, 255), $tanggal, $belanja->IdOutlet, null, $idPengguna);
                PenerimaanBarangBukanStok::query()->create(['IdPenerimaanBarang' => $belanja->Id, 'IdTransaksiKasBank' => $transaksi->Id, 'Nama' => mb_substr($b['Nama'], 0, 150), 'Urutan' => $urutan]);
                $nomor[] = ['Barang' => $b['Nama'], 'Jumlah' => $b['Nominal']->KeString(), 'NomorTransaksi' => $transaksi->Nomor];
            }

            $this->audit->Catat('belanja-stok.barang-bukan-stok', $belanja, nilaiBaru: ['Nomor' => $belanja->Nomor, 'Barang' => $nomor], idPengguna: $idPengguna);
        });
    }
}
