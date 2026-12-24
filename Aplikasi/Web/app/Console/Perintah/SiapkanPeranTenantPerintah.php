<?php

declare(strict_types=1);

namespace App\Console\Perintah;

use App\Domain\Organisasi\Aksi\SiapkanPeranBawaanTenant;
use App\Domain\Organisasi\Kueri\KeanggotaanPengguna;
use Illuminate\Console\Command;
use Throwable;

/**
 * F-02: membuat/menyelaraskan peran bawaan (§19.1) di semua tenant dan memberi peran Pemilik kepada Owner yang
 * belum berperan (tenant yang terdaftar sebelum F-02). Idempoten; jalankan setelah deploy yang mengubah
 * `PeranTenantBawaan`.
 */
final class SiapkanPeranTenantPerintah extends Command
{
    protected $signature = 'organisasi:siapkan-peran';

    protected $description = 'Menyelaraskan peran bawaan tenant & menetapkan peran Pemilik untuk tenant lama (F-02).';

    public function handle(KeanggotaanPengguna $keanggotaan, SiapkanPeranBawaanTenant $siapkan): int
    {
        $daftar = $keanggotaan->AmbilSemuaIdTenant();
        $gagal = 0;

        foreach ($daftar as $idTenant) {
            try {
                $siapkan->Jalankan($idTenant);
            } catch (Throwable $e) {
                $gagal++;
                report($e);
            }
        }

        $this->info(count($daftar).' tenant diselaraskan, '.$gagal.' tenant gagal.');

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
