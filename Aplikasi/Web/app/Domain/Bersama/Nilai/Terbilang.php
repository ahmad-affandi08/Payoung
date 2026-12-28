<?php

declare(strict_types=1);

namespace App\Domain\Bersama\Nilai;

/** Ejaan Rupiah untuk dokumen PDF. Hasilnya harus sama dengan `resources/js/Pustaka/Terbilang.ts`. */
final readonly class Terbilang
{
    private const SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    /** "1250000.00" menjadi "Satu juta dua ratus lima puluh ribu rupiah". Nilai negatif menjadi teks kosong. */
    public static function Rupiah(Uang $nilai): string
    {
        if ($nilai->BernilaiNegatif()) {
            return '';
        }

        [$bulat, $sen] = explode('.', $nilai->KeString().'.0');
        $sen = (int) str_pad(substr($sen, 0, 2), 2, '0');
        $teks = ((int) $bulat === 0 ? 'nol' : self::Eja((int) $bulat)).' rupiah'.($sen > 0 ? ' dan '.self::Eja($sen).' sen' : '');

        return ucfirst($teks);
    }

    private static function Eja(int $n): string
    {
        return trim(match (true) {
            $n < 12 => self::SATUAN[$n],
            $n < 20 => self::SATUAN[$n - 10].' belas',
            $n < 100 => self::SATUAN[intdiv($n, 10)].' puluh '.self::Eja($n % 10),
            $n < 200 => 'seratus '.self::Eja($n - 100),
            $n < 1000 => self::SATUAN[intdiv($n, 100)].' ratus '.self::Eja($n % 100),
            $n < 2000 => 'seribu '.self::Eja($n - 1000),
            $n < 1_000_000 => self::Eja(intdiv($n, 1000)).' ribu '.self::Eja($n % 1000),
            $n < 1_000_000_000 => self::Eja(intdiv($n, 1_000_000)).' juta '.self::Eja($n % 1_000_000),
            $n < 1_000_000_000_000 => self::Eja(intdiv($n, 1_000_000_000)).' miliar '.self::Eja($n % 1_000_000_000),
            default => self::Eja(intdiv($n, 1_000_000_000_000)).' triliun '.self::Eja($n % 1_000_000_000_000),
        });
    }
}
