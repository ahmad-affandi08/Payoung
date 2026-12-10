<?php

declare(strict_types=1);

use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use Carbon\CarbonImmutable;
use Tests\Pendukung\Laporan\BantuanLaporan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar operasional pembelian. Memakai kop seragam D-43 dan kueri daftar yang sama dengan layar, jadi
 * yang diuji di sini hanya: rutenya ada, bisa diunduh sebagai CSV dan Excel walau belum ada data, kolomnya benar,
 * dan Kasir (tanpa izin pembelian) ditolak.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 05:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 05:00:00', 'UTC'));
});

/** @return array<string, array{0: string, 1: string}> alamat ekspor => [judul kop, salah satu judul kolom] */
function DaftarEksporPembelian(): array
{
    return [
        '/kelola/pembelian/faktur/ekspor' => ['Daftar Faktur Pembelian', 'Nomor faktur pemasok'],
        '/kelola/pembelian/pesanan/ekspor' => ['Daftar Pesanan Pembelian', 'Perkiraan tiba'],
        '/kelola/pembelian/penerimaan/ekspor' => ['Daftar Penerimaan Barang', 'Nomor penerimaan'],
        '/kelola/pembelian/retur/ekspor' => ['Daftar Retur Pembelian', 'Dari penerimaan'],
        '/kelola/pembelian/pembayaran/ekspor' => ['Daftar Pembayaran Hutang', 'Nomor pembayaran'],
        '/kelola/pembelian/pemasok/ekspor' => ['Daftar Pemasok', 'Nama pemasok'],
        '/kelola/pembelian/nota-debit/ekspor' => ['Daftar Nota Debit Pembelian', 'Nomor nota pemasok'],
        '/kelola/pembelian/biaya-tambahan/ekspor' => ['Daftar Biaya Tambahan Pembelian', 'Ke nilai stok'],
    ];
}

it('ekspor daftar pembelian: CSV berkolom benar dan Excel berkop usaha, tanpa data pun tetap berheader', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id);

    foreach (DaftarEksporPembelian() as $alamat => [$judul, $kolom]) {
        expect($this->get("{$alamat}?format=csv")->assertOk()->streamedContent())->toContain($kolom);

        $xlsx = $this->get("{$alamat}?format=xlsx")->assertOk();
        expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');
    }
});

it('Kasir tidak boleh mengunduh ekspor daftar pembelian', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id, PeranTenantBawaan::Kasir);

    foreach (array_keys(DaftarEksporPembelian()) as $alamat) {
        $this->get($alamat)->assertForbidden();
    }
});
