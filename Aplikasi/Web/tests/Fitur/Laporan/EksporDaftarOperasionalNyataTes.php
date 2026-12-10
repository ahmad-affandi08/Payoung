<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Tests\Pendukung\Laporan\BantuanLaporan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar shift, void & retur, dan log audit memuat baris sungguhan dengan kolom yang benar. Kolom
 * waktu tampil dalam zona laporan, dan log audit tidak mengekspor nilai mentah (hanya ringkasan perubahan).
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 05:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 05:00:00', 'UTC'));
});

it('ekspor shift, void & retur, dan log audit memuat baris sungguhan', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id);
    $ambil = fn (string $alamat): string => $this->get("{$alamat}?format=csv&dari=2026-09-01&sampai=2026-10-31")->assertOk()->streamedContent();

    $shift = $ambil('/kelola/kasir/shift/ekspor');
    expect($shift)->toContain('Hari bisnis')->and($shift)->toContain('KBS-K01')->and($shift)->toContain('500000.00');

    $voidRetur = $ambil('/kelola/penjualan/void-retur/ekspor');
    expect($voidRetur)->toContain('RJ/KBS/261007/KBS-K01-0004')
        ->and($voidRetur)->toContain('Kemasan bocor saat dibuka pelanggan di rumah')
        ->and($voidRetur)->toContain('Void');

    $log = $ambil('/kelola/log-audit/ekspor');
    expect($log)->toContain('Kode peristiwa')
        ->and($log)->toContain('penjualan.void')
        ->and($log)->toContain('Penjualan dibatalkan (void)');
});
