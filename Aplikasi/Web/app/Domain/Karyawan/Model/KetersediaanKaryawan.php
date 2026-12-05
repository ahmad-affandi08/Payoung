<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;

/**
 * Waktu rutin mingguan saat seorang karyawan tidak bisa bekerja (F-18, D-361), diisi karyawan di halaman Absen.
 * `JamMulai`/`JamSelesai` kosong = seharian. Rentang tidak melewati tengah malam. Dipakai sebagai peringatan saat
 * menyusun jadwal dan sebagai batas susun otomatis, bukan penolakan.
 *
 * @property int $Id
 * @property string $Uuid
 * @property int $IdTenant
 * @property int $IdKaryawan
 * @property int $HariKe 1 = Senin … 7 = Minggu
 * @property string|null $JamMulai
 * @property string|null $JamSelesai
 * @property string|null $Catatan
 */
final class KetersediaanKaryawan extends ModelDasar
{
    use MilikTenant;

    protected $table = 'KetersediaanKaryawan';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['HariKe' => 'integer'];
    }
}
