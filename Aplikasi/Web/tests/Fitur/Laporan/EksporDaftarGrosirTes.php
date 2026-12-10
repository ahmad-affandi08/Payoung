<?php

declare(strict_types=1);

use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Pelanggan\Model\Pelanggan;
use App\Domain\Penjualan\Model\FakturPenjualan;
use App\Domain\Penjualan\Model\PesananGrosir;
use App\Domain\Penjualan\Model\ReturGrosir;
use App\Domain\Penjualan\Model\SuratJalan;
use Illuminate\Support\Carbon;
use Tests\Pendukung\Katalog\BantuanHarga;
use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Persediaan\BantuanStokAwal;
use Tests\Pendukung\Tenant\BantuanFitur;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar grosir (pesanan, surat jalan, faktur, retur) memakai kop seragam D-43 dan kueri daftar yang sama
 * dengan layar. Ekspor surat jalan sengaja tanpa harga atau nilai uang, seperti cetakannya.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-09-27 03:00:00');
    BantuanPendaftaran::SiapkanPrasyarat();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/** @return array<string, array{0: string, 1: string}> alamat ekspor => [judul kop, salah satu judul kolom] */
function DaftarEksporGrosir(): array
{
    return [
        '/kelola/grosir/pesanan/ekspor' => ['Daftar Pesanan Grosir', 'Minta dikirim'],
        '/kelola/grosir/surat-jalan/ekspor' => ['Daftar Surat Jalan Grosir', 'Nomor surat jalan'],
        '/kelola/grosir/faktur/ekspor' => ['Daftar Faktur Penjualan Grosir', 'Nomor Faktur Pajak'],
        '/kelola/grosir/retur/ekspor' => ['Daftar Retur Grosir', 'Nota kredit'],
    ];
}

it('ekspor daftar grosir: CSV berkolom benar dan Excel bisa diunduh walau belum ada data', function (): void {
    $k = BantuanPersediaan::SiapkanTenant('Grosir Sumber Pangan');
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id);

    foreach (DaftarEksporGrosir() as $alamat => [, $kolom]) {
        expect($this->get("{$alamat}?format=csv")->assertOk()->streamedContent())->toContain($kolom);
        expect($this->get("{$alamat}?format=xlsx")->assertOk()->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');
    }
});

it('Kasir tidak boleh mengunduh ekspor daftar grosir', function (): void {
    $k = BantuanPersediaan::SiapkanTenant('Grosir Sumber Pangan');
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Kasir);

    foreach (array_keys(DaftarEksporGrosir()) as $alamat) {
        $this->get($alamat)->assertForbidden();
    }
});

it('ekspor memuat baris sungguhan, dan surat jalan tanpa angka uang', function (): void {
    $k = BantuanPersediaan::SiapkanTenant('Grosir Sumber Pangan');
    BantuanFitur::Beri($k['Tenant']->Id, 'piutang.grosir');
    $gula = BantuanKatalog::BuatProduk(['Nama' => 'Gula Pasir Kemasan 1 kg'], '15000.00', $k['Pcs']);
    BantuanStokAwal::BuatDanPosting($k['Gudang'], [BantuanStokAwal::Baris($gula, '1000', '11000')], $k['Pemilik']->Id, '2026-09-01');
    $toko = Pelanggan::query()->create(['Nama' => 'Toko Makmur Jaya', 'NoHp' => '6281355550005', 'LimitKredit' => '50000000', 'TerminHari' => 30]);
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id);

    $this->post('/kelola/grosir/pesanan', [
        'UuidPelanggan' => $toko->Uuid,
        'UuidOutlet' => $k['Outlet']->Uuid,
        'Tanggal' => '2026-09-27',
        'Baris' => [['UuidProduk' => $gula->Uuid, 'UuidProdukSatuan' => BantuanHarga::SatuanDasar($gula)->Uuid, 'Jumlah' => '200']],
    ])->assertSessionHasNoErrors();
    $pesanan = PesananGrosir::query()->sole();
    $this->post("/kelola/grosir/pesanan/{$pesanan->Uuid}/konfirmasi")->assertSessionHasNoErrors();
    $this->post("/kelola/grosir/pesanan/{$pesanan->Uuid}/kirim", [
        'UuidGudang' => $k['Gudang']->Uuid,
        'Tanggal' => '2026-09-27',
        'Baris' => [['Urutan' => 1, 'Jumlah' => '200']],
    ])->assertSessionHasNoErrors();
    $suratJalan = SuratJalan::query()->sole();
    $this->post('/kelola/grosir/faktur', ['UuidSuratJalan' => [$suratJalan->Uuid], 'Tanggal' => '2026-09-27'])->assertSessionHasNoErrors();
    $faktur = FakturPenjualan::query()->sole();
    $this->post('/kelola/grosir/retur', [
        'UuidSuratJalan' => $suratJalan->Uuid,
        'Tanggal' => '2026-09-27',
        'Alasan' => 'Sepuluh sak basah kena hujan.',
        'Baris' => [['Urutan' => 1, 'Jumlah' => '10', 'Kondisi' => 'Rusak']],
    ])->assertSessionHasNoErrors();
    $retur = ReturGrosir::query()->sole();

    $ambil = fn (string $alamat): string => $this->get("{$alamat}?format=csv")->assertOk()->streamedContent();

    $csvPesanan = $ambil('/kelola/grosir/pesanan/ekspor');
    expect($csvPesanan)->toContain($pesanan->Nomor)->and($csvPesanan)->toContain('Toko Makmur Jaya')->and($csvPesanan)->toContain('3000000');

    $csvSuratJalan = $ambil('/kelola/grosir/surat-jalan/ekspor');
    expect($csvSuratJalan)->toContain($suratJalan->Nomor)->and($csvSuratJalan)->toContain('Toko Makmur Jaya')->and($csvSuratJalan)->toContain($faktur->Nomor)
        // Surat jalan tanpa harga: tidak ada total (3.000.000) maupun HPP (2.200.000), dengan format angka apa pun.
        ->and($csvSuratJalan)->not->toMatch('/3[.,]?000[.,]?000|2[.,]?200[.,]?000/');

    $csvFaktur = $ambil('/kelola/grosir/faktur/ekspor');
    expect($csvFaktur)->toContain($faktur->Nomor)->and($csvFaktur)->toContain('Toko Makmur Jaya')->and($csvFaktur)->toContain('3000000');

    $csvRetur = $ambil('/kelola/grosir/retur/ekspor');
    expect($csvRetur)->toContain($retur->Nomor)->and($csvRetur)->toContain($suratJalan->Nomor)->and($csvRetur)->toContain('150000');
});
