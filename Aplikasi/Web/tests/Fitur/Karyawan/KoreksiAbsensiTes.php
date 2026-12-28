<?php

declare(strict_types=1);

use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Karyawan\Aksi\SelaraskanTanggalAbsensi;
use App\Domain\Karyawan\Kueri\ShiftKaryawan;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\ShiftKerja;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;
use Tests\TestCase;

/*
 * F-18 (v3.34): koreksi absensi manual oleh pengelola — catat absensi yang terlewat (Sumber Manual) dan koreksi jam
 * absensi dari kasir, dengan alasan wajib, jam waktu outlet, shift lewat tengah malam, tanpa tumpang tindih, terekam
 * di baris & audit, dan hanya untuk `karyawan.kelola`.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00:00', 'Asia/Jakarta'));
});

/** @return array{0: array<string, mixed>, 1: Karyawan} */
function SiapkanKoreksiAbsensi(TestCase $tes): array
{
    $k = BantuanPenjualan::Siapkan($tes, 'Kedai Koreksi Absensi');
    BantuanOrganisasi::Masuk($tes, $k['Pemilik'], $k['Tenant']->Id);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan = Karyawan::query()->create(['Nama' => 'Rina Wulandari Kusumaningrum', 'IdOutlet' => $k['Outlet']->Id]);

    return [$k, $karyawan];
}

it('mencatat absensi yang terlewat (Manual) dengan jam waktu outlet, termasuk shift lewat tengah malam', function (): void {
    [$k, $rina] = SiapkanKoreksiAbsensi($this);

    $this->post('/kelola/karyawan/absensi', [
        'Karyawan' => $rina->Uuid, 'Outlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-09-30',
        'JamMasuk' => '20:00', 'JamKeluar' => '02:30', 'KeluarHariBerikutnya' => true, 'Alasan' => 'Lupa absen, HP kasir mati',
    ])->assertSessionHasNoErrors();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $a = Absensi::query()->sole();
    expect($a->Sumber)->toBe('Manual')
        ->and($a->TanggalBisnis->toDateString())->toBe('2026-09-30')
        ->and($a->MasukPada->toIso8601ZuluString())->toBe('2026-09-30T13:00:00Z')
        ->and($a->KeluarPada?->toIso8601ZuluString())->toBe('2026-09-30T19:30:00Z')
        ->and($a->DikoreksiOleh)->toBe($k['Pemilik']->Id)
        ->and($a->AlasanKoreksi)->toBe('Lupa absen, HP kasir mati')
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.tambah-manual')->count())->toBe(1);

    $this->getJson('/kelola/karyawan/absensi')->assertOk()
        ->assertJsonPath('Data.0.Sumber', 'Manual')->assertJsonPath('Data.0.Dikoreksi', true)
        ->assertJsonPath('Data.0.JamMasuk', '20:00')->assertJsonPath('Data.0.JamKeluar', '02:30')->assertJsonPath('Data.0.KeluarBeda', true)
        ->assertJsonPath('Data.0.TanggalMasuk', '2026-09-30');

    // Masuk sebelum jam tutup buku dihitung ke hari kerja sebelumnya: tanggal kalender masuk tetap terlihat.
    Absensi::query()->update(['TanggalBisnis' => '2026-09-29']);
    $this->getJson('/kelola/karyawan/absensi')->assertOk()
        ->assertJsonPath('Data.0.TanggalBisnis', '2026-09-29')->assertJsonPath('Data.0.TanggalMasuk', '2026-09-30');
});

it('koreksi jam absensi kasir: nilai lama di audit. Alasan wajib. Keluar sebelum masuk, masa depan, dan tumpang tindih ditolak', function (): void {
    [$k, $rina] = SiapkanKoreksiAbsensi($this);
    $a = Absensi::query()->create([
        'IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'TanggalBisnis' => '2026-10-01',
        'MasukPada' => '2026-10-01T02:05:00Z', 'KeluarPada' => null,
    ]);
    Absensi::query()->create([
        'IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'TanggalBisnis' => '2026-09-30',
        'MasukPada' => '2026-09-30T01:00:00Z', 'KeluarPada' => '2026-09-30T10:00:00Z',
    ]);
    $kirim = fn (array $isi) => $this->put("/kelola/karyawan/absensi/{$a->Uuid}", ['Tanggal' => '2026-10-01', ...$isi]);

    $kirim(['JamMasuk' => '09:00', 'JamKeluar' => '17:00', 'Alasan' => ''])->assertSessionHasErrors('Alasan');
    $kirim(['JamMasuk' => '09:00', 'JamKeluar' => '08:00', 'Alasan' => 'Salah tekan jam keluar'])->assertSessionHasErrors('JamKeluar');
    $kirim(['JamMasuk' => '13:00', 'JamKeluar' => null, 'Alasan' => 'Salah tekan jam masuk'])->assertSessionHasErrors('JamMasuk');
    $this->put("/kelola/karyawan/absensi/{$a->Uuid}", ['Tanggal' => '2026-09-30', 'JamMasuk' => '12:00', 'JamKeluar' => '15:00', 'Alasan' => 'Pindah ke hari kemarin'])
        ->assertSessionHasErrors('JamMasuk');

    $kirim(['JamMasuk' => '08:55', 'JamKeluar' => '11:30', 'Alasan' => 'Kasir lupa absen keluar'])->assertSessionHasNoErrors();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($a->refresh()->Sumber)->toBe('Pos')
        ->and($a->MasukPada->toIso8601ZuluString())->toBe('2026-10-01T01:55:00Z')
        ->and($a->KeluarPada?->toIso8601ZuluString())->toBe('2026-10-01T04:30:00Z');
    $audit = LogAudit::query()->where('Peristiwa', 'absensi.koreksi')->sole();
    expect($audit->NilaiLama['MasukPada'] ?? null)->toBe('2026-10-01T02:05:00Z')
        ->and(array_key_exists('KeluarPada', $audit->NilaiLama ?? []))->toBeTrue()
        ->and($audit->NilaiLama['KeluarPada'] ?? null)->toBeNull()
        ->and($audit->NilaiBaru['Alasan'] ?? null)->toBe('Kasir lupa absen keluar');
});

it('hanya karyawan.kelola yang boleh mengoreksi, yang lain hanya melihat (BolehKoreksi=false)', function (): void {
    [$k, $rina] = SiapkanKoreksiAbsensi($this);
    $this->get('/kelola/karyawan/absensi')->assertInertia(fn (AssertableInertia $h) => $h->where('BolehKoreksi', true));

    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Supervisor);
    $this->get('/kelola/karyawan/absensi')->assertInertia(fn (AssertableInertia $h) => $h->where('BolehKoreksi', false));
    $this->post('/kelola/karyawan/absensi', [
        'Karyawan' => $rina->Uuid, 'Outlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-10-01', 'JamMasuk' => '08:00', 'Alasan' => 'Lupa absen pagi',
    ])->assertForbidden();
    $this->put('/kelola/karyawan/absensi/'.str_repeat('0', 26), ['Tanggal' => '2026-10-01', 'JamMasuk' => '08:00', 'Alasan' => 'Lupa absen pagi'])
        ->assertForbidden();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(0);
});

it('D-230: absensi lama yang tanggalnya mengikuti jam tutup buku diselaraskan ke tanggal kalender. Manual tidak disentuh dan aman diulang', function (): void {
    [$k, $rina] = SiapkanKoreksiAbsensi($this);
    $dasar = ['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id];
    // 13.02 WIB tanggal 1 Okt tercatat tanggal 30 Sep (jam tutup buku outlet digeser terlalu siang).
    $lama = Absensi::query()->create([...$dasar, 'TanggalBisnis' => '2026-09-30', 'MasukPada' => '2026-10-01T06:02:00Z']);
    $manual = Absensi::query()->create([...$dasar, 'TanggalBisnis' => '2026-09-25', 'MasukPada' => '2026-09-26T01:00:00Z', 'Sumber' => 'Manual']);

    expect(app(SelaraskanTanggalAbsensi::class)->Jalankan($k['Tenant']->Id))->toBe(1);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($lama->refresh()->TanggalBisnis->toDateString())->toBe('2026-10-01')
        ->and($manual->refresh()->TanggalBisnis->toDateString())->toBe('2026-09-25')
        ->and(app(SelaraskanTanggalAbsensi::class)->Jalankan($k['Tenant']->Id))->toBe(0);
});

it('shift di formulir absensi: hanya jadwal terbit karyawan itu pada tanggal yang dipilih, terurut jam (D-458)', function (): void {
    [$k, $rina] = SiapkanKoreksiAbsensi($this);
    $lain = Karyawan::query()->create(['Nama' => 'Dimas Prasetyo', 'IdOutlet' => $k['Outlet']->Id]);
    $pagi = ShiftKerja::query()->create(['Nama' => 'Pagi', 'JamMulai' => '07:00', 'JamSelesai' => '11:00']);
    $buat = fn (Karyawan $orang, string $tanggal, string $mulai, string $selesai, ?int $idShift = null, bool $draf = false) => JadwalKerja::query()->create([
        'IdKaryawan' => $orang->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => $tanggal, 'JamMulai' => $mulai, 'JamSelesai' => $selesai, 'IdShiftKerja' => $idShift, 'Draf' => $draf,
    ]);
    $buat($rina, '2026-09-25', '16:00', '21:00');
    $buat($rina, '2026-09-25', '07:00', '11:00', $pagi->Id);
    $buat($rina, '2026-09-26', '07:00', '11:00', $pagi->Id, true);
    $buat($lain, '2026-09-27', '07:00', '11:00', $pagi->Id);
    $url = fn (string $tanggal, ?string $uuid = null): string => '/kelola/karyawan/absensi/shift?karyawan='.($uuid ?? $rina->Uuid)."&tanggal={$tanggal}";

    $this->getJson($url('2026-09-25'))->assertOk()->assertExactJson(['Shift' => [
        ['Nama' => 'Pagi', 'Jam' => '07:00–11:00', 'NamaOutlet' => $k['Outlet']->Nama],
        ['Nama' => null, 'Jam' => '16:00–21:00', 'NamaOutlet' => $k['Outlet']->Nama],
    ]]);
    $this->getJson($url('2026-09-26'))->assertOk()->assertExactJson(['Shift' => []]);
    $this->getJson($url('2026-09-27'))->assertOk()->assertExactJson(['Shift' => []]);
    $this->getJson($url('25-09-2026'))->assertUnprocessable();
    $this->getJson($url('2026-09-25', '01J9KRY0000000000000000001'))->assertNotFound();

    // Pengguna yang dibatasi outlet tidak melihat shift di outlet lain.
    expect(app(ShiftKaryawan::class)->Ambil($rina->Id, '2026-09-25', []))->toBe([])
        ->and(app(ShiftKaryawan::class)->Ambil($rina->Id, '2026-09-25', [$k['Outlet']->Id]))->toHaveCount(2);
});

it('shift di formulir absensi tidak terbuka untuk Kasir dan usaha lain (D-458)', function (): void {
    [$k, $rina] = SiapkanKoreksiAbsensi($this);
    $kasir = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Kasir);
    $url = "/kelola/karyawan/absensi/shift?karyawan={$rina->Uuid}&tanggal=2026-09-25";
    BantuanOrganisasi::Masuk($this, $kasir, $k['Tenant']->Id);
    $this->getJson($url)->assertForbidden();

    $asing = BantuanPenjualan::Siapkan($this, 'Toko Sebelah');
    BantuanOrganisasi::Masuk($this, $asing['Pemilik'], $asing['Tenant']->Id);
    $this->getJson($url)->assertNotFound();
});
