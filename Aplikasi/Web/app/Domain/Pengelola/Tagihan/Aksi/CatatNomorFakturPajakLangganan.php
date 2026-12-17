<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Tagihan\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Pengelola\Tagihan\Kueri\DaftarTagihanPlatform;
use App\Domain\Pengelola\TimInternal\Enum\IzinPengelola;
use App\Domain\Pengelola\TimInternal\Layanan\PencatatAuditPengelola;
use App\Domain\Pengelola\TimInternal\Model\PenggunaPengelola;
use App\Domain\Tenant\Enum\StatusTagihanLangganan;
use App\Domain\Tenant\Model\TagihanLangganan;
use Illuminate\Support\Facades\DB;

/**
 * Keuangan mencatat nomor Faktur Pajak (NSFP) yang diterbitkan Coretax untuk tagihan langganan (PGL-14, D-433). Nomor
 * baru ada setelah berkas diunggah dan dibutuhkan nota kredit. Boleh dikosongkan bila salah ketik. Satu nomor hanya untuk
 * satu tagihan. Angka tagihan tidak berubah.
 */
final class CatatNomorFakturPajakLangganan
{
    public function __construct(private readonly PencatatAuditPengelola $audit) {}

    public function Jalankan(PenggunaPengelola $pelaku, string $uuidTagihan, ?string $nomor): TagihanLangganan
    {
        if (! $pelaku->PunyaIzin(IzinPengelola::TagihanTerbitkan)) {
            throw new PelanggaranAturanBisnis('BR-P08.17', 'Nomor Faktur Pajak hanya bisa dicatat Keuangan atau Super Admin.');
        }

        $nomor = $nomor === null || trim($nomor) === '' ? null : trim($nomor);

        return DB::transaction(function () use ($pelaku, $uuidTagihan, $nomor): TagihanLangganan {
            $tagihan = DaftarTagihanPlatform::KueriTagihan()->where('Uuid', $uuidTagihan)->lockForUpdate()->first()
                ?? throw new PelanggaranAturanBisnis('TagihanTidakDitemukan', 'Tagihan tidak ditemukan.');

            if (! in_array($tagihan->Status, [StatusTagihanLangganan::Lunas, StatusTagihanLangganan::Dikembalikan], true) || Uang::Dari($tagihan->JumlahPpn)->BernilaiNol()) {
                throw new PelanggaranAturanBisnis('BukanObjekFaktur', "Tagihan {$tagihan->Nomor} tidak memiliki Faktur Pajak (belum lunas atau tanpa PPN).");
            }

            if ($nomor !== null && DaftarTagihanPlatform::KueriTagihan()->where('NomorFakturPajak', $nomor)->whereKeyNot($tagihan->Id)->exists()) {
                throw new PelanggaranAturanBisnis('NomorFakturPajakGanda', 'Nomor Faktur Pajak itu sudah dipakai tagihan lain.', 'NomorFakturPajak');
            }

            $lama = $tagihan->NomorFakturPajak;
            $tagihan->update(['NomorFakturPajak' => $nomor]);
            $this->audit->Catat(
                'tagihan.faktur-pajak.catat',
                $tagihan,
                nilaiLama: ['NomorFakturPajak' => $lama],
                nilaiBaru: ['Nomor' => $tagihan->Nomor, 'NomorFakturPajak' => $nomor],
                idPelaku: $pelaku->Id,
                idTenant: $tagihan->IdTenant,
            );

            return $tagihan;
        });
    }
}
