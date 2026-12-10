<?php

declare(strict_types=1);

use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Pembelian\BantuanPembelian;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar faktur pembelian memuat baris sungguhan (nomor, pemasok, total, sisa hutang), mengikuti cari
 * yang aktif di tabel, dan tidak membocorkan faktur tenant lain.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

it('ekspor faktur: baris faktur dengan pemasok, total, dan sisa hutang; cari menyaring; tenant lain tidak terlihat', function (): void {
    $t = BantuanPembelian::SiapkanTenant();
    $pemasok = BantuanPembelian::BuatPemasok('CV Sumber Rejeki Karanganyar', idPengguna: $t['Pemilik']->Id);
    $beras = BantuanKatalog::BuatProduk(['Nama' => 'Beras Premium Rojolele 5 kg'], '85000.00', $t['Pcs']);
    $grn = BantuanPembelian::TerimaTanpaPo($pemasok, $t['Gudang'], [[$beras, '10', '60000']], $t['Pemilik']->Id);
    $faktur = BantuanPembelian::Fakturkan($pemasok, [$grn], $t['Pemilik']->Id);

    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id);
    $csv = $this->get('/kelola/pembelian/faktur/ekspor?format=csv')->assertOk()->streamedContent();

    expect($csv)->toContain('Nomor faktur')
        ->and($csv)->toContain($faktur->Nomor)
        ->and($csv)->toContain('CV Sumber Rejeki Karanganyar')
        ->and($csv)->toContain('600000');

    // Cari yang tidak cocok menghasilkan berkas tanpa baris faktur itu.
    $kosong = $this->get('/kelola/pembelian/faktur/ekspor?format=csv&cari=tidak-ada-nomor-ini')->assertOk()->streamedContent();
    expect($kosong)->not->toContain($faktur->Nomor);

    // Tenant lain tidak melihat faktur tenant ini.
    $lain = BantuanPembelian::SiapkanTenant(namaUsaha: 'Toko Sebelah Pasar Gede');
    BantuanPersediaan::MasukSebagai($this, $lain['Tenant']->Id);
    expect($this->get('/kelola/pembelian/faktur/ekspor?format=csv')->assertOk()->streamedContent())->not->toContain($faktur->Nomor);
});

it('ekspor pesanan, penerimaan, dan pemasok memuat baris sungguhan dengan kolom yang benar', function (): void {
    $t = BantuanPembelian::SiapkanTenant();
    $pemasok = BantuanPembelian::BuatPemasok('CV Mitra Tani Wonogiri', idPengguna: $t['Pemilik']->Id);
    $minyak = BantuanKatalog::BuatProduk(['Nama' => 'Minyak Goreng Curah 1 L'], '18000.00', $t['Pcs']);
    $po = BantuanPembelian::BuatPoDisetujui($pemasok, $t['Gudang'], [[$minyak, '20', '15000']], $t['Pemilik']->Id);
    $grn = BantuanPembelian::TerimaDariPo($po, ['20'], $t['Pemilik']->Id);

    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id);
    $ambil = fn (string $alamat): string => $this->get("{$alamat}?format=csv")->assertOk()->streamedContent();

    $pesanan = $ambil('/kelola/pembelian/pesanan/ekspor');
    expect($pesanan)->toContain($po->Nomor)->and($pesanan)->toContain('CV Mitra Tani Wonogiri')->and($pesanan)->toContain('300000');

    $penerimaan = $ambil('/kelola/pembelian/penerimaan/ekspor');
    expect($penerimaan)->toContain($grn->Nomor)->and($penerimaan)->toContain('CV Mitra Tani Wonogiri');

    $daftarPemasok = $ambil('/kelola/pembelian/pemasok/ekspor');
    expect($daftarPemasok)->toContain('CV Mitra Tani Wonogiri')->and($daftarPemasok)->toContain('Kode');
});
