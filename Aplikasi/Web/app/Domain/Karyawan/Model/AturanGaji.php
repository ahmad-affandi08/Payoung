<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;

/**
 * Aturan gaji per usaha (D-380): iuran BPJS di rekap gaji bulanan. Semua mati bawaannya, jadi usaha yang tidak memakai
 * BPJS tidak melihat perubahan apa pun.
 *
 * @property int $Id
 * @property int $IdTenant
 * @property bool $BpjsKesehatanAktif
 * @property bool $BpjsKetenagakerjaanAktif
 * @property bool $IkutJht
 * @property bool $IkutJp
 * @property TingkatRisikoJkk $TingkatRisikoJkk
 */
final class AturanGaji extends ModelDasar
{
    use MilikTenant;

    protected $table = 'AturanGaji';

    protected bool $pakaiUuid = false;

    /** @var array<string, mixed> */
    protected $attributes = [
        'BpjsKesehatanAktif' => false,
        'BpjsKetenagakerjaanAktif' => false,
        'IkutJht' => true,
        'IkutJp' => true,
        'TingkatRisikoJkk' => 'SangatRendah',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'BpjsKesehatanAktif' => 'boolean',
            'BpjsKetenagakerjaanAktif' => 'boolean',
            'IkutJht' => 'boolean',
            'IkutJp' => 'boolean',
            'TingkatRisikoJkk' => TingkatRisikoJkk::class,
        ];
    }
}
