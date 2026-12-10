<?php

declare(strict_types=1);

use App\Domain\Tenant\Model\PengumumanPemilik;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Tests\Pendukung\Kasir\BantuanKasir;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Tenant\BantuanAutentikasi;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-391: pemilik mengirim pengumuman dari Aplikasi Owner ke layar kasir semua outlet. Sampai ke kasir lewat
 * `konfigurasi-aplikasi.Pengumuman` (jenis Info, "Dari pemilik"), hilang saat dicabut atau lewat masa tampil, dan
 * terisolasi per tenant.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    Cache::flush();
});

function TokenPemilikPengumumanUji(object $tes, object $pemilik): string
{
    $pemilik->forceFill(['EmailDiverifikasiPada' => now()])->save();

    return (string) $tes->withHeader('X-Versi-Aplikasi', '1.0.0')->postJson('/api/pemilik/v1/masuk', [
        'Email' => $pemilik->Email,
        'KataSandi' => BantuanAutentikasi::KATA_SANDI,
        'NamaPerangkat' => 'Pixel Owner',
    ])->assertOk()->json('Token');
}

it('pengumuman pemilik tampil di konfigurasi kasir, dicabut hilang, dan lewat masa tampil hilang', function (): void {
    $k = BantuanKasir::Siapkan($this);
    $token = TokenPemilikPengumumanUji($this, $k['Pemilik']);
    $pemilik = fn () => $this->flushHeaders()->withToken($token)->withHeaders(['X-Tenant' => $k['Tenant']->Uuid, 'X-Versi-Aplikasi' => '1.0.0']);

    $uuid = (string) $pemilik()->postJson('/api/pemilik/v1/pengumuman-kasir', [
        'Judul' => 'Rapat jam 3',
        'Isi' => 'Semua kasir kumpul di outlet utama setelah tutup shift.',
        'LamaHari' => 2,
    ])->assertCreated()->json('Pengumuman.Uuid');

    $pemilik()->getJson('/api/pemilik/v1/pengumuman-kasir')->assertOk()->assertJsonPath('Pengumuman.0.Judul', 'Rapat jam 3');

    $kasir = $this->flushHeaders()->withToken($k['Token'])->getJson('/api/pos/v1/konfigurasi-aplikasi')->assertOk();
    expect(array_column($kasir->json('Pengumuman'), 'Judul'))->toContain('Rapat jam 3');
    $baris = collect($kasir->json('Pengumuman'))->firstWhere('Uuid', $uuid);
    expect($baris['LabelJenis'])->toBe('Dari pemilik')->and($baris['BolehDitutup'])->toBeTrue();

    $this->travelTo(CarbonImmutable::parse('2026-12-13 03:00:00', 'UTC'));
    $kasir = $this->withToken($k['Token'])->getJson('/api/pos/v1/konfigurasi-aplikasi')->assertOk();
    expect(array_column($kasir->json('Pengumuman'), 'Judul'))->not->toContain('Rapat jam 3');

    $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
    $pemilik()->deleteJson("/api/pemilik/v1/pengumuman-kasir/{$uuid}")->assertOk();
    $pemilik()->deleteJson("/api/pemilik/v1/pengumuman-kasir/{$uuid}")->assertNotFound();
    $kasir = $this->withToken($k['Token'])->getJson('/api/pos/v1/konfigurasi-aplikasi')->assertOk();
    expect(array_column($kasir->json('Pengumuman'), 'Judul'))->not->toContain('Rapat jam 3');
});

it('validasi, batas lima aktif, dan isolasi tenant', function (): void {
    $k = BantuanKasir::Siapkan($this);
    $token = TokenPemilikPengumumanUji($this, $k['Pemilik']);
    $pemilik = fn () => $this->flushHeaders()->withToken($token)->withHeaders(['X-Tenant' => $k['Tenant']->Uuid, 'X-Versi-Aplikasi' => '1.0.0']);

    $pemilik()->postJson('/api/pemilik/v1/pengumuman-kasir', ['Judul' => '', 'Isi' => 'x'])->assertUnprocessable();
    $pemilik()->postJson('/api/pemilik/v1/pengumuman-kasir', ['Judul' => 'a', 'Isi' => str_repeat('x', 501)])->assertUnprocessable();
    $pemilik()->postJson('/api/pemilik/v1/pengumuman-kasir', ['Judul' => 'a', 'Isi' => 'b', 'LamaHari' => 31])->assertUnprocessable();

    foreach (range(1, 5) as $i) {
        $pemilik()->postJson('/api/pemilik/v1/pengumuman-kasir', ['Judul' => "P{$i}", 'Isi' => 'isi'])->assertCreated();
    }
    $pemilik()->postJson('/api/pemilik/v1/pengumuman-kasir', ['Judul' => 'P6', 'Isi' => 'isi'])->assertUnprocessable()->assertJsonPath('Galat.Kode', 'PengumumanTerlaluBanyak');

    $lain = BantuanOrganisasi::BuatTenant('Toko Lain Pengumuman');
    BantuanOrganisasi::AturKonteks($lain['Tenant']->Id);
    expect(PengumumanPemilik::query()->count())->toBe(0);
});
