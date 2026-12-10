<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Enum\PeranAkun;
use App\Domain\Akuntansi\Kueri\SaldoUangLaci;
use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Kasir\Aksi\SiapkanKategoriBiayaBawaan;
use App\Domain\Kasir\Model\KategoriKas;
use App\Domain\Kasir\Model\MutasiKas;
use App\Domain\Katalog\Model\ProdukSatuan;
use App\Domain\Pembelian\Aksi\CatatBelanjaStokDariLaciPos;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PenerimaanBarangDetail;
use Tests\Pendukung\Kasir\BantuanKasir;
use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Pembelian\BantuanPembelian;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-381: kasir mencatat barang belanjaan bersama kas keluar "Belanja stok dari uang laci" (bisa offline, satu item outbox).
 * Server mencatat kas keluar dan belanja stok dari uang laci dalam satu transaksi: stok & HPP terbentuk, penampung
 * terpakai, kas tidak berkurang dua kali. Barang yang tidak bisa dicatat tidak menolak kas keluarnya (uangnya sudah
 * keluar), melainkan menjadi tinjauan.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

it('harga per satuan dibulatkan ke atas dan selisihnya jadi diskon, jadi total baris sama persis dengan nota', function (): void {
    $baris = CatatBelanjaStokDariLaciPos::Baris(['UuidProduk' => 'X', 'UuidProdukSatuan' => null, 'Jumlah' => Kuantitas::Dari('3'), 'Total' => Uang::Dari('40000')]);

    expect($baris->harga?->KeString())->toBe('13333.34')
        ->and($baris->diskon?->KeString())->toBe('0.02');
});

describe('D-381 barang belanjaan dari kas keluar kasir', function (): void {
    it('kas keluar + barang tercatat satu transaksi: stok & HPP terbentuk, sisa uang laci, kas tidak berkurang dua kali, kirim ulang tidak dobel', function (): void {
        $k = BantuanKasir::Siapkan($this);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        app(SiapkanKategoriBiayaBawaan::class)->Jalankan();
        $kategori = KategoriKas::query()->where('Nama', SiapkanKategoriBiayaBawaan::KATEGORI_BELANJA_LACI)->sole();
        $kopi = BantuanKatalog::BuatProduk(['Nama' => 'Kopi Arabika Gayo Sangrai 1 kg']);
        $gula = BantuanKatalog::BuatProduk(['Nama' => 'Gula Pasir Kristal Putih 1 kg']);
        $shift = BantuanKasir::ItemBukaShift($k['Kasir']);
        $keluar = BantuanKasir::ItemMutasiKas($shift['Uuid'], $k['Kasir'], 'Keluar', '150000.00', $kategori, ['Barang' => [
            ['UuidProduk' => $kopi->Uuid, 'Jumlah' => '1', 'Total' => '100000.00'],
            ['UuidProduk' => $gula->Uuid, 'Jumlah' => '3', 'Total' => '40000.00'],
        ]]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$shift, $keluar]))->toBe([['Diterima', null], ['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $mutasi = MutasiKas::query()->where('Uuid', $keluar['Uuid'])->sole();
        $grn = PenerimaanBarang::query()->sole();

        expect($mutasi->PerluTinjauan)->toBeFalse()
            ->and($grn->BelanjaStok)->toBeTrue()
            ->and($grn->Catatan)->toContain('di kasir saat mengambil uang laci')
            ->and(PenerimaanBarangDetail::query()->where('IdPenerimaanBarang', $grn->Id)->pluck('Subtotal')->map(fn ($n): string => (string) $n)->sort()->values()->all())->toBe(['40000.00', '100000.00'])
            // Sisa 10.000 masih uang laci yang barangnya belum dicatat (bisa dikembalikan ke laci).
            ->and(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('10000.00')
            ->and(BantuanPembelian::SaldoPeran($k['Tenant']->Id, PeranAkun::PersediaanBarangDagang))->toBe('140000.00')
            ->and(BantuanPembelian::PeriksaInvarian($k['Tenant']->Id))->toBe([]);

        // Kiriman ulang item yang sama dari kasir: duplikat, belanja tidak tercatat dua kali.
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Duplikat', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(1);
    });

    it('total barang melebihi uang keluar, atau barang pada kategori biasa: kas tetap diterima, barang jadi tinjauan', function (): void {
        $k = BantuanKasir::Siapkan($this);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        app(SiapkanKategoriBiayaBawaan::class)->Jalankan();
        $laci = KategoriKas::query()->where('Nama', SiapkanKategoriBiayaBawaan::KATEGORI_BELANJA_LACI)->sole();
        $listrik = KategoriKas::query()->where('Nama', 'Listrik')->sole();
        $kopi = BantuanKatalog::BuatProduk(['Nama' => 'Kopi Robusta Lampung 1 kg']);
        $shift = BantuanKasir::ItemBukaShift($k['Kasir']);
        $berlebih = BantuanKasir::ItemMutasiKas($shift['Uuid'], $k['Kasir'], 'Keluar', '50000.00', $laci, ['Barang' => [['UuidProduk' => $kopi->Uuid, 'Jumlah' => '1', 'Total' => '80000.00']]]);
        $salahKategori = BantuanKasir::ItemMutasiKas($shift['Uuid'], $k['Kasir'], 'Keluar', '25000.00', $listrik, ['Barang' => [['UuidProduk' => $kopi->Uuid, 'Jumlah' => '1', 'Total' => '25000.00']]]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$shift, $berlebih, $salahKategori]))->toBe([['Diterima', null], ['Diterima', null], ['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $mutasi = MutasiKas::query()->get()->keyBy('Uuid');

        expect($mutasi[$berlebih['Uuid']]->PerluTinjauan)->toBeTrue()
            ->and($mutasi[$berlebih['Uuid']]->AlasanTinjauan)->toContain('BelanjaStokBelumDicatat: Total barang Rp 80.000 melebihi uang laci yang keluar Rp 50.000.')
            ->and($mutasi[$salahKategori['Uuid']]->AlasanTinjauan)->toContain('BelanjaStokBelumDicatat: barang hanya dicatat pada kas keluar belanja stok dari uang laci')
            ->and(PenerimaanBarang::query()->count())->toBe(0)
            // Uang laci 50.000 tetap menunggu dicatat lewat Belanja stok (Kotak Tindakan).
            ->and(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('50000.00');
    });

    it('D-397: satu barang ditolak server (1,5 kg x 15 butir = 22,5 butir), barang lain di nota yang sama tetap tercatat', function (): void {
        $k = BantuanKasir::Siapkan($this);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        app(SiapkanKategoriBiayaBawaan::class)->Jalankan();
        $laci = KategoriKas::query()->where('Nama', SiapkanKategoriBiayaBawaan::KATEGORI_BELANJA_LACI)->sole();
        $butir = BantuanKatalog::BuatSatuan('Butir', 'btr');
        $kg = BantuanKatalog::BuatSatuan('Kilogram', 'kg', true);
        $telur = BantuanKatalog::BuatProduk(['Nama' => 'Telur Ayam Negeri'], null, $butir);
        $telurKg = ProdukSatuan::query()->create(['IdProduk' => $telur->Id, 'IdSatuan' => $kg->Id, 'KonversiKeDasar' => '15', 'DefaultJual' => false, 'DefaultBeli' => false]);
        $esBatu = BantuanKatalog::BuatProduk(['Nama' => 'Es Batu Kristal 5 kg']);
        $shift = BantuanKasir::ItemBukaShift($k['Kasir']);
        $keluar = BantuanKasir::ItemMutasiKas($shift['Uuid'], $k['Kasir'], 'Keluar', '70000.00', $laci, ['Barang' => [
            ['UuidProduk' => $telur->Uuid, 'UuidProdukSatuan' => $telurKg->Uuid, 'Jumlah' => '1.5', 'Total' => '30000.00'],
            ['UuidProduk' => $esBatu->Uuid, 'Jumlah' => '3', 'Total' => '40000.00'],
        ]]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$shift, $keluar]))->toBe([['Diterima', null], ['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $mutasi = MutasiKas::query()->where('Uuid', $keluar['Uuid'])->sole();

        expect($mutasi->PerluTinjauan)->toBeTrue()
            ->and($mutasi->AlasanTinjauan)->toContain('BelanjaStokBelumDicatat: 1 dari 2 barang belum tercatat (Barang ke-1: Jumlah Telur Ayam Negeri harus bilangan bulat')
            ->and(PenerimaanBarang::query()->count())->toBe(1)
            ->and(PenerimaanBarangDetail::query()->where('IdProduk', $esBatu->Id)->count())->toBe(1)
            ->and(PenerimaanBarangDetail::query()->where('IdProduk', $telur->Id)->count())->toBe(0)
            // Hanya uang telur (30.000) yang masih menunggu dicatat di Belanja stok.
            ->and(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('30000.00')
            ->and(BantuanPembelian::PeriksaInvarian($k['Tenant']->Id))->toBe([]);

        // Kiriman ulang: duplikat, belanja es batu tidak tercatat dua kali.
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Duplikat', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(1);
    });
});
