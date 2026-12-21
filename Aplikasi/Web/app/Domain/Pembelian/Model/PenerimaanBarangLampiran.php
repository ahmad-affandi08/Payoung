<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use Illuminate\Support\Carbon;

/**
 * Foto nota tambahan (ke-2 s.d. ke-5) pada belanja/penerimaan (D-446). `PathLampiran` tidak pernah dikirim ke klien.
 *
 * @property int $Id
 * @property int $IdTenant
 * @property int $IdPenerimaanBarang
 * @property string $PathLampiran
 * @property string $NamaLampiran
 * @property string $MimeLampiran
 * @property int $UkuranLampiran
 * @property int $Urutan
 * @property Carbon|null $DibuatPada
 * @property Carbon|null $DiubahPada
 */
final class PenerimaanBarangLampiran extends ModelDasar
{
    use MilikTenant;

    protected $table = 'PenerimaanBarangLampiran';

    protected bool $pakaiUuid = false;

    /** @var list<string> */
    protected $hidden = ['PathLampiran'];

    protected function casts(): array
    {
        return ['UkuranLampiran' => 'integer', 'Urutan' => 'integer'];
    }
}
