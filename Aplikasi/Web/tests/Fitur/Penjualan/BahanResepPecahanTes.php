<?php

declare(strict_types=1);

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Katalog\Model\Produk;
use App\Domain\Katalog\Model\Satuan;
use App\Domain\Katalog\Resep\Model\Resep;
use App\Domain\Penjualan\Enum\KodeAlasanTinjauan;
use App\Domain\Penjualan\Model\Penjualan;
use App\Domain\Persediaan\Model\BahanTerbuang;
use App\Domain\Persediaan\Model\SaldoStok;
use Carbon\CarbonImmutable;
use Tests\Pendukung\Kasir\BantuanKasir;
use Tests\Pendukung\Katalog\BantuanKomposisi;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Persediaan\PemeriksaInvarian;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-456 bahan resep bersatuan utuh (pcs) yang terpakai pecahan: ditolak saat resep disimpan, dan resep lama yang
 * terlanjur ada tidak menolak penjualan yang sudah terjadi di kasir.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

/**
 * Lemonade: ½ lemon + 10 ml sirup. Satuan lemon dijadikan utuh setelah resep tersimpan, seperti resep lama.
 *
 * @return array{0: array<string, mixed>, 1: Produk, 2: Produk, 3: Produk}
 */
function SiapkanResepSetengahLemon(mixed $uji): array
{
    $k = BantuanPenjualan::Siapkan($uji);
    $lemon = BantuanKomposisi::BuatBahan('Lemon Segar', 'bh', 'Buah');
    $sirup = BantuanKomposisi::BuatBahan('Sirup Gula', 'ml', 'Mililiter');
    BantuanPenjualan::IsiStok($k['Gudang'], $lemon, '6', '6000', $k['Pemilik']->Id);
    BantuanPenjualan::IsiStok($k['Gudang'], $sirup, '1000', '50', $k['Pemilik']->Id);
    $menu = BantuanKomposisi::BuatProdukResep('Lemonade Tea');
    BantuanKomposisi::SimpanResep($menu, [[$lemon, '0.5'], [$sirup, '10']]);
    Satuan::query()->whereKey($lemon->IdSatuanDasar)->update(['BolehDesimal' => false]);

    return [$k, $lemon, $sirup, $menu];
}

function SaldoBahanPecahan(Produk $produk): ?string
{
    return SaldoStok::query()->where('IdProduk', $produk->Id)->value('JumlahTersedia');
}

describe('D-456 bahan resep bersatuan utuh yang terpakai pecahan', function (): void {
    it('penjualan menu dengan resep ½ buah tetap diterima: lemon tidak dikurangi, bahan lain dikurangi, ditandai tinjauan', function (): void {
        [$k, $lemon, $sirup, $menu] = SiapkanResepSetengahLemon($this);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [
            BantuanPenjualan::Item($k, ['Baris' => [['Produk' => $menu, 'Jumlah' => '1', 'Harga' => '25000.00']]]),
        ]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $penjualan = Penjualan::query()->sole();
        $alasan = collect(KodeAlasanTinjauan::Urai($penjualan->AlasanTinjauan))->firstWhere('Kode', 'BahanTidakBulat');

        expect($penjualan->PerluTinjauan)->toBeTrue()
            ->and($alasan['Keterangan'] ?? null)->toContain('Lemon Segar')
            ->and($penjualan->TotalHpp)->toBe('500.00')
            ->and(SaldoBahanPecahan($lemon))->toBe('6.0000')
            ->and(SaldoBahanPecahan($sirup))->toBe('990.0000')
            ->and(PemeriksaInvarian::PeriksaSemua($k['Tenant']->Id))->toBe([]);
    });

    it('dua gelas memakai satu lemon utuh: stok lemon dikurangi seperti biasa tanpa tinjauan', function (): void {
        [$k, $lemon, , $menu] = SiapkanResepSetengahLemon($this);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [
            BantuanPenjualan::Item($k, ['Baris' => [['Produk' => $menu, 'Jumlah' => '2', 'Harga' => '25000.00']]]),
        ]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect((string) Penjualan::query()->sole()->AlasanTinjauan)->not->toContain('BahanTidakBulat')
            ->and(SaldoBahanPecahan($lemon))->toBe('5.0000')
            ->and(PemeriksaInvarian::PeriksaSemua($k['Tenant']->Id))->toBe([]);
    });

    it('bahan terbuang dari kasir dengan resep ½ buah tetap diterima dan ditandai tinjauan', function (): void {
        [$k, $lemon, $sirup, $menu] = SiapkanResepSetengahLemon($this);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [[
            'Jenis' => 'BahanTerbuang.Catat',
            'Uuid' => BantuanKasir::Uuid(),
            'Data' => [
                'UuidProduk' => $menu->Uuid,
                'Jumlah' => '1',
                'Alasan' => 'Tumpah',
                'Catatan' => null,
                'UuidPengguna' => $k['Supervisor']->Uuid,
                'DibuatPada' => CarbonImmutable::now()->subMinute()->utc()->toIso8601ZuluString(),
            ],
        ]]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect((string) BahanTerbuang::query()->sole()->AlasanTinjauan)->toContain('BahanTidakBulat')
            ->and(SaldoBahanPecahan($lemon))->toBe('6.0000')
            ->and(SaldoBahanPecahan($sirup))->toBe('990.0000')
            ->and(PemeriksaInvarian::PeriksaSemua($k['Tenant']->Id))->toBe([]);
    });

    it('menyimpan resep: ½ buah per menu ditolak dengan sebab yang jelas, angka bulat per menu diterima', function (): void {
        [, $lemon, , $menu] = SiapkanResepSetengahLemon($this);
        $versiAwal = Resep::query()->where('IdProduk', $menu->Id)->count();

        // Setengah per menu, satu buah untuk dua menu (hasil 2), dan susut yang membuat pemakaian tidak bulat.
        foreach ([[[[$lemon, '0.5']], '1'], [[[$lemon, '1']], '2'], [[[$lemon, '1', null, '20']], '1']] as [$bahan, $hasil]) {
            expect(fn () => BantuanKomposisi::SimpanResep($menu, $bahan, $hasil))
                ->toThrow(PelanggaranAturanBisnis::class, 'Lemon Segar dihitung per bh utuh');
        }

        expect(Resep::query()->where('IdProduk', $menu->Id)->count())->toBe($versiAwal);

        BantuanKomposisi::SimpanResep($menu, [[$lemon, '1']]);
        BantuanKomposisi::SimpanResep($menu, [[$lemon, '2']], '2');

        expect(Resep::query()->where('IdProduk', $menu->Id)->count())->toBe($versiAwal + 2);
    });
});
