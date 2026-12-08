<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use App\Domain\Karyawan\Enum\DasarTunjangan;
use Illuminate\Support\Carbon;

/**
 * Tunjangan tetap satu karyawan (F-18, D-376): masuk otomatis ke rekap gaji saat draf dibuat sebagai salinan
 * (`RekapGajiBaris.RincianTunjangan`), jadi mengubahnya tidak mengubah rekap yang sudah ada. Diganti utuh lewat
 * `SimpanKaryawan`.
 *
 * @property int $Id
 * @property int $IdTenant
 * @property int $IdKaryawan
 * @property string $Nama
 * @property DasarTunjangan $Dasar
 * @property string $Jumlah
 * @property int $Urutan
 * @property Carbon|null $DibuatPada
 * @property Carbon|null $DiubahPada
 */
final class TunjanganKaryawan extends ModelDasar
{
    use MilikTenant;

    protected $table = 'TunjanganKaryawan';

    protected bool $pakaiUuid = false;

    /** @var array<string, mixed> */
    protected $attributes = ['Urutan' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['Dasar' => DasarTunjangan::class, 'Jumlah' => 'decimal:2'];
    }
}
