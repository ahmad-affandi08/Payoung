<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nonaktifkan/aktifkan karyawan (F-18, izin `karyawan.kelola`). Nonaktif = tidak bisa absen di POS dan tidak muncul
 * di jadwal baru; absensi & jadwal lama tetap. Idempoten. Audit `karyawan.nonaktifkan|aktifkan`.
 *
 * F-18 bagian 4 (D-37): nonaktif juga menghapus wajah terdaftar (data biometrik tidak disimpan lebih lama dari
 * keperluannya).
 *
 * D-376: nonaktif mengisi `TanggalBerhentiKerja` = hari ini (tanggal kalender outlet) bila masih kosong, jadi rekap gaji
 * bulan itu tetap memuatnya dengan gaji prorata. Diaktifkan lagi = tanggal berhenti dikosongkan.
 */
final class UbahStatusKaryawan
{
    public function __construct(
        private readonly PencatatAudit $audit,
        private readonly HapusWajahKaryawan $hapusWajah,
        private readonly TanggalBisnisOutlet $tanggal,
    ) {}

    public function Jalankan(Karyawan $karyawan, StatusKaryawan $status, int $idPengguna): Karyawan
    {
        if ($karyawan->Status === $status) {
            return $karyawan;
        }

        $lama = $karyawan->Status;

        return DB::transaction(function () use ($karyawan, $status, $lama, $idPengguna): Karyawan {
            $karyawan->Status = $status;

            if ($status === StatusKaryawan::Nonaktif) {
                $this->hapusWajah->HapusSemua($karyawan);
                $karyawan->TanggalBerhentiKerja ??= Carbon::parse($this->tanggal->HitungKalender($karyawan->IdOutlet ?? 0)->toDateString());
            } else {
                $karyawan->TanggalBerhentiKerja = null;
            }

            $karyawan->save();
            $this->audit->Catat(
                $status === StatusKaryawan::Aktif ? 'karyawan.aktifkan' : 'karyawan.nonaktifkan',
                $karyawan,
                ['Status' => $lama->value],
                ['Status' => $status->value],
                idPengguna: $idPengguna,
            );

            return $karyawan;
        });
    }
}
