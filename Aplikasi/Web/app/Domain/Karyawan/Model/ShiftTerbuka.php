<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use Illuminate\Support\Carbon;

/**
 * Shift kosong di sebuah outlet (F-18, D-361): dibuat pengelola, diambil karyawan, lalu disetujui pengelola sehingga
 * menjadi `JadwalKerja` karyawan itu (`IdJadwalKerja`). Jam `HH:mm` waktu outlet, `JamSelesai` ≤ `JamMulai` = lewat
 * tengah malam.
 *
 * @property int $Id
 * @property string $Uuid
 * @property int $IdTenant
 * @property int $IdOutlet
 * @property int|null $IdShiftKerja
 * @property Carbon $Tanggal
 * @property string $JamMulai
 * @property string $JamSelesai
 * @property string|null $Catatan
 * @property StatusShiftTerbuka $Status
 * @property int|null $IdKaryawanPengaju
 * @property Carbon|null $DiajukanPada
 * @property int|null $IdJadwalKerja
 * @property int|null $DibuatOleh
 * @property int|null $DiputuskanOleh
 * @property Carbon|null $DiputuskanPada
 */
final class ShiftTerbuka extends ModelDasar
{
    use MilikTenant;

    protected $table = 'ShiftTerbuka';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'Tanggal' => 'date',
            'Status' => StatusShiftTerbuka::class,
            'DiajukanPada' => 'datetime',
            'DiputuskanPada' => 'datetime',
        ];
    }
}
