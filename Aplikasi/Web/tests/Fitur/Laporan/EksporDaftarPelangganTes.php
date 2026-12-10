<?php

declare(strict_types=1);

use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Pelanggan\Enum\StatusGiftCard;
use App\Domain\Pelanggan\Model\GiftCard;
use App\Domain\Pengelola\TimInternal\Enum\PeranPengelolaBawaan;
use App\Domain\Tenant\Enum\JenisOverride;
use App\Domain\Tenant\Layanan\PemeriksaFiturTenant;
use App\Domain\Tenant\Model\OverrideTenant;
use Carbon\CarbonImmutable;
use Tests\Pendukung\Laporan\BantuanLaporan;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Pengelola\BantuanPengelola;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar pelanggan, piutang, dan pre-order (deposit, gift card, saldo sesi, pelunasan, hapus-buku,
 * pre-order, kampanye). Memakai kop seragam D-43 dan kueri daftar yang sama dengan layar, jadi yang diuji di sini:
 * rutenya ada, bisa diunduh sebagai CSV dan Excel walau belum ada data, kolomnya benar, kode gift card tetap
 * disamarkan, dan Kasir (tanpa izin pelanggan/laporan penjualan) ditolak.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-01 05:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 05:00:00', 'UTC'));
});

/** @return array<string, array{0: string, 1: string}> alamat ekspor => [judul kop, salah satu judul kolom] */
function DaftarEksporPelanggan(): array
{
    return [
        '/kelola/pelanggan/isi-deposit/ekspor' => ['Daftar Isi Deposit', 'Metode'],
        '/kelola/pelanggan/gift-card/ekspor' => ['Daftar Gift Card', 'Nilai awal'],
        '/kelola/pelanggan/saldo-sesi/ekspor' => ['Daftar Saldo Paket Sesi', 'Sisa sesi'],
        '/kelola/piutang/pelunasan/ekspor' => ['Daftar Pelunasan Piutang', 'Pelanggan'],
        '/kelola/piutang/hapus-buku/ekspor' => ['Daftar Hapus-Buku Piutang', 'Alasan'],
        '/kelola/pre-order/ekspor' => ['Daftar Pre-order', 'Tanggal ambil'],
        '/kelola/pelanggan/kampanye/ekspor' => ['Daftar Kampanye Pesan', 'Terkirim'],
    ];
}

/** Pemilik masuk di tenant dengan fitur WhatsApp aktif (rute kampanye hilang tanpanya). */
function MasukUntukEksporPelanggan(object $tes, ?PeranTenantBawaan $peran = null): array
{
    config(['integrasi.Whatsapp' => ['Penyedia' => 'Fonnte', 'Pengaturan' => [], 'Kredensial' => ['Token' => 'rahasia-uji']]]);
    $d = BantuanLaporan::SiapkanDataPenjualan($tes);
    OverrideTenant::query()->create([
        'IdTenant' => $d['Tenant']->Id,
        'Jenis' => JenisOverride::Fitur,
        'Kunci' => PemeriksaFiturTenant::KUNCI_WHATSAPP,
        'BerakhirPada' => now()->addDays(90),
        'Alasan' => 'Uji ekspor kampanye pesan',
        'DibuatOleh' => BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::SuperAdmin)->Id,
    ]);
    BantuanOrganisasi::AturKonteks($d['Tenant']->Id);
    BantuanPersediaan::MasukSebagai($tes, $d['Tenant']->Id, $peran ?? PeranTenantBawaan::Pemilik);

    return $d;
}

it('ekspor daftar pelanggan dan piutang: CSV berkolom benar dan Excel diunduh, tanpa data pun tetap berheader', function (): void {
    MasukUntukEksporPelanggan($this);

    foreach (DaftarEksporPelanggan() as $alamat => [$judul, $kolom]) {
        expect($this->get("{$alamat}?format=csv")->assertOk()->streamedContent())->toContain($kolom);

        $xlsx = $this->get("{$alamat}?format=xlsx")->assertOk();
        expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');
    }
});

it('ekspor gift card memuat baris sungguhan dengan kode tetap disamarkan, tidak pernah kode lengkap', function (): void {
    MasukUntukEksporPelanggan($this);
    $kartu = GiftCard::query()->create([
        'Kode' => 'ABCD-EFGH-JKMN',
        'NilaiAwal' => '150000.00',
        'Saldo' => '150000.00',
        'Status' => StatusGiftCard::Aktif,
        'NamaPemegang' => 'Bu Ratna Wulandari',
        'DiterbitkanPada' => now(),
    ]);

    $csv = $this->get('/kelola/pelanggan/gift-card/ekspor?format=csv')->assertOk()->streamedContent();

    expect($csv)->toContain('Bu Ratna Wulandari')
        ->and($csv)->toContain('GC-••••-••••-JKMN')
        ->and($csv)->toContain('150000')
        ->and($csv)->not->toContain($kartu->Kode);
});

it('Kasir tidak boleh mengunduh ekspor daftar pelanggan, piutang, dan pre-order', function (): void {
    MasukUntukEksporPelanggan($this, PeranTenantBawaan::Kasir);

    foreach (array_keys(DaftarEksporPelanggan()) as $alamat) {
        $this->get($alamat)->assertForbidden();
    }
});
