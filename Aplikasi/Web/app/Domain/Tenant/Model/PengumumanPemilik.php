<?php

declare(strict_types=1);

namespace App\Domain\Tenant\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use Illuminate\Support\Carbon;

/**
 * Pengumuman pemilik ke layar kasir semua outlet (D-391). Aktif selama belum dicabut dan belum lewat `TampilSampai`.
 *
 * @property int $Id
 * @property string $Uuid
 * @property int $IdTenant
 * @property int $IdPengguna
 * @property string $Judul
 * @property string $Isi
 * @property Carbon $TampilSampai
 * @property Carbon|null $DicabutPada
 * @property Carbon|null $DibuatPada
 */
final class PengumumanPemilik extends ModelDasar
{
    use MilikTenant;

    protected $table = 'PengumumanPemilik';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['TampilSampai' => 'datetime', 'DicabutPada' => 'datetime'];
    }

    /** @return array{Uuid: string, Judul: string, Isi: string, TampilSampai: string, DibuatPada: string|null} */
    public function KeLarik(): array
    {
        return [
            'Uuid' => $this->Uuid,
            'Judul' => $this->Judul,
            'Isi' => $this->Isi,
            'TampilSampai' => $this->TampilSampai->utc()->toIso8601ZuluString(),
            'DibuatPada' => $this->DibuatPada?->utc()->toIso8601ZuluString(),
        ];
    }
}
