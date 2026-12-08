<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Karyawan\Enum\ProgramBpjs;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use Illuminate\Support\Carbon;

/**
 * Tarif iuran BPJS bertanggal berlaku (D-380, data master platform tanpa tenant). Persen dari upah sebulan; `BatasUpah`
 * null = tanpa batas. Baris tidak pernah disunting: tarif baru = baris baru dengan `BerlakuMulai` baru.
 *
 * @property int $Id
 * @property ProgramBpjs $Program
 * @property TingkatRisikoJkk|null $TingkatRisiko
 * @property string $PersenPemberiKerja
 * @property string $PersenPekerja
 * @property string|null $BatasUpah
 * @property Carbon $BerlakuMulai
 * @property string $DasarHukum
 */
final class TarifBpjs extends ModelDasar
{
    protected $table = 'TarifBpjs';

    protected bool $pakaiUuid = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'Program' => ProgramBpjs::class,
            'TingkatRisiko' => TingkatRisikoJkk::class,
            'PersenPemberiKerja' => 'decimal:6',
            'PersenPekerja' => 'decimal:6',
            'BatasUpah' => 'decimal:2',
            'BerlakuMulai' => 'date',
        ];
    }
}
