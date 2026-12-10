<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Layanan\PenjelasPerubahanUang;

/*
 * F-14 (D-394): kalimat penjelas perubahan uang. Perubahan kecil tidak disebut, yang disebut selalu yang terbesar,
 * dan uangnya tampil dalam Rupiah utuh tanpa pembulatan float.
 */

function BarisUang(string $label, string $nilai, string $lalu): array
{
    return ['Label' => $label, 'Nilai' => $nilai, 'NilaiSebelumnya' => $lalu];
}

it('selisih turun, biaya listrik naik, penjualan kopi turun: tiga kalimat bernilai rupiah', function (): void {
    $kalimat = PenjelasPerubahanUang::Susun(
        ['Selisih' => '4000000.00', 'SelisihSebelumnya' => '6500000.00'],
        [BarisUang('Penjualan kopi', '8000000.00', '11000000.00'), BarisUang('Penjualan roti', '3000000.00', '2900000.00')],
        [BarisUang('Listrik', '1800000.00', '1200000.00'), BarisUang('Sewa', '5000000.00', '5000000.00')],
        'BulanLalu',
    );

    expect($kalimat)->toBe([
        'Selisih uang turun Rp 2.500.000 dibanding bulan lalu pada tanggal yang sama.',
        'Pengeluaran yang paling naik: Listrik, naik Rp 600.000.',
        'Pemasukan yang paling turun: Penjualan kopi, turun Rp 3.000.000.',
    ]);
});

it('selisih naik: yang disebut pemasukan yang paling naik', function (): void {
    $kalimat = PenjelasPerubahanUang::Susun(
        ['Selisih' => '8000000.00', 'SelisihSebelumnya' => '5000000.00'],
        [BarisUang('Penjualan kopi', '12000000.00', '9000000.00'), BarisUang('Penjualan roti', '3000000.00', '2000000.00')],
        [],
        'Kemarin',
    );

    expect($kalimat)->toBe([
        'Selisih uang naik Rp 3.000.000 dibanding kemarin.',
        'Pemasukan yang paling naik: Penjualan kopi, naik Rp 3.000.000.',
    ]);
});

it('perubahan kecil di bawah Rp 100.000 atau di bawah 20 persen tidak disebut', function (): void {
    $kalimat = PenjelasPerubahanUang::Susun(
        ['Selisih' => '1050000.00', 'SelisihSebelumnya' => '1000000.00'],
        [BarisUang('Penjualan', '10050000.00', '10000000.00')],
        [BarisUang('Sewa', '5100000.00', '5000000.00'), BarisUang('Plastik', '90000.00', '30000.00'), BarisUang('Gas', '2300000.00', '2000000.00')],
        'PeriodeSebelumnya',
    );

    // Plastik naik 200% tetapi hanya Rp 60.000, Gas naik Rp 300.000 tetapi hanya 15%.
    expect($kalimat)->toBe([]);
});

it('biaya baru yang belum ada di periode pembanding disebut walau persennya tak terhingga', function (): void {
    $kalimat = PenjelasPerubahanUang::Susun(
        ['Selisih' => '1000000.00', 'SelisihSebelumnya' => '1000000.00'],
        [],
        [BarisUang('Servis AC', '750000.00', '0.00')],
        'MingguLalu',
    );

    expect($kalimat)->toBe(['Pengeluaran yang paling naik: Servis AC, naik Rp 750.000.']);
});

it('selisih negatif dan jenis pembanding tak dikenal memakai kata periode sebelumnya', function (): void {
    $kalimat = PenjelasPerubahanUang::Susun(
        ['Selisih' => '-500000.00', 'SelisihSebelumnya' => '1500000.00'],
        [],
        [],
        'TidakDikenal',
    );

    expect($kalimat)->toBe(['Selisih uang turun Rp 2.000.000 dibanding periode sebelumnya.']);
});

it('periode pembanding kosong (tenant baru) tidak menghasilkan kalimat apa pun', function (): void {
    $kalimat = PenjelasPerubahanUang::Susun(
        ['Selisih' => '2500000.00', 'SelisihSebelumnya' => '0.00'],
        [BarisUang('Penjualan', '4000000.00', '0.00')],
        [BarisUang('Listrik', '1500000.00', '0.00')],
        'BulanLalu',
    );

    expect($kalimat)->toBe([]);
});
