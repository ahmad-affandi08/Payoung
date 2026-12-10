<?php

declare(strict_types=1);

use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Persediaan\Enum\JenisMutasi;
use App\Domain\Persediaan\Enum\JenisReferensiMutasi;
use Carbon\CarbonImmutable;
use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Laporan\BantuanLaporan as BantuanLaporanUmum;
use Tests\Pendukung\Persediaan\BantuanLaporan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar persediaan. Memakai kop seragam D-43 dan kueri daftar yang sama dengan layar, jadi yang diuji di
 * sini: rutenya ada, bisa diunduh sebagai CSV dan Excel walau belum ada data, kolomnya benar, isi Posisi stok dan Kartu
 * stok sama dengan data, dan Kasir (tanpa izin `persediaan.lihat`) ditolak.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 05:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 05:00:00', 'UTC'));
});

/** @return array<string, array{0: string, 1: string}> alamat ekspor => [judul kop, salah satu judul kolom] */
function DaftarEksporPersediaan(): array
{
    return [
        '/kelola/persediaan/saldo/ekspor' => ['Posisi Stok', 'Nilai persediaan'],
        '/kelola/persediaan/stok-awal/ekspor' => ['Daftar Stok Awal', 'Total nilai'],
        '/kelola/persediaan/transfer/ekspor' => ['Daftar Transfer Stok', 'Lokasi tujuan'],
        '/kelola/persediaan/penyesuaian/ekspor' => ['Daftar Penyesuaian Stok', 'Nilai perkiraan'],
        '/kelola/persediaan/opname/ekspor' => ['Daftar Stok Opname', 'Nilai kurang'],
        '/kelola/persediaan/produksi/ekspor' => ['Daftar Order Produksi', 'Produk hasil'],
        '/kelola/persediaan/bahan-terbuang/ekspor' => ['Daftar Bahan Terbuang', 'Nilai (HPP)'],
    ];
}

it('ekspor daftar persediaan: CSV berkolom benar dan Excel, tanpa data pun tetap berheader', function (): void {
    $d = BantuanLaporanUmum::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id);

    foreach (DaftarEksporPersediaan() as $alamat => [$judul, $kolom]) {
        expect($this->get("{$alamat}?format=csv")->assertOk()->streamedContent())->toContain($kolom);

        $xlsx = $this->get("{$alamat}?format=xlsx")->assertOk();
        expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');
    }
});

it('ekspor Posisi stok dan Kartu stok memuat data stok yang sama dengan layar', function (): void {
    $t = BantuanPersediaan::SiapkanTenant('Toko Sembako Berkah Jaya');
    $minyak = BantuanKatalog::BuatProduk(['Nama' => 'Minyak Goreng Sawit Bening Kemasan Pouch 2 Liter', 'Sku' => 'MGS-2L'], '38500.00', $t['Pcs']);
    BantuanLaporan::CatatMutasi($minyak, $t['Gudang'], '24.0000', '924000.00', '2026-09-01', timpa: ['NomorReferensi' => 'SA/2026/09/0001']);
    BantuanLaporan::CatatMutasi($minyak, $t['Gudang'], '-3.0000', '-115500.00', '2026-09-05', JenisMutasi::Penjualan, JenisReferensiMutasi::Penjualan, timpa: ['NomorReferensi' => 'PJ/TKO/0001']);
    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id);

    $saldo = $this->get('/kelola/persediaan/saldo/ekspor?format=csv')->assertOk()->streamedContent();
    expect($saldo)->toContain('Minyak Goreng Sawit Bening Kemasan Pouch 2 Liter')->toContain('MGS-2L')->toContain('808500.00');

    $kartu = $this->get("/kelola/persediaan/kartu-stok/ekspor?format=csv&produk={$minyak->Uuid}&gudang={$t['Gudang']->Uuid}&dari=2026-09-01&sampai=2026-09-30")->assertOk()->streamedContent();
    expect($kartu)->toContain('SA/2026/09/0001')->toContain('PJ/TKO/0001');

    $this->get('/kelola/persediaan/kartu-stok/ekspor?format=csv')->assertNotFound();
});

it('Kasir tidak boleh mengunduh ekspor daftar persediaan', function (): void {
    $d = BantuanLaporanUmum::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id, PeranTenantBawaan::Kasir);

    foreach ([...array_keys(DaftarEksporPersediaan()), '/kelola/persediaan/kartu-stok/ekspor'] as $alamat) {
        $this->get($alamat)->assertForbidden();
    }
});
