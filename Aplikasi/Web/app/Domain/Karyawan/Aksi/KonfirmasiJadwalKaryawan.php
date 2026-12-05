<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Enum\KonfirmasiJadwal;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use Illuminate\Support\Facades\DB;

/**
 * Karyawan menerima atau menolak shift terbitnya sendiri dari halaman Absen (F-18, D-361). Menolak wajib beralasan dan
 * tidak menghapus shift: pengelola yang memutuskan (ubah jadwal, tukar, atau jadikan shift kosong). Shift yang sudah
 * lewat tidak bisa dijawab. Jawaban boleh diganti selama shift belum lewat. Audit `jadwal-kerja.konfirmasi`.
 */
final class KonfirmasiJadwalKaryawan
{
    public function __construct(private readonly PencatatAudit $audit, private readonly TanggalBisnisOutlet $tanggalBisnis) {}

    public function Jalankan(Karyawan $karyawan, string $uuidJadwal, KonfirmasiJadwal $jawaban, ?string $alasan): JadwalKerja
    {
        $alasan = $alasan === null ? '' : trim($alasan);

        if ($jawaban === KonfirmasiJadwal::Ditolak && mb_strlen($alasan) < 3) {
            throw new PelanggaranAturanBisnis('AlasanWajib', 'Tulis alasan singkat kenapa tidak bisa masuk di shift ini.', 'Alasan');
        }

        return DB::transaction(function () use ($karyawan, $uuidJadwal, $jawaban, $alasan): JadwalKerja {
            $jadwal = JadwalKerja::query()->terbit()->where('Uuid', $uuidJadwal)->where('IdKaryawan', $karyawan->Id)->lockForUpdate()->first();

            if (! $jadwal instanceof JadwalKerja) {
                throw new PelanggaranAturanBisnis('JadwalTidakDitemukan', 'Shift ini tidak ditemukan di jadwal Anda.', 'UuidJadwal');
            }

            if ($jadwal->Tanggal->toDateString() < $this->tanggalBisnis->HitungKalender($jadwal->IdOutlet)->toDateString()) {
                throw new PelanggaranAturanBisnis('ShiftSudahLewat', 'Shift yang sudah lewat tidak bisa dijawab.', 'UuidJadwal');
            }

            $jadwal->forceFill([
                'Konfirmasi' => $jawaban,
                'AlasanTolak' => $jawaban === KonfirmasiJadwal::Ditolak ? mb_substr($alasan, 0, 200) : null,
                'DikonfirmasiPada' => now(),
            ])->save();
            $this->audit->Catat('jadwal-kerja.konfirmasi', $jadwal, nilaiBaru: ['Konfirmasi' => $jawaban->value, 'Tanggal' => $jadwal->Tanggal->toDateString()]);

            return $jadwal;
        }, 3);
    }
}
