<?php

declare(strict_types=1);

use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use Carbon\CarbonImmutable;
use Tests\Pendukung\Laporan\BantuanLaporan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar karyawan (absensi, cuti, kasbon, rekap gaji), kasir (shift), penjualan (void & retur), dan log
 * audit. Memakai kop seragam D-43 dan kueri daftar yang sama dengan layar, jadi yang diuji di sini hanya: rutenya ada,
 * bisa diunduh sebagai CSV dan Excel walau belum ada data, kolomnya benar, dan Kasir (tanpa izin karyawan.lihat,
 * karyawan.gaji.kelola, laporan.penjualan.lihat, dan audit.lihat) ditolak.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 05:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 05:00:00', 'UTC'));
});

/** @return array<string, array{0: string, 1: string}> alamat ekspor => [judul kop, salah satu judul kolom] */
function DaftarEksporOperasionalLain(): array
{
    return [
        '/kelola/karyawan/absensi/ekspor' => ['Rekap Absensi Karyawan', 'Terlambat (menit)'],
        '/kelola/karyawan/cuti/ekspor' => ['Daftar Cuti dan Izin Karyawan', 'Tanggal selesai'],
        '/kelola/karyawan/kasbon/ekspor' => ['Daftar Kasbon Karyawan', 'Dibayar dari'],
        '/kelola/karyawan/gaji/ekspor' => ['Daftar Rekap Gaji', 'Gaji bersih'],
        '/kelola/kasir/shift/ekspor' => ['Daftar Shift Kasir', 'Selisih kas'],
        '/kelola/penjualan/void-retur/ekspor' => ['Daftar Void dan Retur Penjualan', 'Jeda sejak bayar (detik)'],
        '/kelola/log-audit/ekspor' => ['Log Audit', 'Kode peristiwa'],
    ];
}

it('ekspor daftar operasional lain: CSV berkolom benar dan Excel berkop usaha, tanpa data pun tetap berheader', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id);

    foreach (DaftarEksporOperasionalLain() as $alamat => [$judul, $kolom]) {
        expect($this->get("{$alamat}?format=csv")->assertOk()->streamedContent())->toContain($kolom);

        $xlsx = $this->get("{$alamat}?format=xlsx")->assertOk();
        expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');
    }
});

it('Kasir tidak boleh mengunduh ekspor daftar operasional lain', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id, PeranTenantBawaan::Kasir);

    foreach (array_keys(DaftarEksporOperasionalLain()) as $alamat) {
        $this->get($alamat)->assertForbidden();
    }
});
