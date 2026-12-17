<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Mitra\Surel;

use App\Domain\Bersama\Surel\SurelDasar;

/** Kode masuk portal mitra (PGL-23), berlaku beberapa menit. */
final class KodeMasukMitraSurel extends SurelDasar
{
    public function __construct(public readonly string $nama, public readonly string $kode, public readonly int $menit)
    {
        $this->subject("{$kode} adalah kode masuk portal mitra Payoung")
            ->IsiSurel('Mitra.KodeMasukMitra', ['Nama' => $nama, 'Kode' => $kode, 'Menit' => $menit]);
    }
}
