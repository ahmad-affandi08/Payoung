<?php

declare(strict_types=1);

namespace App\Domain\Promo\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Promo\Enum\StatusVoucher;
use App\Domain\Promo\Model\Promo;
use App\Domain\Promo\Model\Voucher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aksi massal voucher satu promo (F-16c bagian 2, izin `pelanggan.kelola`): nonaktifkan atau aktifkan voucher
 * terpilih, atau nonaktifkan sekaligus semua voucher aktif yang sudah lewat tanggal kedaluwarsanya sendiri. Voucher
 * tidak dihapus: riwayat pemakaian tetap utuh dan kode yang nonaktif tidak bisa dipesan kasir. Yang sudah berstatus
 * tujuan dilewati. Voucher harus milik promo yang sedang dibuka. Diubah per potongan [POTONGAN] voucher dengan satu audit
 * `voucher.nonaktifkan|aktifkan` atas promonya per potongan, berisi semua kode yang berubah.
 */
final class UbahVoucherMassal
{
    public const MAKS = 1000;

    public const AKSI = ['Nonaktifkan', 'Aktifkan'];

    private const POTONGAN = 500;

    public function __construct(private readonly PencatatAudit $audit) {}

    /**
     * @param  list<string>  $uuid
     * @return array{Diubah: int, Dilewati: int}
     *
     * @throws PelanggaranAturanBisnis AksiTidakDikenal, PilihanKosong, TerlaluBanyak, VoucherTidakDikenal
     */
    public function Jalankan(Promo $promo, string $aksi, array $uuid, int $idPengguna): array
    {
        if (! in_array($aksi, self::AKSI, true)) {
            throw new PelanggaranAturanBisnis('AksiTidakDikenal', 'Aksi massal tidak dikenal.', 'Aksi');
        }

        $uuid = array_values(array_unique($uuid));

        if ($uuid === []) {
            throw new PelanggaranAturanBisnis('PilihanKosong', 'Pilih minimal satu voucher.', 'Uuid');
        }

        if (count($uuid) > self::MAKS) {
            throw new PelanggaranAturanBisnis('TerlaluBanyak', 'Maksimal '.self::MAKS.' voucher sekali proses.', 'Uuid');
        }

        return DB::transaction(function () use ($promo, $aksi, $uuid, $idPengguna): array {
            $voucher = Voucher::query()->where('IdPromo', $promo->Id)->whereIn('Uuid', $uuid)->orderBy('Id')->get();

            if ($voucher->count() !== count($uuid)) {
                throw new PelanggaranAturanBisnis('VoucherTidakDikenal', 'Sebagian voucher tidak ditemukan di promo ini. Muat ulang halaman.', 'Uuid');
            }

            return $this->Terapkan($promo, $voucher, $aksi === 'Nonaktifkan' ? StatusVoucher::Nonaktif : StatusVoucher::Aktif, $idPengguna);
        });
    }

    /**
     * Nonaktifkan semua voucher aktif promo ini yang tanggal kedaluwarsanya sendiri sudah lewat.
     *
     * @return array{Diubah: int, Dilewati: int}
     */
    public function NonaktifkanKedaluwarsa(Promo $promo, int $idPengguna): array
    {
        return DB::transaction(function () use ($promo, $idPengguna): array {
            $hasil = ['Diubah' => 0, 'Dilewati' => 0];

            Voucher::query()
                ->select(['Id', 'Kode', 'Status'])
                ->where('IdPromo', $promo->Id)
                ->where('Status', StatusVoucher::Aktif->value)
                ->whereNotNull('KedaluwarsaPada')
                ->where('KedaluwarsaPada', '<=', now())
                ->chunkById(self::POTONGAN, function (Collection $voucher) use ($promo, $idPengguna, &$hasil): void {
                    $satu = $this->Terapkan($promo, $voucher, StatusVoucher::Nonaktif, $idPengguna);
                    $hasil = ['Diubah' => $hasil['Diubah'] + $satu['Diubah'], 'Dilewati' => $hasil['Dilewati'] + $satu['Dilewati']];
                });

            return $hasil;
        });
    }

    /**
     * @param  Collection<int, Voucher>  $voucher
     * @return array{Diubah: int, Dilewati: int}
     */
    private function Terapkan(Promo $promo, Collection $voucher, StatusVoucher $tujuan, int $idPengguna): array
    {
        // Status hanya Aktif dan Nonaktif, jadi yang berubah pasti berasal dari status sebaliknya.
        $lama = $tujuan === StatusVoucher::Aktif ? StatusVoucher::Nonaktif : StatusVoucher::Aktif;
        $ubah = $voucher->where('Status', $lama);

        foreach ($ubah->chunk(self::POTONGAN) as $potongan) {
            Voucher::query()->whereKey($potongan->pluck('Id')->all())->update(['Status' => $tujuan->value]);
            $this->audit->Catat(
                $tujuan === StatusVoucher::Aktif ? 'voucher.aktifkan' : 'voucher.nonaktifkan',
                $promo,
                ['Status' => $lama->value],
                ['Status' => $tujuan->value, 'Jumlah' => $potongan->count(), 'Kode' => $potongan->pluck('Kode')->values()->all()],
                idPengguna: $idPengguna,
            );
        }

        return ['Diubah' => $ubah->count(), 'Dilewati' => $voucher->count() - $ubah->count()];
    }
}
