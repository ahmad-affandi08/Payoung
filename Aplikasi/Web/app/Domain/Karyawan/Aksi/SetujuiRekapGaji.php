<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Kueri\PenyetujuLain;
use Illuminate\Support\Facades\DB;

/**
 * Persetujuan rekap gaji sebelum dibayar (F-18, D-376, izin `karyawan.gaji.setujui`). Draf → Disetujui, rekap
 * terkunci dari ubahan. Four-eyes adaptif (D-38): pembuat rekap tidak menyetujui rekapnya sendiri, kecuali ia Pemilik
 * atau tidak ada penyetuju lain di usaha itu (dicatat sebagai `DisetujuiLangsung` di audit). Kembali ke draf lewat
 * `KembalikanRekapGajiKeDraf`. Audit `rekap-gaji.setujui`, riwayat status dokumen.
 */
final class SetujuiRekapGaji
{
    public function __construct(
        private readonly AksesPengguna $akses,
        private readonly PenyetujuLain $penyetujuLain,
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly PencatatAudit $audit,
    ) {}

    public function Jalankan(RekapGaji $rekap, int $idPengguna): RekapGaji
    {
        return DB::transaction(function () use ($rekap, $idPengguna): RekapGaji {
            $rekap = $this->Kunci($rekap, StatusRekapGaji::Disetujui);
            $baris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->count();

            if ($baris === 0 || Uang::Dari($rekap->TotalKotor)->BernilaiNol()) {
                throw new PelanggaranAturanBisnis('RekapKosong', 'Rekap gaji ini belum berisi gaji untuk disetujui.');
            }

            $langsung = null;

            if ($rekap->DibuatOleh === $idPengguna) {
                $langsung = $this->AmbilAlasanLangsung($rekap->IdTenant, $idPengguna)
                    ?? throw new PelanggaranAturanBisnis('PerluPenyetujuLain', 'Rekap ini Anda buat sendiri. Minta Pemilik atau Admin lain menyetujuinya.');
            }

            $this->riwayat->Catat(RekapGaji::JENIS_DOKUMEN, $rekap->Id, StatusRekapGaji::Draf->value, StatusRekapGaji::Disetujui->value, $idPengguna);
            $rekap->fill(['Status' => StatusRekapGaji::Disetujui, 'DisetujuiOleh' => $idPengguna, 'DisetujuiPada' => now()])->save();
            $this->audit->Catat('rekap-gaji.setujui', $rekap, ['Status' => StatusRekapGaji::Draf->value], [
                'Status' => StatusRekapGaji::Disetujui->value,
                'TotalBersih' => $rekap->TotalBersih,
                ...($langsung === null ? [] : ['DisetujuiLangsung' => $langsung]),
            ], idPengguna: $idPengguna);

            return $rekap;
        });
    }

    /** Mengunci rekap dan memastikan status sekarang boleh berubah ke `$tujuan`. */
    private function Kunci(RekapGaji $rekap, StatusRekapGaji $tujuan): RekapGaji
    {
        $rekap = RekapGaji::query()->whereKey($rekap->Id)->lockForUpdate()->firstOrFail();

        if (! $rekap->Status->BisaBerubahKe($tujuan)) {
            throw match ($rekap->Status) {
                StatusRekapGaji::Dibayar => new PelanggaranAturanBisnis('RekapSudahDibayar', 'Rekap gaji yang sudah dibayar tidak bisa diubah.'),
                StatusRekapGaji::Disetujui => new PelanggaranAturanBisnis('RekapSudahDisetujui', 'Rekap gaji ini sudah disetujui.'),
                StatusRekapGaji::Draf => new PelanggaranAturanBisnis('RekapBelumDisetujui', 'Rekap gaji ini masih draf.'),
            };
        }

        return $rekap;
    }

    /** D-38: alasan disetujui tanpa penyetuju kedua, atau null bila four-eyes berlaku. */
    private function AmbilAlasanLangsung(int $idTenant, int $idPengguna): ?string
    {
        if (($this->akses->Ambil($idTenant, $idPengguna)['Pemilik'] ?? false) === true) {
            return 'Pemilik';
        }

        return $this->penyetujuLain->CekAda($idTenant, $idPengguna, IzinTenant::KaryawanGajiSetujui, null) ? null : 'PenyetujuTunggal';
    }
}
