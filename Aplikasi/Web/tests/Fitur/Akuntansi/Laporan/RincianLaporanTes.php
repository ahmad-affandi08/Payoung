<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Aksi\SimpanTransaksiKasBank;
use App\Domain\Akuntansi\Data\DataTransaksiKasBank;
use App\Domain\Akuntansi\Enum\JenisTransaksiKasBank;
use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * Rincian angka laporan keuangan (D-427): transaksi di balik satu baris laba rugi, neraca, dan arus kas. Total rincian
 * harus sama dengan angka di laporannya, karena keduanya dibaca dari jurnal yang sama.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

function CatatRincian(string $jenis, string $tanggal, string $kodeSumber, string $kodeTujuan, string $jumlah, string $keterangan): void
{
    app(SimpanTransaksiKasBank::class)->Jalankan(new DataTransaksiKasBank(
        JenisTransaksiKasBank::from($jenis),
        CarbonImmutable::parse($tanggal),
        null,
        (string) Akun::query()->where('Kode', $kodeSumber)->value('Uuid'),
        (string) Akun::query()->where('Kode', $kodeTujuan)->value('Uuid'),
        Uang::Dari($jumlah),
        $keterangan,
        null,
        null,
    ));
}

describe('rincian angka laporan keuangan', function (): void {
    it('akun: daftar transaksi dan totalnya sama dengan angka baris laba rugi', function (): void {
        $a = BantuanPersediaan::SiapkanTenant('Toko Rincian Laba Rugi');
        CatatRincian('Penerimaan', '2026-09-01', '3-1000', '1-1100', '1000000.00', 'Modal awal');
        CatatRincian('Pengeluaran', '2026-09-05', '1-1100', '6-2000', '200000.00', 'Token listrik');
        CatatRincian('Pengeluaran', '2026-09-10', '1-1100', '6-2000', '1750.00', 'Biaya admin');
        CatatRincian('Pengeluaran', '2026-10-02', '1-1100', '6-2000', '9999.00', 'Di luar periode');
        $uuid = (string) Akun::query()->where('Kode', '6-2000')->value('Uuid');
        $masuk = BantuanPersediaan::MasukSebagai($this, $a['Tenant']->Id, PeranTenantBawaan::Akuntan);

        $masuk->getJson("/kelola/akuntansi/laporan/rincian?akun={$uuid}&dari=2026-09-01&sampai=2026-09-30")->assertOk()
            ->assertJsonPath('Total', '201750.00')
            ->assertJsonPath('Jumlah', 2)
            ->assertJsonPath('Terpotong', false)
            ->assertJsonPath('Baris.0.Tanggal', '2026-09-05')
            ->assertJsonPath('Baris.0.Jumlah', '200000.00')
            ->assertJsonPath('Baris.1.Keterangan', 'Biaya admin');

        $masuk->get('/kelola/akuntansi/laporan/laba-rugi?dari=2026-09-01&sampai=2026-09-30')->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Laporan.Baris', fn ($baris): bool => collect($baris)->firstWhere('Id', "Akun|{$uuid}")['Nilai'] === '201750.00'));
    });

    it('arus kas: baris akun lawan dan baris sumber dirinci, totalnya cocok dengan laporan', function (): void {
        $a = BantuanPersediaan::SiapkanTenant('Toko Rincian Arus Kas');
        CatatRincian('Penerimaan', '2026-09-01', '3-1000', '1-1100', '1000000.00', 'Modal awal');
        CatatRincian('Pengeluaran', '2026-09-05', '1-1100', '6-2000', '15000.00', 'Bayar listrik');
        $uuidBeban = (string) Akun::query()->where('Kode', '6-2000')->value('Uuid');
        $masuk = BantuanPersediaan::MasukSebagai($this, $a['Tenant']->Id, PeranTenantBawaan::Akuntan);

        $rincian = $masuk->getJson('/kelola/akuntansi/laporan/rincian?arus='.urlencode("Akun|{$uuidBeban}").'&dari=2026-09-01&sampai=2026-09-30')->assertOk()
            ->assertJsonPath('Total', '-15000.00')
            ->assertJsonPath('Jumlah', 1);
        // Jalur arus kas memakai keterangan jurnal lengkap (nomor dokumen + keterangan).
        expect($rincian->json('Baris.0.Keterangan'))->toEndWith('Bayar listrik');

        $masuk->get('/kelola/akuntansi/laporan/arus-kas?dari=2026-09-01&sampai=2026-09-30')->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Laporan.Baris', fn ($baris): bool => collect($baris)->firstWhere('Id', "Akun|{$uuidBeban}")['Nilai'] === '-15000.00'));
    });

    it('menolak akun atau baris yang tidak dikenal, melarang peran tanpa izin laporan, dan tidak membuka data tenant lain', function (): void {
        $a = BantuanPersediaan::SiapkanTenant('Toko Rincian Aman A');
        CatatRincian('Pengeluaran', '2026-09-05', '1-1100', '6-2000', '15000.00', 'Rahasia tenant A');
        $uuidA = (string) Akun::query()->where('Kode', '6-2000')->value('Uuid');
        $masuk = BantuanPersediaan::MasukSebagai($this, $a['Tenant']->Id, PeranTenantBawaan::Akuntan);

        $masuk->getJson('/kelola/akuntansi/laporan/rincian?akun=01TIDAKADA&dari=2026-09-01&sampai=2026-09-30')->assertNotFound();
        $masuk->getJson('/kelola/akuntansi/laporan/rincian?arus=Subtotal%7COperasi&dari=2026-09-01&sampai=2026-09-30')->assertNotFound();
        $masuk->getJson('/kelola/akuntansi/laporan/rincian?dari=2026-09-01&sampai=2026-09-30')->assertNotFound();

        BantuanPersediaan::MasukSebagai($this, $a['Tenant']->Id, PeranTenantBawaan::Kasir)
            ->getJson("/kelola/akuntansi/laporan/rincian?akun={$uuidA}")->assertForbidden();

        $b = BantuanPersediaan::SiapkanTenant('Toko Rincian Aman B');
        BantuanPersediaan::MasukSebagai($this, $b['Tenant']->Id, PeranTenantBawaan::Akuntan)
            ->getJson("/kelola/akuntansi/laporan/rincian?akun={$uuidA}&dari=2026-09-01&sampai=2026-09-30")->assertNotFound();
    });
});
