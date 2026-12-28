<?php

declare(strict_types=1);

use App\Domain\Bersama\Nilai\Terbilang;
use App\Domain\Bersama\Nilai\Uang;

/* Kasusnya sama dengan `resources/js/Pustaka/TerbilangTes.ts`: PDF (PHP) dan halaman (TS) harus mengeja sama. */
it('mengeja Rupiah sama dengan versi halaman', function (string $nilai, string $ejaan): void {
    expect(Terbilang::Rupiah(Uang::Dari($nilai)))->toBe($ejaan);
})->with([
    ['0.00', 'Nol rupiah'],
    ['1500', 'Seribu lima ratus rupiah'],
    ['11000', 'Sebelas ribu rupiah'],
    ['100000', 'Seratus ribu rupiah'],
    ['1250000.00', 'Satu juta dua ratus lima puluh ribu rupiah'],
    ['2947000.00', 'Dua juta sembilan ratus empat puluh tujuh ribu rupiah'],
    ['1000001000', 'Satu miliar seribu rupiah'],
    ['12345678901', 'Dua belas miliar tiga ratus empat puluh lima juta enam ratus tujuh puluh delapan ribu sembilan ratus satu rupiah'],
    ['1000.50', 'Seribu rupiah dan lima puluh sen'],
    ['1000.05', 'Seribu rupiah dan lima sen'],
    ['-1000', ''],
]);
