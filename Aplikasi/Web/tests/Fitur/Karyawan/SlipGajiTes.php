<?php

declare(strict_types=1);

use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Tenant\Layanan\PenyimpanLogoTenant;
use App\Domain\Tenant\Model\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * F-18 bagian 3 (v3.35): slip gaji per karyawan dari rekap gaji — semua karyawan atau satu (`?karyawan=`), hanya
 * `karyawan.kelola` (memuat gaji), tenant lain 404.
 */

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-20 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

afterEach(fn () => Carbon::setTestNow());

it('slip gaji: semua karyawan atau satu karyawan, nilai sama dengan baris rekap', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Salon Slip Gaji');
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $maya = Karyawan::query()->create(['Nama' => 'Maya Puspitasari Handayani', 'Jabatan' => 'Penata rambut senior', 'GajiPokok' => '3250000', 'IdOutlet' => $k['Outlet']->Id]);
    Karyawan::query()->create(['Nama' => 'Dewi Lestari', 'GajiPokok' => '1000000', 'IdOutlet' => $k['Outlet']->Id]);
    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rekap = RekapGaji::query()->sole();

    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip")->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->component('Kelola/Karyawan/SlipGaji')
        ->where('Rekap.Status', 'Draf')
        ->where('Usaha.Nama', fn ($n) => is_string($n) && $n !== '')
        ->where("Kop.{$maya->Uuid}", ['Alamat' => $k['Outlet']->Alamat, 'Logo' => null])
        ->count('Baris', 2));

    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip?karyawan=".strtolower($maya->Uuid))->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->count('Baris', 1)
        ->where('Baris.0.Nama', 'Maya Puspitasari Handayani')
        ->where('Baris.0.Jabatan', 'Penata rambut senior')
        ->where('Baris.0.GajiPokok', '3250000.00')
        ->where('Baris.0.Bersih', '3250000.00'));

    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip?karyawan=01J9KRY0000000000000000099")->assertNotFound();
});

it('D-450: periode slip mengikuti masa kerja karyawan yang berhenti di tengah rekap, dan ?format=pdf langsung mengunduh PDF', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Kedai Slip Pdf');
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $intan = Karyawan::query()->create(['Nama' => 'Intan Lenia', 'Jabatan' => 'Kasir', 'GajiPokok' => '700000', 'SiklusGaji' => 'Mingguan', 'IdOutlet' => $k['Outlet']->Id, 'TanggalBerhentiKerja' => '2026-10-21']);
    Karyawan::query()->create(['Nama' => 'Dewi Lestari', 'GajiPokok' => '1000000', 'SiklusGaji' => 'Mingguan', 'IdOutlet' => $k['Outlet']->Id]);
    $this->post('/kelola/karyawan/gaji', ['Siklus' => 'Mingguan', 'Periode' => '2026-10-19'])->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $alamat = '/kelola/karyawan/gaji/'.RekapGaji::query()->sole()->Uuid.'/slip';

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Rekap.LabelPeriode', '19–25 Oktober 2026')
        ->where('Baris.0.LabelPeriode', '19–25 Oktober 2026')
        ->where('Baris.1.LabelPeriode', '19–21 Oktober 2026')
        ->where('UnduhPdf', '?format=pdf'));

    $satu = $this->get("{$alamat}?karyawan={$intan->Uuid}&format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($satu->headers->get('Content-Disposition'))->toStartWith('attachment; filename="Slip Gaji Intan Lenia - ')
        ->and($satu->getContent())->toStartWith('%PDF-')
        ->and(preg_match_all('#/Type /Page\b#', (string) $satu->getContent()))->toBe(1);

    if (is_string($simpan = getenv('SIMPAN_SLIP'))) {
        file_put_contents($simpan, $satu->getContent());
    }

    expect(preg_match_all('#/Type /Page\b#', (string) $this->get("{$alamat}?format=pdf")->assertOk()->getContent()))->toBe(2);

    // Tanggal kerja yang diubah setelah rekap dibuat tidak mengubah periode slip menjadi keliru.
    $intan->update(['TanggalBerhentiKerja' => '2026-10-19']);
    $this->get("{$alamat}?karyawan={$intan->Uuid}")->assertInertia(fn (AssertableInertia $h) => $h->where('Baris.0.LabelPeriode', '19–25 Oktober 2026'));
});

it('slip gaji hanya untuk karyawan.kelola dan tidak bocor antar tenant', function (): void {
    $a = BantuanPenjualan::Siapkan($this, 'Salon Slip A');
    BantuanPersediaan::MasukSebagai($this, $a['Tenant']->Id, PeranTenantBawaan::Pemilik);
    BantuanOrganisasi::AturKonteks($a['Tenant']->Id);
    Karyawan::query()->create(['Nama' => 'Rina', 'GajiPokok' => '2000000', 'IdOutlet' => $a['Outlet']->Id]);
    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
    BantuanOrganisasi::AturKonteks($a['Tenant']->Id);
    $rekap = RekapGaji::query()->sole();

    BantuanPersediaan::MasukSebagai($this, $a['Tenant']->Id, PeranTenantBawaan::Supervisor);
    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip")->assertForbidden();
    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip?format=pdf")->assertForbidden();

    $b = BantuanPenjualan::Siapkan($this, 'Salon Slip B');
    BantuanPersediaan::MasukSebagai($this, $b['Tenant']->Id, PeranTenantBawaan::Pemilik);
    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip")->assertNotFound();
    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}/slip?format=pdf")->assertNotFound();
});

it('D-460: logo usaha yang diunggah tampil di halaman slip dan tertanam di PDF', function (): void {
    Storage::fake((string) config('tenant.DiskLogo'));
    $k = BantuanPenjualan::Siapkan($this, 'Kedai Slip Logo');
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $sari = Karyawan::query()->create(['Nama' => 'Sari', 'GajiPokok' => '1000000', 'IdOutlet' => $k['Outlet']->Id]);
    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $alamat = '/kelola/karyawan/gaji/'.RekapGaji::query()->sole()->Uuid.'/slip';

    $tanpa = (string) $this->get("{$alamat}?format=pdf")->assertOk()->getContent();
    expect($tanpa)->toContain('Lato')->not->toContain('/Subtype /Image');

    $path = app(PenyimpanLogoTenant::class)->Simpan($k['Tenant']->Id, UploadedFile::fake()->image('logo.png', 300, 300));
    $tenant = Tenant::query()->findOrFail($k['Tenant']->Id);
    $tenant->update(['Pengaturan' => ['PathLogo' => $path] + ($tenant->Pengaturan ?? [])]);

    $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h
        ->where("Kop.{$sari->Uuid}.Logo", fn ($url) => is_string($url) && str_ends_with($url, '/logo?outlet='.$k['Outlet']->Uuid)));
    expect((string) $this->get("{$alamat}?format=pdf")->assertOk()->getContent())->toContain('/Subtype /Image');
});
