<?php

declare(strict_types=1);

use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\OutletPengguna;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Akuntansi\BantuanJurnal;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * F-18 EMP-03: rekap kehadiran per karyawan terhadap jadwal (`/kelola/karyawan/rekap-kehadiran`). Angkanya sama dengan
 * yang dipakai rekap gaji, dan pengguna terbatas outlet hanya melihat karyawan outletnya.
 */

beforeEach(function (): void {
    // 20 Oktober 2026 pukul 10.00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-10-20 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    Mail::fake();
});

function BuatAbsenRekap(Karyawan $karyawan, int $idOutlet, string $tanggal, string $masuk, string $keluar): void
{
    Absensi::query()->create([
        'IdKaryawan' => $karyawan->Id,
        'IdOutlet' => $idOutlet,
        'TanggalBisnis' => $tanggal,
        'MasukPada' => CarbonImmutable::parse("{$tanggal} {$masuk}:00", 'Asia/Jakarta')->utc(),
        'KeluarPada' => CarbonImmutable::parse("{$tanggal} {$keluar}:00", 'Asia/Jakarta')->utc(),
    ]);
}

function BuatJadwalRekap(Karyawan $karyawan, int $idOutlet, array $tanggal): void
{
    foreach ($tanggal as $t) {
        JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $idOutlet, 'Tanggal' => $t, 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    }
}

describe('rekap kehadiran per karyawan', function (): void {
    it('menghitung hari berjadwal, hadir, terlambat, tidak masuk, jam kerja, dan lembur dari jadwal', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Salon Rekap Kehadiran');
        $dewi = Karyawan::query()->create(['Nama' => 'Dewi Rekap', 'IdOutlet' => $k['Outlet']->Id]);
        BuatJadwalRekap($dewi, $k['Outlet']->Id, ['2026-10-01', '2026-10-02', '2026-10-05', '2026-10-06', '2026-10-25']);
        // 1 Okt terlambat 15 menit + lembur 60 menit, 2 Okt tepat waktu, 5 dan 6 Okt tidak masuk, 25 Okt belum terjadi.
        BuatAbsenRekap($dewi, $k['Outlet']->Id, '2026-10-01', '08:15', '17:00');
        BuatAbsenRekap($dewi, $k['Outlet']->Id, '2026-10-02', '08:00', '16:00');
        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);

        $this->get('/kelola/karyawan/rekap-kehadiran?dari=2026-10-01&sampai=2026-10-31')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->component('Kelola/Karyawan/RekapKehadiran')
            ->has('Baris', 1)
            ->where('Baris.0.Nama', 'Dewi Rekap')
            ->where('Baris.0.HariBerjadwal', 5)
            ->where('Baris.0.HariHadir', 2)
            ->where('Baris.0.KaliTerlambat', 1)
            ->where('Baris.0.TerlambatMenit', 15)
            ->where('Baris.0.HariTidakMasuk', 2)
            ->where('Baris.0.LemburMenit', 60)
            ->where('Baris.0.JamKerjaMenit', 525 + 480)
            // Rincian: tiap angka punya tanggalnya, urut tanggal.
            ->has('Baris.0.Rincian', 4)
            ->where('Baris.0.Rincian.0', ['Tanggal' => '2026-10-01', 'Jenis' => 'Lembur', 'Menit' => 60, 'Keterangan' => 'Shift 08.00–16.00'])
            ->where('Baris.0.Rincian.1', ['Tanggal' => '2026-10-01', 'Jenis' => 'Terlambat', 'Menit' => 15, 'Keterangan' => 'Masuk 08.15, Shift 08.00–16.00'])
            ->where('Baris.0.Rincian.2', ['Tanggal' => '2026-10-05', 'Jenis' => 'TidakMasuk', 'Menit' => 0, 'Keterangan' => 'Shift 08.00–16.00'])
            ->where('Baris.0.Rincian.3.Tanggal', '2026-10-06'));

        $csv = $this->get("/kelola/karyawan/rekap-kehadiran/ekspor?dari=2026-10-01&sampai=2026-10-31&format=csv&outlet={$k['Outlet']->Uuid}")->assertOk()->streamedContent();
        expect($csv)->toContain($k['Outlet']->Nama)->toContain('Dewi Rekap');
    });

    it('pengguna terbatas outlet hanya melihat karyawan outletnya, dan outlet lain ditolak', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Salon Rekap Cabang');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $cabang = BantuanJurnal::BuatOutlet();
        $rina = Karyawan::query()->create(['Nama' => 'Rina Pusat', 'IdOutlet' => $k['Outlet']->Id]);
        $dewi = Karyawan::query()->create(['Nama' => 'Dewi Cabang', 'IdOutlet' => $cabang->Id]);
        BuatJadwalRekap($rina, $k['Outlet']->Id, ['2026-10-01']);
        BuatJadwalRekap($dewi, $cabang->Id, ['2026-10-01']);
        $manajer = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::ManajerOutlet, semuaOutlet: false);
        OutletPengguna::query()->create(['IdOutlet' => $cabang->Id, 'IdPengguna' => $manajer->Id, 'IdPeran' => BantuanOrganisasi::Peran($k['Tenant']->Id, PeranTenantBawaan::ManajerOutlet)->Id]);
        BantuanOrganisasi::Masuk($this, $manajer, $k['Tenant']->Id);

        $this->get('/kelola/karyawan/rekap-kehadiran?dari=2026-10-01&sampai=2026-10-31')->assertInertia(fn (AssertableInertia $h) => $h
            ->has('Baris', 1)->where('Baris.0.Nama', 'Dewi Cabang'));
        $this->get("/kelola/karyawan/rekap-kehadiran?dari=2026-10-01&sampai=2026-10-31&outlet={$k['Outlet']->Uuid}")->assertNotFound();

        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $this->get('/kelola/karyawan/rekap-kehadiran?dari=2026-10-01&sampai=2026-10-31')->assertInertia(fn (AssertableInertia $h) => $h->has('Baris', 2));
        $this->get("/kelola/karyawan/rekap-kehadiran?dari=2026-10-01&sampai=2026-10-31&outlet={$cabang->Uuid}")->assertInertia(fn (AssertableInertia $h) => $h
            ->has('Baris', 1)->where('Baris.0.Nama', 'Dewi Cabang'));
    });
});
