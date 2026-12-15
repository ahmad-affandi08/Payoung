<?php

declare(strict_types=1);

use App\Domain\Karyawan\Enum\CakupanTargetPenjualan;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\AturanKomisi;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\TargetPenjualan;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\OutletPengguna;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Akuntansi\BantuanJurnal;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;
use Tests\TestCase;

/*
 * D-412: pengguna yang dibatasi satu outlet (Manajer Outlet cabang) tidak melihat atau mengubah target karyawan outlet
 * lain, tidak mencatat absensi manual untuk karyawan outlet lain, dan tidak mengubah aturan komisi (berlaku untuk
 * semua outlet). Pengguna berakses semua outlet tidak terpengaruh.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

function SiapkanManajerCabang(TestCase $uji): array
{
    $k = BantuanPenjualan::Siapkan($uji, 'Salon Cakupan Outlet');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $cabang = BantuanJurnal::BuatOutlet();
    $rina = Karyawan::query()->create(['Nama' => 'Rina Pusat', 'IdOutlet' => $k['Outlet']->Id]);
    $dewi = Karyawan::query()->create(['Nama' => 'Dewi Cabang', 'IdOutlet' => $cabang->Id]);
    $manajer = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::ManajerOutlet, semuaOutlet: false);
    OutletPengguna::query()->create(['IdOutlet' => $cabang->Id, 'IdPengguna' => $manajer->Id, 'IdPeran' => BantuanOrganisasi::Peran($k['Tenant']->Id, PeranTenantBawaan::ManajerOutlet)->Id]);

    return [$k, $cabang, $rina, $dewi, $manajer];
}

describe('D-412 cakupan outlet karyawan', function (): void {
    it('target karyawan outlet lain tidak tampil, tidak bisa dibuat, dan tidak bisa dihapus oleh manajer cabang', function (): void {
        [$k, $cabang, $rina, $dewi, $manajer] = SiapkanManajerCabang($this);
        $targetRina = TargetPenjualan::query()->create(['Periode' => '2026-10', 'Cakupan' => CakupanTargetPenjualan::Karyawan, 'IdKaryawan' => $rina->Id, 'KunciSasaran' => 'Karyawan:'.$rina->Id, 'Nilai' => '5000000']);
        TargetPenjualan::query()->create(['Periode' => '2026-10', 'Cakupan' => CakupanTargetPenjualan::Karyawan, 'IdKaryawan' => $dewi->Id, 'KunciSasaran' => 'Karyawan:'.$dewi->Id, 'Nilai' => '4000000']);
        BantuanOrganisasi::Masuk($this, $manajer, $k['Tenant']->Id);

        $this->get('/kelola/karyawan/target?periode=2026-10')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->has('Target', 1)->where('Target.0.NamaSasaran', 'Dewi Cabang'));

        $ubah = ['Periode' => '2026-10', 'Cakupan' => 'Karyawan', 'Nilai' => '9000000'];
        $this->put('/kelola/karyawan/target', [...$ubah, 'Sasaran' => $rina->Uuid])->assertSessionHasErrors('Sasaran');
        $this->put('/kelola/karyawan/target', [...$ubah, 'Sasaran' => $dewi->Uuid])->assertSessionHasNoErrors();
        $this->delete("/kelola/karyawan/target/{$targetRina->Uuid}")->assertNotFound();
        expect(TargetPenjualan::query()->whereKey($targetRina->Id)->exists())->toBeTrue();

        // Pemilik (semua outlet) tetap melihat dan menghapus keduanya.
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $this->get('/kelola/karyawan/target?periode=2026-10')->assertInertia(fn (AssertableInertia $h) => $h->has('Target', 2));
        $this->delete("/kelola/karyawan/target/{$targetRina->Uuid}")->assertRedirect();
    });

    it('absensi manual untuk karyawan outlet lain ditolak, untuk karyawan cabangnya diterima', function (): void {
        [$k, $cabang, $rina, $dewi, $manajer] = SiapkanManajerCabang($this);
        BantuanOrganisasi::Masuk($this, $manajer, $k['Tenant']->Id);
        $isian = fn (Karyawan $x): array => ['Karyawan' => $x->Uuid, 'Outlet' => $cabang->Uuid, 'Tanggal' => '2026-10-05', 'JamMasuk' => '08:00', 'JamKeluar' => '16:00', 'Alasan' => 'Lupa absen masuk'];

        $this->post('/kelola/karyawan/absensi', $isian($rina))->assertNotFound();
        expect(Absensi::query()->where('IdKaryawan', $rina->Id)->exists())->toBeFalse();

        $this->post('/kelola/karyawan/absensi', $isian($dewi))->assertSessionHasNoErrors();
        expect(Absensi::query()->where('IdKaryawan', $dewi->Id)->exists())->toBeTrue();
    });

    it('aturan komisi berlaku untuk semua outlet: manajer cabang bisa melihat, tidak bisa mengubah, Pemilik bisa', function (): void {
        [$k, , , , $manajer] = SiapkanManajerCabang($this);
        $aturan = AturanKomisi::query()->create(['Nama' => 'Komisi umum', 'Cakupan' => 'Semua', 'Jenis' => 'Persen', 'Nilai' => '5', 'Status' => 'Aktif']);
        BantuanOrganisasi::Masuk($this, $manajer, $k['Tenant']->Id);

        $this->get('/kelola/karyawan/komisi')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('Izin.Kelola', false));
        $this->get('/kelola/karyawan/komisi/buat')->assertForbidden();
        $this->post('/kelola/karyawan/komisi', ['Nama' => 'Baru', 'Cakupan' => 'Semua', 'Jenis' => 'Persen', 'Nilai' => '10'])->assertForbidden();
        $this->put("/kelola/karyawan/komisi/{$aturan->Uuid}", ['Nama' => 'Diubah', 'Cakupan' => 'Semua', 'Jenis' => 'Persen', 'Nilai' => '99'])->assertForbidden();
        $this->post("/kelola/karyawan/komisi/{$aturan->Uuid}/arsipkan")->assertForbidden();
        expect($aturan->refresh()->Nama)->toBe('Komisi umum');

        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $this->get('/kelola/karyawan/komisi')->assertInertia(fn (AssertableInertia $h) => $h->where('Izin.Kelola', true));
        $this->post("/kelola/karyawan/komisi/{$aturan->Uuid}/arsipkan")->assertRedirect();
    });

    it('aturan kehadiran dan shift bernama berlaku untuk semua outlet: manajer cabang tidak bisa mengubahnya, Pemilik bisa', function (): void {
        [$k, , , , $manajer] = SiapkanManajerCabang($this);
        BantuanOrganisasi::Masuk($this, $manajer, $k['Tenant']->Id);

        $this->get('/kelola/karyawan/aturan-kehadiran')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('Izin.Kelola', false));
        $this->put('/kelola/karyawan/aturan-kehadiran', [])->assertForbidden();
        $shift = ['Nama' => 'Pagi', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Aktif' => true, 'Urutan' => 1];
        $this->post('/kelola/karyawan/jadwal/shift', $shift)->assertForbidden();
        $this->get('/kelola/karyawan/jadwal')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('Izin.KelolaShift', false));

        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $this->post('/kelola/karyawan/jadwal/shift', $shift)->assertSessionHasNoErrors();
        $this->get('/kelola/karyawan/jadwal')->assertInertia(fn (AssertableInertia $h) => $h->where('Izin.KelolaShift', true));
    });
});
