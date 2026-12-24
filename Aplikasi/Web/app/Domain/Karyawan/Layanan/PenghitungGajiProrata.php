<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Layanan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Enum\DasarTunjangan;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Prorata dan tunjangan tetap di rekap gaji (F-18, D-376), logika murni:
 * - **Hari kerja** = hari kalender rentang rekap yang jatuh di antara `TanggalMulaiKerja` dan `TanggalBerhentiKerja`
 *   (kosong = tak terbatas), dikurangi tanggal yang sudah digaji di rekap lain (D-454). Prorata = nilai × hari kerja ÷
 *   hari satu siklus penuh (`RekapGaji::HitungPembagiHari`), dihitung eksak lalu dibulatkan sekali ke sen setengah ke atas.
 * - **Tunjangan** `Tetap` ikut prorata. `PerHariMasuk` = jumlah × hari masuk (tidak ikut prorata karena hari masuk sudah
 *   menghitung kehadiran nyata).
 */
final class PenghitungGajiProrata
{
    public static function HitungHariKerja(?CarbonInterface $mulaiKerja, ?CarbonInterface $berhentiKerja, CarbonImmutable $awal, CarbonImmutable $akhir): int
    {
        $dari = $mulaiKerja !== null && $mulaiKerja->toDateString() > $awal->toDateString() ? CarbonImmutable::parse($mulaiKerja->toDateString()) : $awal;
        $sampai = $berhentiKerja !== null && $berhentiKerja->toDateString() < $akhir->toDateString() ? CarbonImmutable::parse($berhentiKerja->toDateString()) : $akhir;

        return $dari->greaterThan($sampai) ? 0 : (int) $dari->diffInDays($sampai) + 1;
    }

    /**
     * Rentang `awal`..`akhir` tanpa tanggal yang ada di `$terpakai` (D-454), urut dan disambung per tanggal beruntun.
     *
     * @param  list<array{Dari: string, Sampai: string}>  $terpakai
     * @return list<array{Dari: string, Sampai: string}>
     */
    public static function KurangiRentang(CarbonImmutable $awal, CarbonImmutable $akhir, array $terpakai): array
    {
        $hasil = [];
        $mulai = null;
        $sebelumnya = null;

        for ($hari = $awal; $hari->lessThanOrEqualTo($akhir); $hari = $hari->addDay()) {
            $tanggal = $hari->toDateString();

            foreach ($terpakai as $t) {
                if ($tanggal >= $t['Dari'] && $tanggal <= $t['Sampai']) {
                    if ($mulai !== null && $sebelumnya !== null) {
                        $hasil[] = ['Dari' => $mulai, 'Sampai' => $sebelumnya];
                    }

                    $mulai = null;

                    continue 2;
                }
            }

            $mulai ??= $tanggal;
            $sebelumnya = $tanggal;
        }

        return $mulai === null ? $hasil : [...$hasil, ['Dari' => $mulai, 'Sampai' => $akhir->toDateString()]];
    }

    /**
     * @param  list<array{Dari: string, Sampai: string}>  $rentang
     */
    public static function HitungHariKerjaRentang(?CarbonInterface $mulaiKerja, ?CarbonInterface $berhentiKerja, array $rentang): int
    {
        return array_sum(array_map(fn (array $r): int => self::HitungHariKerja($mulaiKerja, $berhentiKerja, CarbonImmutable::parse($r['Dari']), CarbonImmutable::parse($r['Sampai'])), $rentang));
    }

    public static function Prorata(Uang $nilai, int $hariKerja, int $jumlahHari): Uang
    {
        if ($hariKerja >= $jumlahHari) {
            return $nilai;
        }

        return Uang::Dari(BigRational::of($nilai->KeString())->multipliedBy($hariKerja)->dividedBy($jumlahHari)->toScale(Uang::SKALA, RoundingMode::HalfUp));
    }

    /**
     * @param  list<array{Nama: string, Dasar: string, Nilai: string}>  $tunjangan
     * @return array{Total: Uang, Rincian: list<array{Nama: string, Dasar: string, Nilai: string, Hari: int|null, Jumlah: string}>}
     */
    public static function HitungTunjangan(array $tunjangan, int $hariKerja, int $jumlahHari, int $hariMasuk): array
    {
        $total = Uang::Nol();
        $rincian = [];

        foreach ($tunjangan as $t) {
            $nilai = Uang::Dari($t['Nilai']);
            $perHari = $t['Dasar'] === DasarTunjangan::PerHariMasuk->value;
            $jumlah = $perHari ? $nilai->Kali($hariMasuk) : self::Prorata($nilai, $hariKerja, $jumlahHari);
            $total = $total->Tambah($jumlah);
            $rincian[] = [
                'Nama' => $t['Nama'],
                'Dasar' => $t['Dasar'],
                'Nilai' => $nilai->KeString(),
                'Hari' => $perHari ? $hariMasuk : ($hariKerja < $jumlahHari ? $hariKerja : null),
                'Jumlah' => $jumlah->KeString(),
            ];
        }

        return ['Total' => $total, 'Rincian' => $rincian];
    }
}
