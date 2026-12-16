<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Pembelian\Data\DataPembayaranHutang;
use App\Domain\Pembelian\Enum\StatusFakturPembelian;
use App\Domain\Pembelian\Model\FakturPembelian;
use App\Domain\Pembelian\Model\Pemasok;
use App\Domain\Pembelian\Model\PembayaranHutang;
use Carbon\CarbonImmutable;

/**
 * Pembayaran hutang pemasok yang dicatat kasir bersamaan dengan kas keluar "Bayar hutang pemasok dari uang laci" (F-04,
 * F-06). Kasir hanya memilih pemasok dan jumlah. Server melunasi faktur terbuka pemasok itu di outlet kasir, mulai dari
 * yang paling lama, lewat `SimpanPembayaranHutang` dengan sumber uang laci (melunasi akun penampung yang baru saja
 * diisi kas keluar itu, jadi kas tidak berkurang dua kali). Jumlah yang melebihi sisa hutang ditolak. Dipanggil
 * `CatatMutasiKas` di transaksi yang sama.
 */
final class CatatPembayaranHutangDariLaciPos
{
    public function __construct(private readonly SimpanPembayaranHutang $simpan) {}

    /**
     * @throws PelanggaranAturanBisnis PemasokTidakDikenal, HutangPemasokTidakCukup, dan galat `SimpanPembayaranHutang`
     */
    public function Jalankan(int $idOutlet, string $uuidPemasok, CarbonImmutable $tanggal, Uang $jumlah, string $namaPencatat, int $idPengguna): PembayaranHutang
    {
        $pemasok = Pemasok::query()->where('Uuid', $uuidPemasok)->first();

        if ($pemasok === null) {
            throw new PelanggaranAturanBisnis('PemasokTidakDikenal', 'Pemasok tidak ditemukan.', 'UuidPemasok');
        }

        $sisaBayar = $jumlah;
        $alokasi = [];
        $faktur = FakturPembelian::query()
            ->where('IdPemasok', $pemasok->Id)
            ->where('IdOutlet', $idOutlet)
            ->where('BelanjaStok', false)
            ->whereNotIn('Status', [StatusFakturPembelian::Dibatalkan->value, StatusFakturPembelian::Lunas->value])
            ->orderBy('Tanggal')
            ->orderBy('Id')
            ->limit(SimpanPembayaranHutang::MAKS_FAKTUR)
            ->get();

        foreach ($faktur as $f) {
            $sisaFaktur = $f->AmbilSisa();

            if ($sisaBayar->Bandingkan(Uang::Nol()) <= 0) {
                break;
            }

            if ($sisaFaktur->Bandingkan(Uang::Nol()) <= 0) {
                continue;
            }

            $bayar = $sisaBayar->Bandingkan($sisaFaktur) < 0 ? $sisaBayar : $sisaFaktur;
            $alokasi[$f->Uuid] = $bayar;
            $sisaBayar = $sisaBayar->Kurangi($bayar);
        }

        if ($sisaBayar->Bandingkan(Uang::Nol()) > 0) {
            $tersedia = $jumlah->Kurangi($sisaBayar);

            throw new PelanggaranAturanBisnis(
                'HutangPemasokTidakCukup',
                "Hutang {$pemasok->Nama} di outlet ini hanya {$tersedia->FormatRupiah()}, kurang dari uang yang keluar {$jumlah->FormatRupiah()}.",
                'UuidPemasokHutang',
            );
        }

        return $this->simpan->Jalankan(new DataPembayaranHutang(
            uuidPemasok: $pemasok->Uuid,
            uuidAkun: '',
            tanggal: $tanggal,
            alokasi: $alokasi,
            catatan: "Dicatat {$namaPencatat} di kasir saat membayar penagih dari uang laci",
            lampiran: null,
            idPengguna: $idPengguna,
            dariUangLaci: true,
        ));
    }
}
