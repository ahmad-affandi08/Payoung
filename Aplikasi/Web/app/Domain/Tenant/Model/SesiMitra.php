<?php

declare(strict_types=1);

namespace App\Domain\Tenant\Model;

use App\Domain\Bersama\Model\ModelDasar;
use Illuminate\Support\Carbon;

/**
 * Sesi masuk portal mitra (PGL-23). Token acak ada di cookie, yang tersimpan hanya HMAC-nya.
 *
 * @property int $Id
 * @property int $IdMitra
 * @property string $HashToken
 * @property Carbon $KedaluwarsaPada
 * @property Carbon|null $DicabutPada
 * @property Carbon|null $DibuatPada
 * @property Carbon|null $DiubahPada
 */
final class SesiMitra extends ModelDasar
{
    protected $table = 'SesiMitra';

    protected bool $pakaiUuid = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['KedaluwarsaPada' => 'datetime', 'DicabutPada' => 'datetime'];
    }
}
