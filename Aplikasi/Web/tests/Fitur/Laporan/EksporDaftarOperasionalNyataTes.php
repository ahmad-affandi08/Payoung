<?php

declare(strict_types=1);

use App\Domain\Laporan\Kueri\RincianBukuKeuangan;
use App\Domain\Organisasi\Enum\IzinTenant;
use Carbon\CarbonImmutable;
use Tests\Pendukung\Laporan\BantuanLaporan;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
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
    expect($voidRetur)->toContain('RJ/KBS/261007/')
        ->and($voidRetur)->toContain('Kemasan bocor saat dibuka pelanggan di rumah')
        ->and($voidRetur)->toContain('Void');

    $log = $ambil('/kelola/log-audit/ekspor');
    expect($log)->toContain('Kode peristiwa')
        ->and($log)->toContain('penjualan.void')
        ->and($log)->toContain('Penjualan dibatalkan (void)');
});

/** Nama lembar dan seluruh teks sel buku Excel (D-401), cukup untuk memastikan baris rincian ikut tertulis. */
function BacaTeksBukuRincian(string $isi): array
{
    $path = tempnam(sys_get_temp_dir(), 'bukurinci');
    file_put_contents((string) $path, $isi);
    $zip = new ZipArchive;
    expect($zip->open((string) $path))->toBeTrue();
    $buku = new DOMDocument;
    $buku->loadXML((string) $zip->getFromName('xl/workbook.xml'));
    $nama = [];
    $teks = [];

    foreach ($buku->getElementsByTagName('sheet') as $i => $sheet) {
        $nama[] = $sheet->getAttribute('name');
        $teks[$sheet->getAttribute('name')] = (string) $zip->getFromName('xl/worksheets/sheet'.($i + 1).'.xml');
    }

    $zip->close();
    @unlink((string) $path);

    return ['Nama' => $nama, 'Teks' => $teks];
}

it('D-401 buku Excel: lembar Void dan retur memuat nomor dan alasan, dan tidak ada bila tidak dipilih', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id);
    $dasar = '/kelola/laporan/pemasukan-pengeluaran/buku?dari=2026-10-01&sampai=2026-10-31';

    $polos = BacaTeksBukuRincian($this->get($dasar.'&lembar[]=Kategori')->assertOk()->streamedContent());
    expect($polos['Nama'])->not->toContain('Void dan retur');

    $buku = BacaTeksBukuRincian($this->get($dasar.'&lembar[]=Refund')->assertOk()->streamedContent());
    expect($buku['Nama'])->toContain('Void dan retur')
        ->and($buku['Teks']['Void dan retur'])->toContain('RJ/KBS/261007/')
        ->and($buku['Teks']['Void dan retur'])->toContain('Kemasan bocor saat dibuka pelanggan di rumah')
        ->and($buku['Teks']['Void dan retur'])->toContain('Pelanggan batal membeli, salah input barang');
});

it('D-401 buku Excel: lembar tanpa izin dilewati, bukan menolak seluruh buku', function (): void {
    $siapkan = app(RincianBukuKeuangan::class);
    $semua = ['Penggajian', 'Komisi', 'BahanTerbuang', 'Refund', 'BelanjaPerNota'];
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanOrganisasi::AturKonteks($d['Tenant']->Id);

    expect($siapkan->Siapkan($semua, '2026-10-01', '2026-10-31', null, $d['Tenant']->Id, fn (): bool => false))->toBe([]);

    $hanyaRefund = $siapkan->Siapkan($semua, '2026-10-01', '2026-10-31', null, $d['Tenant']->Id, fn (IzinTenant $izin): bool => $izin === IzinTenant::LaporanPenjualanLihat);
    expect(array_keys($hanyaRefund))->toBe(['Refund']);
});
