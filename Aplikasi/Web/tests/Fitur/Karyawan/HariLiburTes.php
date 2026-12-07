<?php

declare(strict_types=1);

use App\Domain\Karyawan\Model\AturanKehadiran;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KebutuhanStaf;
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
 * F-18 D-369: hari libur tetap per karyawan (diatur pengelola) dan libur minimal per minggu. Susun otomatis dan isi
 * massal mematuhinya, kisi jadwal menerima datanya, isian dan aturan divalidasi. Isolasi tenant lewat scope MilikTenant
 * pada ubah karyawan (karyawan tenant lain = 404).
 */

beforeEach(function (): void {
    // Senin 21 September 2026 pukul 10.00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-09-21 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

/** @return array{0: array<string, mixed>, 1: Karyawan, 2: Karyawan} */
function SiapkanHariLiburUji(TestCase $tes, string $nama = 'Kedai Libur Tetap'): array
{
    $k = BantuanPenjualan::Siapkan($tes, $nama);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rina = Karyawan::query()->create(['Nama' => 'Rina Kartika Sari', 'IdOutlet' => $k['Outlet']->Id]);
    $dimas = Karyawan::query()->create(['Nama' => 'Dimas Pratama', 'IdOutlet' => $k['Outlet']->Id]);
    BantuanPersediaan::MasukSebagai($tes, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    return [$k, $rina, $dimas];
}

it('ubah karyawan menyimpan hari libur tetap urut tanpa ganda, tidak dikirim = tetap, kosong = dihapus, 7 hari ditolak', function (): void {
    [$k, $rina] = SiapkanHariLiburUji($this);
    $dasar = ['Nama' => 'Rina Kartika Sari', 'UuidOutlet' => $k['Outlet']->Uuid];

    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'HariLibur' => [7, 1]])->assertSessionHasNoErrors();
    expect($rina->refresh()->HariLibur)->toBe([1, 7]);

    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'Jabatan' => 'Barista'])->assertSessionHasNoErrors();
    expect($rina->refresh()->HariLibur)->toBe([1, 7]);

    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'HariLibur' => [1, 2, 3, 4, 5, 6, 7]])->assertSessionHasErrors('HariLibur');
    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'HariLibur' => [8]])->assertSessionHasErrors('HariLibur.0');
    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'HariLibur' => [2, 2]])->assertSessionHasErrors('HariLibur.0');

    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'HariLibur' => []])->assertSessionHasNoErrors();
    expect($rina->refresh()->HariLibur)->toBeNull();

    // Isolasi tenant: karyawan tenant lain tidak bisa diubah dari tenant ini.
    [$lain] = SiapkanHariLiburUji($this, 'Kedai Lain');
    BantuanOrganisasi::AturKonteks($lain['Tenant']->Id);
    $this->put("/kelola/karyawan/{$rina->Uuid}", [...$dasar, 'HariLibur' => [3]])->assertNotFound();
});

it('tambah anggota tim tanpa akun menyimpan hari libur tetapnya', function (): void {
    [$k] = SiapkanHariLiburUji($this);

    $this->post('/kelola/tim', ['Akses' => 'Tanpa', 'Nama' => 'Bagus Setiawan', 'UuidOutlet' => $k['Outlet']->Uuid, 'HariLibur' => [5]])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    expect(Karyawan::query()->where('Nama', 'Bagus Setiawan')->sole()->HariLibur)->toBe([5]);
});

it('aturan libur minimal: bawaan 1 hari, bisa dimatikan, di luar 1–3 ditolak', function (): void {
    [$k] = SiapkanHariLiburUji($this);
    $dasar = ['WajibJadwal' => false, 'MasukPalingAwalMenit' => 60, 'ToleransiTerlambatMenit' => 5, 'ToleransiPulangCepatMenit' => 5, 'LemburSetelahMenit' => 30, 'PengingatShiftAktif' => false, 'PengingatShiftMenitSebelum' => 30, 'PeringatanPengelolaAktif' => false, 'PeringatanPengelolaSetelahMenit' => 15];

    expect((new AturanKehadiran)->LiburMinimalPerMinggu)->toBe(1);
    $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'LiburMinimalPerMinggu' => 4])->assertSessionHasErrors('LiburMinimalPerMinggu');
    $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'LiburMinimalPerMinggu' => 2])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(AturanKehadiran::query()->sole()->LiburMinimalPerMinggu)->toBe(2);

    $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'LiburMinimalPerMinggu' => null])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(AturanKehadiran::query()->sole()->LiburMinimalPerMinggu)->toBeNull();
});

it('isi massal melewati hari libur tetap dan menyebutnya di pesan hasil', function (): void {
    [$k, $rina, $dimas] = SiapkanHariLiburUji($this);
    $rina->forceFill(['HariLibur' => [2]])->save();
    $pagi = ShiftKerja::query()->create(['Nama' => 'Pagi', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);

    $this->post('/kelola/karyawan/jadwal/isi-massal', [
        'UuidOutlet' => $k['Outlet']->Uuid,
        'Senin' => '2026-09-21',
        'UuidShift' => $pagi->Uuid,
        'UuidKaryawan' => [$rina->Uuid, $dimas->Uuid],
        'Tanggal' => ['2026-09-21', '2026-09-22'],
    ])->assertSessionHasNoErrors()->assertSessionHas('Kilat', fn (string $p): bool => str_contains($p, '3 jadwal terisi') && str_contains($p, 'hari libur tetap'));
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    expect(JadwalKerja::query()->where('IdKaryawan', $rina->Id)->pluck('Tanggal')->map(fn ($t): string => $t->toDateString())->all())->toBe(['2026-09-21']);
});

it('susun otomatis mematuhi hari libur tetap dan libur minimal, kisi jadwal menerima keduanya', function (): void {
    [$k, $rina, $dimas] = SiapkanHariLiburUji($this);
    $rina->forceFill(['HariLibur' => [1]])->save();
    $dimas->forceFill(['IdOutlet' => null, 'Status' => 'Nonaktif'])->save();
    AturanKehadiran::query()->create(['LiburMinimalPerMinggu' => 2]);

    foreach (range(1, 7) as $hari) {
        KebutuhanStaf::query()->create(['IdOutlet' => $k['Outlet']->Id, 'HariKe' => $hari, 'JamMulai' => '10:00', 'JamSelesai' => '14:00', 'Minimal' => 1]);
    }

    $this->post('/kelola/karyawan/jadwal/susun-otomatis', ['UuidOutlet' => $k['Outlet']->Uuid, 'Senin' => '2026-09-21'])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $tanggal = JadwalKerja::query()->where('IdKaryawan', $rina->Id)->orderBy('Tanggal')->pluck('Tanggal')->map(fn ($t): string => $t->toDateString())->all();

    // Senin libur tetap, libur minimal 2 hari: Selasa–Sabtu (5 hari), Minggu tidak diisi.
    expect($tanggal)->toBe(['2026-09-22', '2026-09-23', '2026-09-24', '2026-09-25', '2026-09-26']);

    $this->get("/kelola/karyawan/jadwal?outlet={$k['Outlet']->Uuid}&minggu=2026-09-21")->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Jadwal.Aturan.LiburMinimalPerMinggu', 2)
        ->where('Jadwal.Baris', fn ($baris): bool => collect($baris)->contains(fn ($b): bool => $b['Nama'] === 'Rina Kartika Sari' && $b['HariLibur'] === [1])));
});
