<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Tests\Pendukung\Laporan\BantuanLaporan;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar akuntansi (kas & bank, bagan akun, giro, aset tetap, QRIS tanpa penjualan, transaksi berulang,
 * mutasi rekening koran). Kop seragam D-43 dan kueri daftar sama dengan layar, jadi yang diuji: rutenya ada, CSV dan
 * Excel bisa diunduh walau belum ada data, kolomnya benar, baris sungguhan tampil, dan Kasir (tanpa
 * `laporan.keuangan.lihat`) ditolak.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 05:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 05:00:00', 'UTC'));
});

/** @return array<string, array{0: string, 1: string}> alamat ekspor => [judul kop, salah satu judul kolom] */
function DaftarEksporAkuntansi(): array
{
    return [
        '/kelola/akuntansi/kas-bank/ekspor' => ['Daftar Transaksi Kas dan Bank', 'Akun sumber'],
        '/kelola/akuntansi/akun/ekspor' => ['Bagan Akun', 'Saldo normal'],
        '/kelola/akuntansi/giro/ekspor' => ['Daftar Giro dan Cek Mundur', 'Nomor dokumen asal'],
        '/kelola/akuntansi/aset-tetap/ekspor' => ['Daftar Aset Tetap', 'Akumulasi penyusutan'],
        '/kelola/akuntansi/qris-tanpa-penjualan/ekspor' => ['Daftar Uang QRIS Tanpa Penjualan', 'Nomor QRIS'],
        '/kelola/akuntansi/kas-bank/berulang/ekspor' => ['Daftar Transaksi Kas dan Bank Berulang', 'Sudah dicatat'],
    ];
}

it('ekspor daftar akuntansi: CSV berkolom benar dan Excel bisa diunduh, tanpa data pun tetap berheader', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id);

    foreach (DaftarEksporAkuntansi() as $alamat => [$judul, $kolom]) {
        expect($this->get("{$alamat}?format=csv")->assertOk()->streamedContent())->toContain($kolom);

        $xlsx = $this->get("{$alamat}?format=xlsx")->assertOk();
        expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');
    }
});

it('Kasir tidak boleh mengunduh ekspor daftar akuntansi', function (): void {
    $d = BantuanLaporan::SiapkanDataPenjualan($this);
    BantuanPersediaan::MasukSebagai($this, $d['Tenant']->Id, PeranTenantBawaan::Kasir);

    foreach (array_keys(DaftarEksporAkuntansi()) as $alamat) {
        $this->get($alamat)->assertForbidden();
    }
});

it('ekspor kas & bank, bagan akun, dan mutasi rekening koran memuat baris sungguhan', function (): void {
    $t = BantuanPersediaan::SiapkanTenant();
    BantuanOrganisasi::AturKonteks($t['Tenant']->Id);
    $bank = Akun::query()->where('KasBank', true)->orderBy('Kode')->firstOrFail();
    $kas = Akun::query()->where('KasBank', true)->where('Id', '!=', $bank->Id)->orderBy('Kode')->firstOrFail();
    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id, PeranTenantBawaan::Pemilik);

    $this->post('/kelola/akuntansi/kas-bank', [
        'Jenis' => 'Transfer', 'Tanggal' => '2026-10-05', 'Jumlah' => '2500000', 'Keterangan' => 'Setoran modal warung Pak Slamet',
        'UuidAkunSumber' => $kas->Uuid, 'UuidAkunTujuan' => $bank->Uuid,
    ])->assertSessionHasNoErrors();

    $kasBank = $this->get('/kelola/akuntansi/kas-bank/ekspor?format=csv')->assertOk()->streamedContent();
    expect($kasBank)->toContain('Setoran modal warung Pak Slamet')->and($kasBank)->toContain('2500000');
    expect($this->get('/kelola/akuntansi/kas-bank/ekspor?format=csv&cari=tidak-ada-keterangan-ini')->assertOk()->streamedContent())->not->toContain('Setoran modal warung Pak Slamet');

    $akun = $this->get('/kelola/akuntansi/akun/ekspor?format=csv')->assertOk()->streamedContent();
    expect($akun)->toContain($bank->Kode)->and($akun)->toContain($bank->Nama);
    expect($this->get("/kelola/akuntansi/akun/ekspor?format=csv&cari={$kas->Kode}")->assertOk()->streamedContent())->not->toContain($bank->Nama);

    $koran = UploadedFile::fake()->createWithContent('mutasi-uji.csv', implode("\n", [
        'Tanggal Transaksi,Keterangan,Debit,Kredit,Saldo',
        '05/10/2026,SETORAN TUNAI WARUNG,,"2,500,000.00","12,500,000.00"',
    ]));
    $this->post("/kelola/akuntansi/rekonsiliasi/{$bank->Uuid}/impor", ['Berkas' => $koran])->assertSessionHasNoErrors();

    $mutasi = $this->get("/kelola/akuntansi/rekonsiliasi/{$bank->Uuid}/ekspor?format=csv")->assertOk()->streamedContent();
    expect($mutasi)->toContain('Keterangan bank')->and($mutasi)->toContain('SETORAN TUNAI WARUNG')->and($mutasi)->toContain('2500000');

    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id, PeranTenantBawaan::Kasir);
    $this->get("/kelola/akuntansi/rekonsiliasi/{$bank->Uuid}/ekspor")->assertForbidden();
});
