<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Tagihan\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Pengelola\TimInternal\Enum\IzinPengelola;
use App\Domain\Pengelola\TimInternal\Layanan\PencatatAuditPengelola;
use App\Domain\Pengelola\TimInternal\Model\PenggunaPengelola;
use App\Domain\Penjualan\Layanan\PenyusunFakturPajakCoretax;
use App\Domain\Tenant\Layanan\PengaturanPenagihanPlatform;
use App\Domain\Tenant\Model\PengaturanPlatform;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin mengisi identitas pajak Payoung sebagai penjual di Faktur Pajak langganan (PGL-14, D-433): nama, NPWP,
 * dan alamat. NPWP disimpan 16 digit. Hanya memengaruhi berkas yang diekspor sesudahnya. Wajib beralasan dan teraudit.
 */
final class UbahIdentitasPajakPlatform
{
    public function __construct(
        private readonly PengaturanPenagihanPlatform $pengaturan,
        private readonly PencatatAuditPengelola $audit,
    ) {}

    /**
     * @return array{Nama: string, Npwp: string, Alamat: string}
     */
    public function Jalankan(PenggunaPengelola $pelaku, string $nama, string $npwp, string $alamat, string $alasan): array
    {
        if (! $pelaku->PunyaIzin(IzinPengelola::TagihanPengaturan)) {
            throw new PelanggaranAturanBisnis('BR-P08.17', 'Identitas pajak hanya bisa diubah Super Admin.');
        }

        $tin = PenyusunFakturPajakCoretax::NormalisasiNpwp($npwp)
            ?? throw new PelanggaranAturanBisnis('NpwpTidakSah', 'NPWP harus 15 atau 16 digit.', 'Npwp');
        $baru = ['Nama' => trim($nama), 'Npwp' => $tin, 'Alamat' => trim($alamat)];

        return DB::transaction(function () use ($pelaku, $baru, $alasan): array {
            $lama = $this->pengaturan->IdentitasPajak();
            PengaturanPlatform::query()->updateOrCreate(
                ['Kunci' => PengaturanPenagihanPlatform::KUNCI_IDENTITAS_PAJAK],
                ['Nilai' => json_encode($baru, JSON_THROW_ON_ERROR), 'IdPenggunaPengelolaPengubah' => $pelaku->Id],
            );
            $this->audit->Catat('tagihan.identitas-pajak.ubah', null, nilaiLama: $lama, nilaiBaru: $baru, alasan: trim($alasan), idPelaku: $pelaku->Id);

            return $baru;
        });
    }
}
