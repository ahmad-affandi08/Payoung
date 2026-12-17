<?php

declare(strict_types=1);

namespace App\Domain\Tenant\Model;

use App\Domain\Bersama\Model\ModelDasar;
use Illuminate\Support\Carbon;

/**
 * Kode masuk 6 digit portal mitra (PGL-23). Hanya HMAC kode yang disimpan.
 *
 * @property int $Id
 * @property int $IdMitra
 * @property string $HashKode
 * @property int $Percobaan
 * @property Carbon $KedaluwarsaPada
 * @property Carbon|null $DipakaiPada
 * @property Carbon|null $DibuatPada
 * @property Carbon|null $DiubahPada
 */
final class KodeMasukMitra extends ModelDasar
{
    protected $table = 'KodeMasukMitra';

    protected bool $pakaiUuid = false;

    /** @var array<string, mixed> */
    protected $attributes = ['Percobaan' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['Percobaan' => 'integer', 'KedaluwarsaPada' => 'datetime', 'DipakaiPada' => 'datetime'];
    }
}
