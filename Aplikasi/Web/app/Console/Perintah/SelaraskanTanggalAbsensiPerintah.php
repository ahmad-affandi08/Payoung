<?php

declare(strict_types=1);

namespace App\Console\Perintah;

use App\Domain\Karyawan\Aksi\SelaraskanTanggalAbsensi;
use App\Domain\Organisasi\Kueri\KeanggotaanPengguna;
use Illuminate\Console\Command;
use Throwable;

/** Menyesuaikan tanggal absensi lama ke tanggal kalender waktu outlet di semua tenant (D-230, idempoten). */
final class SelaraskanTanggalAbsensiPerintah extends Command
{
    protected $signature = 'karyawan:selaraskan-tanggal-absensi';

    protected $description = 'Menyesuaikan tanggal absensi lama (yang mengikuti jam tutup buku) ke tanggal kalender waktu outlet.';

    public function handle(KeanggotaanPengguna $keanggotaan, SelaraskanTanggalAbsensi $selaraskan): int
    {
        $daftar = $keanggotaan->AmbilSemuaIdTenant();
        $diperbaiki = 0;
        $gagal = 0;

        foreach ($daftar as $idTenant) {
            try {
                $diperbaiki += $selaraskan->Jalankan($idTenant);
            } catch (Throwable $e) {
                $gagal++;
                report($e);
            }
        }

        $this->info(count($daftar)." tenant diperiksa, {$diperbaiki} absensi disesuaikan tanggalnya, {$gagal} tenant gagal.");

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
