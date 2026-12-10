<?php

declare(strict_types=1);

use App\Domain\Referensi\Enum\JenisReferensiBank;
use App\Domain\Referensi\Kueri\ReferensiBankAktif;
use App\Domain\Referensi\Model\ReferensiBank;

/*
 * D-392: tanpa daftar bank bawaan, edisi Lisensi (tanpa konsol) tidak bisa membuat metode EDC, QRIS (EDC), atau
 * transfer karena isian bank wajib dan daftarnya selalu kosong.
 */
describe('Referensi bank bawaan (P-02, D-392)', function (): void {
    it('mengisi bank & dompet digital lewat referensi:siapkan-bank sekali saja', function (): void {
        $this->artisan('referensi:siapkan-bank')->expectsOutputToContain('30 bank/dompet digital ditambahkan.')->assertExitCode(0);
        $this->artisan('referensi:siapkan-bank')->expectsOutputToContain('0 bank/dompet digital ditambahkan.')->assertExitCode(0);

        $kodeEdc = array_column(app(ReferensiBankAktif::class)->Ambil([JenisReferensiBank::Bank, JenisReferensiBank::JaringanEdc]), 'Kode');
        $kodeEwallet = array_column(app(ReferensiBankAktif::class)->Ambil([JenisReferensiBank::Ewallet]), 'Kode');

        expect($kodeEdc)->toContain('BCA', 'BRI', 'MANDIRI', 'BNI', 'BSI')->toHaveCount(25)
            ->and($kodeEwallet)->toContain('GOPAY', 'OVO', 'DANA', 'SHOPEEPAY');
    });

    it('tidak menimpa bank yang sudah diubah atau dinonaktifkan di konsol', function (): void {
        ReferensiBank::query()->create(['Kode' => 'BCA', 'Nama' => 'Bank Central Asia', 'Jenis' => JenisReferensiBank::Bank, 'Aktif' => false]);

        $this->artisan('referensi:siapkan-bank')->expectsOutputToContain('29 bank/dompet digital ditambahkan.');

        $bca = ReferensiBank::query()->where('Kode', 'BCA')->sole();
        expect($bca->Nama)->toBe('Bank Central Asia')->and($bca->Aktif)->toBeFalse();
    });
});
