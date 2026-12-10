<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Referensi\Aksi;

use App\Domain\Referensi\Enum\JenisReferensiBank;
use App\Domain\Referensi\Model\ReferensiBank;

/**
 * Referensi pembayaran awal (P-02, D-392): bank dan dompet digital yang bisa dipilih tenant di metode pembayaran EDC,
 * QRIS (EDC), transfer, dan Aktivasi QRIS. Tanpa ini edisi Lisensi (tanpa konsol) tidak pernah punya daftar bank.
 * Idempoten: kode yang sudah ada tidak diubah, jadi bank yang dinonaktifkan atau diganti namanya di konsol tetap begitu.
 */
final class SiapkanReferensiBankBawaan
{
    /** @var list<array{0: string, 1: string, 2: JenisReferensiBank}> Kode, Nama, Jenis */
    private const DAFTAR = [
        ['BCA', 'BCA', JenisReferensiBank::Bank],
        ['BRI', 'BRI', JenisReferensiBank::Bank],
        ['MANDIRI', 'Bank Mandiri', JenisReferensiBank::Bank],
        ['BNI', 'BNI', JenisReferensiBank::Bank],
        ['BSI', 'BSI (Bank Syariah Indonesia)', JenisReferensiBank::Bank],
        ['BTN', 'BTN', JenisReferensiBank::Bank],
        ['CIMB', 'CIMB Niaga', JenisReferensiBank::Bank],
        ['PERMATA', 'Bank Permata', JenisReferensiBank::Bank],
        ['DANAMON', 'Bank Danamon', JenisReferensiBank::Bank],
        ['OCBC', 'Bank OCBC Indonesia', JenisReferensiBank::Bank],
        ['MAYBANK', 'Maybank Indonesia', JenisReferensiBank::Bank],
        ['PANIN', 'Panin Bank', JenisReferensiBank::Bank],
        ['MEGA', 'Bank Mega', JenisReferensiBank::Bank],
        ['SINARMAS', 'Bank Sinarmas', JenisReferensiBank::Bank],
        ['KBBANK', 'KB Bank (dulu Bukopin)', JenisReferensiBank::Bank],
        ['BJB', 'Bank BJB', JenisReferensiBank::Bank],
        ['DKI', 'Bank DKI', JenisReferensiBank::Bank],
        ['JATENG', 'Bank Jateng', JenisReferensiBank::Bank],
        ['JATIM', 'Bank Jatim', JenisReferensiBank::Bank],
        ['BPDDIY', 'BPD DIY', JenisReferensiBank::Bank],
        ['SUMUT', 'Bank Sumut', JenisReferensiBank::Bank],
        ['NAGARI', 'Bank Nagari', JenisReferensiBank::Bank],
        ['JAGO', 'Bank Jago', JenisReferensiBank::Bank],
        ['SEABANK', 'SeaBank', JenisReferensiBank::Bank],
        ['BLU', 'blu by BCA Digital', JenisReferensiBank::Bank],
        ['GOPAY', 'GoPay', JenisReferensiBank::Ewallet],
        ['OVO', 'OVO', JenisReferensiBank::Ewallet],
        ['DANA', 'DANA', JenisReferensiBank::Ewallet],
        ['SHOPEEPAY', 'ShopeePay', JenisReferensiBank::Ewallet],
        ['LINKAJA', 'LinkAja', JenisReferensiBank::Ewallet],
    ];

    /** @return int jumlah referensi yang baru ditambahkan */
    public function Jalankan(): int
    {
        $baru = 0;

        foreach (self::DAFTAR as [$kode, $nama, $jenis]) {
            $baru += ReferensiBank::query()->firstOrCreate(['Kode' => $kode], ['Nama' => $nama, 'Jenis' => $jenis, 'Aktif' => true])
                ->wasRecentlyCreated ? 1 : 0;
        }

        return $baru;
    }
}
