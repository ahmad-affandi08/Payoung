<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Layanan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\SatuanTarif;
use App\Domain\Karyawan\Enum\SiklusGaji;
use App\Domain\Karyawan\Model\Karyawan;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Lembur, potongan terlambat, dan potongan tidak masuk satu karyawan di rekap gaji (F-18 bagian 5, D-44, D-358). Tarif
 * `Nominal` = rupiah per jam/menit/hari. Tarif `Persen` = persen dari upah:
 * - upah sejam: gaji bulanan ÷ 173 (PP 35/2021: upah sejam = 1/173 upah sebulan), gaji mingguan ÷ 40 jam, upah harian
 *   × 25 ÷ 173 (PP 35/2021: upah sebulan pekerja harian = upah sehari × 25 untuk 6 hari kerja seminggu);
 * - upah per menit terlambat = upah sejam ÷ 60, jadi 100% berarti dipotong persis selama terlambat;
 * - upah sehari (tidak masuk) = gaji pokok periode ÷ jumlah hari berjadwal karyawan di periode itu, jadi 100% berarti
 *   sehari penuh tidak dibayar.
 * Dihitung dengan pecahan eksak lalu dibulatkan sekali ke rupiah sen (setengah ke atas). Tanpa gaji pokok, tarif persen
 * bernilai nol.
 */
final class PenghitungTarifKehadiran
{
    public const JAM_KERJA_SEBULAN = 173;

    public const JAM_KERJA_SEMINGGU = 40;

    public const HARI_KERJA_SEBULAN_UPAH_HARIAN = 25;

    public static function HitungLembur(Karyawan $k, int $menit): Uang
    {
        if ($k->TarifLemburPerJam === null || $menit <= 0) {
            return Uang::Nol();
        }

        $perJam = $k->SatuanTarifLembur === SatuanTarif::Persen
            ? self::AmbilUpahSejam($k)->multipliedBy(self::Persen($k->TarifLemburPerJam))
            : BigRational::of($k->TarifLemburPerJam);

        return self::Bulatkan($perJam->multipliedBy(BigRational::of($menit))->dividedBy(60));
    }

    public static function HitungPotonganTerlambat(Karyawan $k, int $menit): Uang
    {
        if ($k->PotonganTerlambatPerMenit === null || $menit <= 0) {
            return Uang::Nol();
        }

        $perMenit = $k->SatuanPotonganTerlambat === SatuanTarif::Persen
            ? self::AmbilUpahSejam($k)->dividedBy(60)->multipliedBy(self::Persen($k->PotonganTerlambatPerMenit))
            : BigRational::of($k->PotonganTerlambatPerMenit);

        return self::Bulatkan($perMenit->multipliedBy($menit));
    }

    /**
     * Karyawan berupah per hari masuk tidak dipotong: hari tidak masuk memang tidak dibayar (D-219).
     */
    public static function HitungPotonganTidakMasuk(Karyawan $k, int $hari, int $hariBerjadwal, ?Uang $pokokPeriode = null): Uang
    {
        if ($k->PotonganTidakMasukPerHari === null || $hari <= 0 || $k->DasarGaji === DasarGaji::PerHariMasuk) {
            return Uang::Nol();
        }

        if ($k->SatuanPotonganTidakMasuk !== SatuanTarif::Persen) {
            return Uang::Dari($k->PotonganTidakMasukPerHari)->Kali($hari);
        }

        if ($hariBerjadwal <= 0) {
            return Uang::Nol();
        }

        $upahSehari = BigRational::of($pokokPeriode?->KeString() ?? $k->GajiPokok ?? '0')->dividedBy($hariBerjadwal);

        return self::Bulatkan($upahSehari->multipliedBy(self::Persen($k->PotonganTidakMasukPerHari))->multipliedBy($hari));
    }

    /**
     * Upah sejam sebagai dasar tarif persen (lihat keterangan kelas).
     */
    public static function AmbilUpahSejam(Karyawan $k): BigRational
    {
        $pokok = BigRational::of($k->GajiPokok ?? '0');

        return match (true) {
            $k->DasarGaji === DasarGaji::PerHariMasuk => $pokok->multipliedBy(self::HARI_KERJA_SEBULAN_UPAH_HARIAN)->dividedBy(self::JAM_KERJA_SEBULAN),
            $k->SiklusGaji === SiklusGaji::Mingguan => $pokok->dividedBy(self::JAM_KERJA_SEMINGGU),
            default => $pokok->dividedBy(self::JAM_KERJA_SEBULAN),
        };
    }

    private static function Persen(string $nilai): BigRational
    {
        return BigRational::of($nilai)->dividedBy(100);
    }

    private static function Bulatkan(BigRational $nilai): Uang
    {
        return Uang::Dari($nilai->toScale(Uang::SKALA, RoundingMode::HalfUp));
    }
}
