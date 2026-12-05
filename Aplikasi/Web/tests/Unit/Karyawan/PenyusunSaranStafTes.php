<?php

declare(strict_types=1);

use App\Domain\Karyawan\Layanan\PenyusunSaranStaf as P;

/*
 * F-18 D-361: saran jumlah staf dari penjualan 4 minggu terakhir. Perkiraan penjualan = rata-rata per hari dalam minggu,
 * saran staf per jam = rata-rata transaksi ÷ transaksi per staf per jam, dibulatkan ke atas.
 */

it('menghitung perkiraan penjualan per hari dan saran staf per jam dibulatkan ke atas', function (): void {
    $hasil = P::Susun([
        ['Hari' => 1, 'Jam' => 11, 'Bersih' => '4000000.00', 'JumlahTransaksi' => 80],
        ['Hari' => 1, 'Jam' => 12, 'Bersih' => '6000000.50', 'JumlahTransaksi' => 81],
        ['Hari' => 6, 'Jam' => 9, 'Bersih' => '100000.00', 'JumlahTransaksi' => 1],
    ], 4, 10);

    expect($hasil['PerkiraanHarian'][1])->toBe('2500000.13')
        ->and($hasil['PerkiraanHarian'][2])->toBe('0.00')
        ->and($hasil['PerkiraanHarian'][6])->toBe('25000.00')
        ->and($hasil['SaranPerJam'])->toBe([
            ['HariKe' => 1, 'Jam' => 11, 'RataTransaksi' => '20.0', 'Saran' => 2],
            ['HariKe' => 1, 'Jam' => 12, 'RataTransaksi' => '20.3', 'Saran' => 3],
            ['HariKe' => 6, 'Jam' => 9, 'RataTransaksi' => '0.3', 'Saran' => 1],
        ]);
});

it('tanpa transaksi per staf tidak ada saran, perkiraan penjualan tetap', function (): void {
    $hasil = P::Susun([['Hari' => 3, 'Jam' => 10, 'Bersih' => '300000.00', 'JumlahTransaksi' => 12]], 4, null);

    expect($hasil['SaranPerJam'])->toBe([])->and($hasil['PerkiraanHarian'][3])->toBe('75000.00');
});

it('jam berurutan dengan saran sama digabung jadi satu kebutuhan, jam 23 berakhir 23:59', function (): void {
    expect(P::SusunKebutuhan([
        ['HariKe' => 1, 'Jam' => 10, 'RataTransaksi' => '5.0', 'Saran' => 1],
        ['HariKe' => 1, 'Jam' => 11, 'RataTransaksi' => '9.0', 'Saran' => 1],
        ['HariKe' => 1, 'Jam' => 12, 'RataTransaksi' => '25.0', 'Saran' => 3],
        ['HariKe' => 1, 'Jam' => 14, 'RataTransaksi' => '25.0', 'Saran' => 3],
        ['HariKe' => 2, 'Jam' => 23, 'RataTransaksi' => '1.0', 'Saran' => 1],
    ]))->toBe([
        ['HariKe' => 1, 'JamMulai' => '10:00', 'JamSelesai' => '12:00', 'Minimal' => 1],
        ['HariKe' => 1, 'JamMulai' => '12:00', 'JamSelesai' => '13:00', 'Minimal' => 3],
        ['HariKe' => 1, 'JamMulai' => '14:00', 'JamSelesai' => '15:00', 'Minimal' => 3],
        ['HariKe' => 2, 'JamMulai' => '23:00', 'JamSelesai' => '23:59', 'Minimal' => 1],
    ]);
});
