<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Model\AturanGaji;

/** Aturan gaji tenant aktif (D-380); tanpa baris = bawaan model (BPJS mati). Dibaca dalam konteks tenant. */
final class AturanGajiTenant
{
    /**
     * @return array{BpjsKesehatanAktif: bool, BpjsKetenagakerjaanAktif: bool, IkutJht: bool, IkutJp: bool, TingkatRisikoJkk: string}
     */
    public function Ambil(): array
    {
        $a = AturanGaji::query()->first() ?? new AturanGaji;

        return [
            'BpjsKesehatanAktif' => $a->BpjsKesehatanAktif,
            'BpjsKetenagakerjaanAktif' => $a->BpjsKetenagakerjaanAktif,
            'IkutJht' => $a->IkutJht,
            'IkutJp' => $a->IkutJp,
            'TingkatRisikoJkk' => $a->TingkatRisikoJkk->value,
        ];
    }
}
