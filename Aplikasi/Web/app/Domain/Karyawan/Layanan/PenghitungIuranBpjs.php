<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Layanan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Enum\ProgramBpjs;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Iuran BPJS satu karyawan sebulan (D-380), logika murni. Dasar iuran per program = upah dibatasi `BatasUpah` program itu
 * (Kesehatan Rp12 juta, JP disesuaikan tiap Maret). Bagian pekerja dan pemberi kerja = dasar × persen, dibulatkan ke
 * rupiah utuh setengah ke atas per program. Tarif dari `TarifBpjsBerlaku`, tidak ada angka tarif di sini.
 */
final class PenghitungIuranBpjs
{
    /**
     * @param  array<string, array{PersenPemberiKerja: string, PersenPekerja: string, BatasUpah: string|null}>  $tarif
     * @param  list<ProgramBpjs>  $program  program yang diikuti karyawan ini
     * @return array{Pekerja: Uang, PemberiKerja: Uang, Rincian: list<array{Program: string, DasarUpah: string, PersenPekerja: string, PersenPemberiKerja: string, Pekerja: string, PemberiKerja: string}>}
     */
    public static function Hitung(Uang $upah, array $tarif, array $program): array
    {
        $pekerja = Uang::Nol();
        $pemberi = Uang::Nol();
        $rincian = [];

        foreach ($program as $p) {
            $t = $tarif[$p->value] ?? null;

            if ($t === null || $upah->BernilaiNol() || $upah->BernilaiNegatif()) {
                continue;
            }

            $dasar = $t['BatasUpah'] !== null && $upah->Bandingkan(Uang::Dari($t['BatasUpah'])) > 0 ? Uang::Dari($t['BatasUpah']) : $upah;
            $bagianPekerja = self::Persen($dasar, $t['PersenPekerja']);
            $bagianPemberi = self::Persen($dasar, $t['PersenPemberiKerja']);
            $pekerja = $pekerja->Tambah($bagianPekerja);
            $pemberi = $pemberi->Tambah($bagianPemberi);
            $rincian[] = [
                'Program' => $p->value,
                'DasarUpah' => $dasar->KeString(),
                'PersenPekerja' => $t['PersenPekerja'],
                'PersenPemberiKerja' => $t['PersenPemberiKerja'],
                'Pekerja' => $bagianPekerja->KeString(),
                'PemberiKerja' => $bagianPemberi->KeString(),
            ];
        }

        return ['Pekerja' => $pekerja, 'PemberiKerja' => $pemberi, 'Rincian' => $rincian];
    }

    private static function Persen(Uang $dasar, string $persen): Uang
    {
        return Uang::Dari(BigRational::of($dasar->KeString())->multipliedBy(BigRational::of($persen))->dividedBy(100)->toScale(0, RoundingMode::HalfUp));
    }
}
