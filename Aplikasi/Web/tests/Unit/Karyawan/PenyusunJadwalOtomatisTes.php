<?php

declare(strict_types=1);

use App\Domain\Karyawan\Layanan\PenyusunJadwalOtomatis as P;

/*
 * F-18 D-361: susun jadwal otomatis memenuhi kebutuhan staf dengan karyawan yang tersedia, adil menurut jam minggu itu,
 * dan menghormati cuti, ketersediaan, batas jam seminggu, serta jeda istirahat.
 */

const HARI_UJI = ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'];

/** @param  array<string, mixed>  $isian */
function KaryawanSusunUji(string $nama, array $isian = []): array
{
    return ['Uuid' => 'U-'.$nama, 'Nama' => $nama, 'Shift' => [], 'Cuti' => [], 'TidakBisa' => [], ...$isian];
}

it('mengisi kekurangan dengan shift bernama terpendek yang menutupi kebutuhan, karyawan berjam paling sedikit dulu', function (): void {
    $hasil = P::Susun(
        HARI_UJI,
        [HARI_UJI[0]],
        [['HariKe' => 1, 'JamMulai' => '10:00', 'JamSelesai' => '14:00', 'Minimal' => 2]],
        [['Uuid' => 'S-PANJANG', 'JamMulai' => '07:00', 'JamSelesai' => '19:00'], ['Uuid' => 'S-PAGI', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']],
        [
            KaryawanSusunUji('Budi', ['Shift' => ['2026-12-08' => [['JamMulai' => '08:00', 'JamSelesai' => '16:00', 'DiOutlet' => true]]]]),
            KaryawanSusunUji('Ani'),
            KaryawanSusunUji('Citra'),
        ],
        null,
        null,
    );

    expect($hasil['TidakTerpenuhi'])->toBe(0)
        ->and(array_column($hasil['Sel'], 'UuidKaryawan'))->toBe(['U-Ani', 'U-Citra'])
        ->and($hasil['Sel'][0]['Shift'])->toBe([['JamMulai' => '08:00', 'JamSelesai' => '16:00', 'UuidShift' => 'S-PAGI']]);
});

it('staf yang sudah terjadwal di outlet ini mengurangi kekurangan, shift outlet lain tidak', function (): void {
    $hasil = P::Susun(
        HARI_UJI,
        HARI_UJI,
        [['HariKe' => 1, 'JamMulai' => '10:00', 'JamSelesai' => '12:00', 'Minimal' => 2]],
        [],
        [
            KaryawanSusunUji('Ani', ['Shift' => ['2026-12-07' => [['JamMulai' => '09:00', 'JamSelesai' => '17:00', 'DiOutlet' => true]]]]),
            KaryawanSusunUji('Budi', ['Shift' => ['2026-12-07' => [['JamMulai' => '09:00', 'JamSelesai' => '17:00', 'DiOutlet' => false]]]]),
            KaryawanSusunUji('Citra'),
        ],
        null,
        null,
    );

    expect($hasil['Sel'])->toBe([['UuidKaryawan' => 'U-Citra', 'Tanggal' => '2026-12-07', 'Shift' => [['JamMulai' => '10:00', 'JamSelesai' => '12:00', 'UuidShift' => null]]]]);
});

it('melewati karyawan cuti, tidak bisa, melewati batas jam, atau jedanya kurang, lalu mencatat yang tidak terpenuhi', function (): void {
    $hasil = P::Susun(
        HARI_UJI,
        HARI_UJI,
        [['HariKe' => 2, 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Minimal' => 5]],
        [],
        [
            KaryawanSusunUji('Cuti', ['Cuti' => ['2026-12-08']]),
            KaryawanSusunUji('Kuliah', ['TidakBisa' => [2 => [['JamMulai' => '07:00', 'JamSelesai' => '09:00']]]]),
            KaryawanSusunUji('Libur', ['TidakBisa' => [2 => [['JamMulai' => null, 'JamSelesai' => null]]]]),
            KaryawanSusunUji('Lembur', ['Shift' => ['2026-12-09' => [['JamMulai' => '08:00', 'JamSelesai' => '20:00', 'DiOutlet' => false]], '2026-12-10' => [['JamMulai' => '08:00', 'JamSelesai' => '20:00', 'DiOutlet' => false]], '2026-12-11' => [['JamMulai' => '08:00', 'JamSelesai' => '20:00', 'DiOutlet' => false]]]]),
            KaryawanSusunUji('Malam', ['Shift' => ['2026-12-07' => [['JamMulai' => '18:00', 'JamSelesai' => '02:00', 'DiOutlet' => true]]]]),
            KaryawanSusunUji('Siap'),
        ],
        40 * 60,
        8 * 60,
    );

    expect(array_column($hasil['Sel'], 'UuidKaryawan'))->toBe(['U-Siap'])->and($hasil['TidakTerpenuhi'])->toBe(4);
});

it('hari yang sudah lewat dan kebutuhan lewat tengah malam tidak diisi', function (): void {
    $hasil = P::Susun(
        HARI_UJI,
        [HARI_UJI[1]],
        [['HariKe' => 1, 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Minimal' => 1], ['HariKe' => 2, 'JamMulai' => '22:00', 'JamSelesai' => '02:00', 'Minimal' => 1]],
        [],
        [KaryawanSusunUji('Ani')],
        null,
        null,
    );

    expect($hasil)->toBe(['Sel' => [], 'TidakTerpenuhi' => 0]);
});
