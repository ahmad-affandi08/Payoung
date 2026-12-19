<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Akuntansi\Aksi\BalikkanJurnal;
use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Tenant\Kueri\ProfilTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * D-441: pembayaran gaji yang salah dikoreksi dengan dokumen pembalik, bukan diedit. Jurnal gaji dibalik, potongan
 * kasbonnya dikembalikan, dan rekap kembali ke draf untuk diperbaiki lalu dibayar ulang.
 */
final class BatalkanPembayaranRekapGaji
{
    private const PANJANG_ALASAN_MINIMAL = 5;

    public function __construct(
        private readonly BalikkanJurnal $balikkan,
        private readonly KelolaKasbon $kasbon,
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly PencatatAudit $audit,
        private readonly KonteksTenant $konteks,
        private readonly ProfilTenant $profil,
    ) {}

    public function Jalankan(RekapGaji $rekap, string $alasan, int $idPengguna): RekapGaji
    {
        $alasan = trim($alasan);

        if (mb_strlen($alasan) < self::PANJANG_ALASAN_MINIMAL) {
            throw new PelanggaranAturanBisnis('AlasanWajib', 'Tulis alasan membatalkan pembayaran, minimal '.self::PANJANG_ALASAN_MINIMAL.' karakter.', 'Alasan');
        }

        return DB::transaction(function () use ($rekap, $alasan, $idPengguna): RekapGaji {
            $rekap = RekapGaji::query()->whereKey($rekap->Id)->lockForUpdate()->firstOrFail();

            if ($rekap->Status !== StatusRekapGaji::Dibayar) {
                throw new PelanggaranAturanBisnis('RekapBelumDibayar', 'Rekap gaji ini belum dibayar.');
            }

            $hariIni = CarbonImmutable::parse(CarbonImmutable::now($this->profil->Ambil($this->konteks->Wajib())['ZonaWaktu'])->toDateString());

            if ($rekap->IdJurnal !== null) {
                $this->balikkan->Jalankan($rekap->IdJurnal, $hariIni, 'Pembatalan pembayaran gaji: '.$alasan, JenisSumberJurnal::RekapGaji, $rekap->Id, "Pembatalan-{$rekap->IdJurnal}", $idPengguna);
            }

            $this->kasbon->BatalkanPotonganGaji($rekap->Id, $hariIni, $idPengguna);
            $lama = ['Status' => StatusRekapGaji::Dibayar->value, 'TotalBersih' => $rekap->TotalBersih, 'TanggalBayar' => $rekap->TanggalBayar?->toDateString()];
            $this->riwayat->Catat(RekapGaji::JENIS_DOKUMEN, $rekap->Id, StatusRekapGaji::Dibayar->value, StatusRekapGaji::Draf->value, $idPengguna);
            $rekap->fill([
                'Status' => StatusRekapGaji::Draf,
                'TanggalBayar' => null,
                'IdAkunKasBank' => null,
                'IdAkunBeban' => null,
                'IdJurnal' => null,
                'DibayarOleh' => null,
                'DibayarPada' => null,
                'DisetujuiOleh' => null,
                'DisetujuiPada' => null,
            ])->save();
            $this->audit->Catat('rekap-gaji.batalkan-bayar', $rekap, $lama, ['Status' => StatusRekapGaji::Draf->value, 'Alasan' => $alasan], idPengguna: $idPengguna);

            return $rekap;
        });
    }
}
