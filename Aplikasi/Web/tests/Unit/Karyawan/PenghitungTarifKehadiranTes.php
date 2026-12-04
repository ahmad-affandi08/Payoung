<?php

declare(strict_types=1);

use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\SatuanTarif;
use App\Domain\Karyawan\Enum\SiklusGaji;
use App\Domain\Karyawan\Layanan\PenghitungTarifKehadiran as P;
use App\Domain\Karyawan\Model\Karyawan;

/*
 * F-18 bagian 5, D-358: lembur dan potongan kehadiran dalam rupiah atau persen dari upah. Upah sejam = gaji bulanan ÷ 173
 * (PP 35/2021), gaji mingguan ÷ 40, upah harian × 25 ÷ 173. Upah per menit = upah sejam ÷ 60. Upah sehari = gaji pokok ÷
 * hari berjadwal di periode rekap.
 */

/** @param array<string, mixed> $isian */
function KaryawanTarifUji(array $isian): Karyawan
{
    return (new Karyawan)->forceFill([
        'GajiPokok' => '3460000',
        'SiklusGaji' => SiklusGaji::Bulanan->value,
        'DasarGaji' => DasarGaji::Tetap->value,
        ...$isian,
    ]);
}

it('rupiah tetap seperti sebelumnya: tarif × jam, × menit, × hari', function (): void {
    $k = KaryawanTarifUji(['TarifLemburPerJam' => '20000', 'PotonganTerlambatPerMenit' => '1000', 'PotonganTidakMasukPerHari' => '100000']);

    expect(P::HitungLembur($k, 90)->KeString())->toBe('30000.00')
        ->and(P::HitungPotonganTerlambat($k, 15)->KeString())->toBe('15000.00')
        ->and(P::HitungPotonganTidakMasuk($k, 2, 20)->KeString())->toBe('200000.00');
});

it('persen gaji bulanan: dari upah sejam 1/173 gaji, upah per menit, dan upah sehari per hari berjadwal', function (): void {
    // Rp 3.460.000 ÷ 173 = Rp 20.000 sejam; Rp 3.460.000 ÷ 20 hari berjadwal = Rp 173.000 sehari.
    $k = KaryawanTarifUji([
        'TarifLemburPerJam' => '150', 'SatuanTarifLembur' => SatuanTarif::Persen->value,
        'PotonganTerlambatPerMenit' => '100', 'SatuanPotonganTerlambat' => SatuanTarif::Persen->value,
        'PotonganTidakMasukPerHari' => '50', 'SatuanPotonganTidakMasuk' => SatuanTarif::Persen->value,
    ]);

    expect(P::AmbilUpahSejam($k)->toScale(2)->__toString())->toBe('20000.00')
        ->and(P::HitungLembur($k, 90)->KeString())->toBe('45000.00')
        ->and(P::HitungPotonganTerlambat($k, 15)->KeString())->toBe('5000.00')
        ->and(P::HitungPotonganTidakMasuk($k, 2, 20)->KeString())->toBe('173000.00');
});

it('persen gaji mingguan dari gaji ÷ 40 jam, upah harian dari upah sehari × 25 ÷ 173', function (): void {
    $mingguan = KaryawanTarifUji(['GajiPokok' => '800000', 'SiklusGaji' => SiklusGaji::Mingguan->value, 'TarifLemburPerJam' => '200', 'SatuanTarifLembur' => SatuanTarif::Persen->value]);
    $harian = KaryawanTarifUji(['GajiPokok' => '138400', 'DasarGaji' => DasarGaji::PerHariMasuk->value, 'TarifLemburPerJam' => '150', 'SatuanTarifLembur' => SatuanTarif::Persen->value]);

    expect(P::HitungLembur($mingguan, 30)->KeString())->toBe('20000.00')
        ->and(P::HitungLembur($harian, 60)->KeString())->toBe('30000.00');
});

it('pecahan dihitung eksak lalu dibulatkan sekali ke sen, setengah ke atas', function (): void {
    // Rp 3.000.000 ÷ 173 × 150% ÷ 60 × 1 menit = 433,5260… → 433,53.
    $k = KaryawanTarifUji(['GajiPokok' => '3000000', 'TarifLemburPerJam' => '150', 'SatuanTarifLembur' => SatuanTarif::Persen->value]);

    expect(P::HitungLembur($k, 1)->KeString())->toBe('433.53')
        ->and(P::HitungLembur($k, 60)->KeString())->toBe('26011.56');
});

it('tidak menghasilkan potongan atau lembur bila tarif kosong, gaji kosong, tanpa hari berjadwal, atau berupah harian', function (): void {
    $tanpaTarif = KaryawanTarifUji([]);
    $tanpaGaji = KaryawanTarifUji(['GajiPokok' => null, 'TarifLemburPerJam' => '150', 'SatuanTarifLembur' => SatuanTarif::Persen->value]);
    $persenHari = KaryawanTarifUji(['PotonganTidakMasukPerHari' => '100', 'SatuanPotonganTidakMasuk' => SatuanTarif::Persen->value]);
    $harian = KaryawanTarifUji(['DasarGaji' => DasarGaji::PerHariMasuk->value, 'PotonganTidakMasukPerHari' => '100000']);

    expect(P::HitungLembur($tanpaTarif, 120)->KeString())->toBe('0.00')
        ->and(P::HitungLembur($tanpaGaji, 120)->KeString())->toBe('0.00')
        ->and(P::HitungPotonganTidakMasuk($persenHari, 2, 0)->KeString())->toBe('0.00')
        ->and(P::HitungPotonganTidakMasuk($harian, 2, 20)->KeString())->toBe('0.00');
});
