<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Enum\PeranAkun;
use App\Domain\Akuntansi\Kueri\SaldoUangLaci;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Kasir\Aksi\SiapkanKategoriBiayaBawaan;
use App\Domain\Kasir\Model\KategoriKas;
use App\Domain\Kasir\Model\MutasiKas;
use App\Domain\Organisasi\Model\Gudang;
use App\Domain\Pembelian\Aksi\SimpanPembayaranHutang;
use App\Domain\Pembelian\Data\DataPembayaranHutang;
use App\Domain\Pembelian\Enum\StatusFakturPembelian;
use App\Domain\Pembelian\Model\FakturPembelian;
use App\Domain\Pembelian\Model\PembayaranHutang;
use Tests\Pendukung\Kasir\BantuanKasir;
use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Pembelian\BantuanPembelian;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;
use Tests\TestCase;

/*
 * D-422: penagih pemasok datang dan dibayar dari uang laci. Kasir mencatat kas keluar "Bayar hutang pemasok dari uang
 * laci" + memilih pemasok. Server melunasi faktur terbuka pemasok itu (paling lama dulu) dengan sumber akun penampung
 * uang laci: laci berkurang sekali, hutang berkurang sekali, tidak ada beban atau kas yang dobel.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

/**
 * Tenant dengan kasir, shift terbuka, kategori laci bawaan, dan satu faktur belum dibayar sebesar `$harga` di outlet kasir.
 *
 * @return array<string, mixed>
 */
function SiapkanHutangLaci(TestCase $tes, string $harga = '150000'): array
{
    $k = BantuanKasir::Siapkan($tes);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    app(SiapkanKategoriBiayaBawaan::class)->Jalankan();
    $gudang = Gudang::query()->where('IdOutlet', $k['Outlet']->Id)->orderBy('Id')->firstOrFail();
    $pemasok = BantuanPembelian::BuatPemasok('PT Sumber Pangan Nusantara', false, 7, $k['Pemilik']->Id);
    $produk = BantuanKatalog::BuatProduk(['Nama' => 'Gula Pasir Kristal Putih 1 kg']);
    $grn = BantuanPembelian::TerimaTanpaPo($pemasok, $gudang, [[$produk, '1', $harga]], $k['Pemilik']->Id);
    $faktur = BantuanPembelian::Fakturkan($pemasok, [$grn], $k['Pemilik']->Id);
    $shift = BantuanKasir::ItemBukaShift($k['Kasir']);
    expect(BantuanKasir::KirimRingkas($tes, $k['Token'], [$shift]))->toBe([['Diterima', null]]);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    return $k + [
        'Pemasok' => $pemasok,
        'Faktur' => $faktur,
        'Shift' => $shift,
        'Kategori' => KategoriKas::query()->where('Nama', SiapkanKategoriBiayaBawaan::KATEGORI_BAYAR_HUTANG_LACI)->sole(),
    ];
}

describe('D-422 bayar hutang pemasok dari kas keluar kasir', function (): void {
    it('melunasi sebagian faktur: laci berkurang, hutang berkurang, jurnal seimbang, kirim ulang tidak dobel', function (): void {
        $k = SiapkanHutangLaci($this);
        $sebelum = $k['Faktur']->AmbilSisa();
        $keluar = BantuanKasir::ItemMutasiKas($k['Shift']['Uuid'], $k['Kasir'], 'Keluar', '100000.00', $k['Kategori'], ['UuidPemasokHutang' => $k['Pemasok']->Uuid]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect(MutasiKas::query()->where('Uuid', $keluar['Uuid'])->sole()->PerluTinjauan)->toBeFalse()
            ->and($k['Faktur']->fresh()->AmbilSisa()->KeString())->toBe($sebelum->Kurangi(Uang::Dari('100000'))->KeString())
            ->and(PembayaranHutang::query()->count())->toBe(1)
            // Uang laci yang dicatat keluar seluruhnya sudah dipakai melunasi hutang, tidak ada sisa di penampung.
            ->and(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('0.00')
            ->and(BantuanPembelian::PeriksaInvarian($k['Tenant']->Id))->toBe([]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Duplikat', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PembayaranHutang::query()->count())->toBe(1);
    });

    it('jumlah melebihi hutang pemasok: kas keluar tetap diterima, hutang tidak berubah, jadi tinjauan', function (): void {
        $k = SiapkanHutangLaci($this, '100000');
        $sebelum = $k['Faktur']->AmbilSisa()->KeString();
        $keluar = BantuanKasir::ItemMutasiKas($k['Shift']['Uuid'], $k['Kasir'], 'Keluar', '150000.00', $k['Kategori'], ['UuidPemasokHutang' => $k['Pemasok']->Uuid]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $mutasi = MutasiKas::query()->where('Uuid', $keluar['Uuid'])->sole();

        expect($mutasi->PerluTinjauan)->toBeTrue()
            ->and($mutasi->AlasanTinjauan)->toContain('HutangBelumDicatat')
            ->and($k['Faktur']->fresh()->AmbilSisa()->KeString())->toBe($sebelum)
            ->and(PembayaranHutang::query()->count())->toBe(0)
            // Uangnya memang sudah keluar dari laci, tetap tercatat di penampung sampai dirapikan di back-office.
            ->and(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('150000.00');
    });

    it('pemasok pada kategori biasa bukan bayar hutang: ditandai tinjauan, hutang tidak dilunasi', function (): void {
        $k = SiapkanHutangLaci($this);
        $sebelum = $k['Faktur']->AmbilSisa()->KeString();
        $keluar = BantuanKasir::ItemMutasiKas($k['Shift']['Uuid'], $k['Kasir'], 'Keluar', '50000.00', $k['KategoriKeluar'], ['UuidPemasokHutang' => $k['Pemasok']->Uuid]);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect(MutasiKas::query()->where('Uuid', $keluar['Uuid'])->sole()->AlasanTinjauan)->toContain('HutangBelumDicatat')
            ->and($k['Faktur']->fresh()->AmbilSisa()->KeString())->toBe($sebelum);
    });

    it('daftar pemasok berhutang untuk kasir: hanya yang masih punya sisa di outlet perangkat', function (): void {
        $k = SiapkanHutangLaci($this);

        $respons = $this->withToken($k['Token'])->getJson('/api/pos/v1/hutang-pemasok')->assertOk();

        expect($respons->json('Pemasok'))->toHaveCount(1)
            ->and($respons->json('Pemasok.0.Uuid'))->toBe($k['Pemasok']->Uuid)
            ->and($respons->json('Pemasok.0.SisaHutang'))->toBe($k['Faktur']->AmbilSisa()->KeString());
    });

    it('bayar dari uang laci di back-office ditolak bila uang laci yang dicatat tidak cukup', function (): void {
        $k = SiapkanHutangLaci($this);

        $coba = fn () => app(SimpanPembayaranHutang::class)->Jalankan(new DataPembayaranHutang(
            $k['Pemasok']->Uuid,
            '',
            BantuanPembelian::Hari(),
            [$k['Faktur']->Uuid => Uang::Dari('50000')],
            null,
            null,
            $k['Pemilik']->Id,
            dariUangLaci: true,
        ));

        expect($coba)->toThrow(PelanggaranAturanBisnis::class);
        expect(FakturPembelian::query()->whereKey($k['Faktur']->Id)->sole()->AmbilSisa()->KeString())->toBe($k['Faktur']->AmbilSisa()->KeString())
            ->and(BantuanPembelian::SaldoPeran($k['Tenant']->Id, PeranAkun::HutangUsaha))->toBe(BantuanPembelian::SaldoPeran($k['Tenant']->Id, PeranAkun::HutangUsaha));
    });

    it('merapikan kas keluar yang tertahan: Bayar hutang di back-office dengan sumber Uang laci kasir, laci berkurang sisanya', function (): void {
        $k = SiapkanHutangLaci($this, '100000');
        $keluar = BantuanKasir::ItemMutasiKas($k['Shift']['Uuid'], $k['Kasir'], 'Keluar', '150000.00', $k['Kategori'], ['UuidPemasokHutang' => $k['Pemasok']->Uuid]);
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$keluar]))->toBe([['Diterima', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('150000.00');

        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id);
        $this->post('/kelola/pembelian/pembayaran', [
            'UuidPemasok' => $k['Pemasok']->Uuid, 'CaraBayar' => 'UangLaci', 'Tanggal' => BantuanPembelian::Hari()->format('Y-m-d'),
            'Alokasi' => [['UuidFaktur' => $k['Faktur']->Uuid, 'Jumlah' => '100000']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect(FakturPembelian::query()->whereKey($k['Faktur']->Id)->sole()->Status)->toBe(StatusFakturPembelian::Lunas)
            ->and(app(SaldoUangLaci::class)->Outlet($k['Outlet']->Id)->KeString())->toBe('50000.00')
            ->and(BantuanPembelian::PeriksaInvarian($k['Tenant']->Id))->toBe([]);
    });

    it('Uang laci kasir ditolak di back-office bila kasir belum mencatat uang keluar untuk hutang itu', function (): void {
        $k = SiapkanHutangLaci($this, '100000');

        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id);
        $this->post('/kelola/pembelian/pembayaran', [
            'UuidPemasok' => $k['Pemasok']->Uuid, 'CaraBayar' => 'UangLaci', 'Tanggal' => BantuanPembelian::Hari()->format('Y-m-d'),
            'Alokasi' => [['UuidFaktur' => $k['Faktur']->Uuid, 'Jumlah' => '100000']],
        ])->assertSessionHasErrors('UuidAkun');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect(PembayaranHutang::query()->count())->toBe(0)
            ->and(FakturPembelian::query()->whereKey($k['Faktur']->Id)->sole()->Status)->toBe(StatusFakturPembelian::BelumDibayar);
    });
});
