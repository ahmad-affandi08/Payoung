<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Akuntansi\Model\JurnalDetail;
use App\Domain\Karyawan\Enum\CakupanKomisi;
use App\Domain\Karyawan\Enum\JenisKomisi;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Kueri\DaftarRekapGaji;
use App\Domain\Karyawan\Layanan\PenghitungGajiProrata;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\AturanGaji;
use App\Domain\Karyawan\Model\AturanKomisi;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\Komisi;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Karyawan\Model\TunjanganKaryawan;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Kasir\BantuanKasir;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * F-18 rekap gaji berperiode bebas & karyawan pilihan (D-454): rentang kurang dari sebulan digaji per hari kalender, rekap
 * boleh untuk karyawan tertentu, dan tanggal yang sudah ada di rekap lain dilewati per karyawan.
 */

beforeEach(function (): void {
    // 24 Desember 2026 pukul 10.00 WIB.
    Carbon::setTestNow(Carbon::parse('2026-12-24 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

afterEach(fn () => Carbon::setTestNow());

function HadirBebas(Karyawan $k, int $idOutlet, string $tanggal): void
{
    Absensi::query()->create(['IdKaryawan' => $k->Id, 'IdOutlet' => $idOutlet, 'TanggalBisnis' => $tanggal, 'MasukPada' => "{$tanggal} 01:00:00", 'KeluarPada' => "{$tanggal} 09:00:00"]);
}

it('rentang dikurangi tanggal yang sudah digaji', function (array $terpakai, array $hasil): void {
    expect(PenghitungGajiProrata::KurangiRentang(CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2027-01-02'), $terpakai))->toBe($hasil);
})->with([
    'tanpa potongan' => [[], [['Dari' => '2026-12-20', 'Sampai' => '2027-01-02']]],
    'awal' => [[['Dari' => '2026-12-01', 'Sampai' => '2026-12-23']], [['Dari' => '2026-12-24', 'Sampai' => '2027-01-02']]],
    'tengah' => [[['Dari' => '2026-12-24', 'Sampai' => '2026-12-31']], [['Dari' => '2026-12-20', 'Sampai' => '2026-12-23'], ['Dari' => '2027-01-01', 'Sampai' => '2027-01-02']]],
    'akhir, dua potongan bertumpuk' => [[['Dari' => '2026-12-30', 'Sampai' => '2027-01-05'], ['Dari' => '2026-12-28', 'Sampai' => '2026-12-30']], [['Dari' => '2026-12-20', 'Sampai' => '2026-12-27']]],
    'semua' => [[['Dari' => '2026-12-20', 'Sampai' => '2027-01-02']], []],
]);

it('gaji terakhir satu orang 20–23 Desember, lalu rekap sebulan tidak menggaji tanggal itu lagi dan jurnalnya seimbang', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Kopi Gajian Bebas');
    $idOutlet = $k['Outlet']->Id;
    $intan = Karyawan::query()->create(['Nama' => 'Intan', 'GajiPokok' => '1300000', 'Status' => StatusKaryawan::Nonaktif, 'TanggalBerhentiKerja' => '2026-12-23', 'IdOutlet' => $idOutlet]);
    $panji = Karyawan::query()->create(['Nama' => 'Panji', 'GajiPokok' => '3100000', 'IdOutlet' => $idOutlet]);
    TunjanganKaryawan::query()->create(['IdKaryawan' => $panji->Id, 'Nama' => 'Transport', 'Dasar' => 'Tetap', 'Jumlah' => '310000', 'Urutan' => 0]);
    HadirBebas($intan, $idOutlet, '2026-12-21');
    HadirBebas($panji, $idOutlet, '2026-12-21');
    HadirBebas($panji, $idOutlet, '2026-12-24');
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    $alamat = '/kelola/karyawan/gaji';

    $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->has('OpsiKaryawan', 2)
        ->where('OpsiKaryawan.0', ['Uuid' => $intan->Uuid, 'Nama' => 'Intan', 'Siklus' => 'Bulanan', 'TanggalBerhenti' => '2026-12-23']));

    // Hanya Intan, 4 hari dari siklus 20 Desember–19 Januari (31 hari).
    $this->post($alamat, ['Dari' => '2026-12-20', 'Sampai' => '2026-12-23', 'Karyawan' => [$intan->Uuid]])->assertRedirect()->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rekap = RekapGaji::query()->sole();
    $baris = RekapGajiBaris::query()->sole();
    expect([$rekap->Periode, $rekap->SemuaKaryawan, $rekap->TotalBersih, $baris->IdKaryawan, $baris->HariProrata, $baris->HariMasuk])->toBe(['2026-12', false, '167741.94', $intan->Id, 4, 1])
        ->and(DaftarRekapGaji::AmbilLabelPeriode($rekap, $baris, $intan))->toBe('20–23 Desember 2026');
    // Rekap satu orang tidak menggeser usulan rekap semua karyawan.
    $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('Rekap.Data.0.LabelKaryawan', 'Intan')->where('UsulanBulanan.Dari', '2026-12-01'));
    $this->post($alamat, ['Dari' => '2026-12-21', 'Sampai' => '2026-12-22', 'Karyawan' => [$intan->Uuid]])->assertSessionHasErrors(['Karyawan' => 'Intan sudah masuk rekap gaji lain untuk seluruh tanggal ini.']);

    // Panji minta gaji lebih awal 20–24 Desember, lalu rekap sebulan untuk semua: Intan tidak ikut, Panji sisa 26 hari.
    $this->post($alamat, ['Dari' => '2026-12-20', 'Sampai' => '2026-12-24', 'Karyawan' => [$panji->Uuid]])->assertSessionHasNoErrors();
    $this->post($alamat, ['Dari' => '2026-12-20', 'Sampai' => '2027-01-19'])->assertRedirect()->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $milikPanji = RekapGajiBaris::query()->where('IdKaryawan', $panji->Id)->orderBy('Id')->get();
    expect($milikPanji->map(fn (RekapGajiBaris $b): array => [$b->GajiPokok, $b->Tunjangan, $b->HariMasuk])->all())->toBe([['500000.00', '50000.00', 2], ['2600000.00', '260000.00', null]])
        ->and(RekapGajiBaris::query()->where('IdKaryawan', $intan->Id)->count())->toBe(1)
        ->and(DaftarRekapGaji::AmbilLabelPeriode(RekapGaji::query()->orderByDesc('Id')->firstOrFail(), $milikPanji[1], $panji))->toBe('25 Desember 2026 – 19 Januari 2027');

    // Hitung ulang dari absensi hanya melihat tanggal milik baris itu.
    HadirBebas($panji, $idOutlet, '2026-12-25');
    $terakhir = RekapGaji::query()->orderByDesc('Id')->firstOrFail();
    $this->post("{$alamat}/{$terakhir->Uuid}/isi-dari-absensi", ['Uuid' => [$panji->Uuid]])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(RekapGajiBaris::query()->findOrFail($milikPanji[1]->Id))->HariMasuk->toBe(1)->GajiPokok->toBe('2600000.00')->Tunjangan->toBe('260000.00');

    $this->post("{$alamat}/{$rekap->Uuid}/setujui")->assertSessionHasNoErrors();
    $this->post("{$alamat}/{$rekap->Uuid}/bayar", [
        'Tanggal' => '2026-12-24',
        'AkunKasBank' => Akun::query()->where('KasBank', true)->firstOrFail()->Uuid,
        'AkunBeban' => Akun::query()->where('Kode', '6-1000')->sole()->Uuid,
    ])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $detail = JurnalDetail::query()->where('IdJurnal', $rekap->refresh()->IdJurnal)->get();
    expect($detail->sum('Debit'))->toEqual($detail->sum('Kredit'))->and($detail->sum('Debit'))->toEqual(167741.94);

    // Draf yang dihapus membebaskan lagi tanggalnya.
    $this->delete("{$alamat}/{$terakhir->Uuid}")->assertSessionHasNoErrors();
    $this->post($alamat, ['Dari' => '2026-12-20', 'Sampai' => '2027-01-19'])->assertSessionHasNoErrors();
});

it('tanggal bolong di tengah: hari masuk tanggal yang sudah digaji tidak terhitung lagi', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Salon Tanggal Bolong');
    $maya = Karyawan::query()->create(['Nama' => 'Maya', 'GajiPokok' => '3000000', 'IdOutlet' => $k['Outlet']->Id]);
    foreach (['2026-11-05', '2026-11-12', '2026-11-25'] as $tanggal) {
        HadirBebas($maya, $k['Outlet']->Id, $tanggal);
    }
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    $this->post('/kelola/karyawan/gaji', ['Dari' => '2026-11-10', 'Sampai' => '2026-11-14', 'Karyawan' => [$maya->Uuid]])->assertSessionHasNoErrors();
    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-11'])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $baris = RekapGajiBaris::query()->orderBy('Id')->get();
    expect($baris->map(fn (RekapGajiBaris $b): array => [$b->GajiPokok, $b->HariProrata, $b->HariMasuk])->all())->toBe([['500000.00', 5, 1], ['2500000.00', 25, 2]])
        ->and(DaftarRekapGaji::AmbilLabelPeriode(RekapGaji::query()->orderByDesc('Id')->firstOrFail(), $baris[1], $maya))->toBe('1–9 November 2026 dan 15–30 November 2026');
});

it('BPJS hanya dihitung di rekap sebulan penuh, sekali per karyawan', function (): void {
    $this->artisan('karyawan:siapkan-tarif-bpjs')->assertSuccessful();
    $k = BantuanPenjualan::Siapkan($this, 'Toko Iuran Sekali');
    $budi = Karyawan::query()->create(['Nama' => 'Budi', 'GajiPokok' => '3000000', 'IdOutlet' => $k['Outlet']->Id]);
    AturanGaji::query()->create(['BpjsKesehatanAktif' => true, 'BpjsKetenagakerjaanAktif' => false]);
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    $this->post('/kelola/karyawan/gaji', ['Dari' => '2026-11-01', 'Sampai' => '2026-11-10'])->assertSessionHasNoErrors();
    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-11'])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $baris = RekapGajiBaris::query()->orderBy('Id')->get();
    expect($baris[0]->RincianBpjs)->toBeNull()
        ->and($baris[1]->RincianBpjs)->not->toBeNull();
});

it('karyawan pilihan milik tenant lain atau siklus lain ditolak', function (): void {
    $lain = BantuanPenjualan::Siapkan($this, 'Toko Tetangga');
    $asing = Karyawan::query()->create(['Nama' => 'Orang Tetangga', 'GajiPokok' => '1000000', 'IdOutlet' => $lain['Outlet']->Id]);
    $k = BantuanPenjualan::Siapkan($this, 'Toko Sendiri');
    $mingguan = Karyawan::query()->create(['Nama' => 'Mingguan', 'GajiPokok' => '700000', 'SiklusGaji' => 'Mingguan', 'IdOutlet' => $k['Outlet']->Id]);
    $tanpaGaji = Karyawan::query()->create(['Nama' => 'Tanpa Gaji', 'IdOutlet' => $k['Outlet']->Id]);
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    $isi = ['Dari' => '2026-12-01', 'Sampai' => '2026-12-10'];
    foreach ([$asing, $mingguan] as $salah) {
        $this->post('/kelola/karyawan/gaji', $isi + ['Karyawan' => [$salah->Uuid]])->assertSessionHasErrors('Karyawan');
    }
    $this->post('/kelola/karyawan/gaji', $isi + ['Karyawan' => [$tanpaGaji->Uuid]])->assertSessionHasErrors(['Karyawan' => 'Tidak ada gaji yang bisa dihitung untuk karyawan dan tanggal ini. Periksa gaji pokok dan tanggal kerjanya.']);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(RekapGaji::query()->count())->toBe(0);
});

it('komisi karyawan yang tanggalnya terpotong rekap lain dihitung dari sisa tanggalnya dengan satu kueri per rentang', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Salon Komisi Terpotong');
    $produk = BantuanPenjualan::BuatProdukBerstok($k['Gudang'], $k['Pemilik']->Id);
    $staf = array_map(fn (string $nama): Karyawan => Karyawan::query()->create(['Nama' => $nama, 'GajiPokok' => '3100000', 'IdOutlet' => $k['Outlet']->Id]), ['Maya', 'Dewi']);
    $uuid = array_map(fn (Karyawan $s): string => $s->Uuid, $staf);
    AturanKomisi::query()->create(['Nama' => 'Umum 10%', 'Cakupan' => CakupanKomisi::Semua, 'Jenis' => JenisKomisi::Persen, 'Nilai' => '10']);
    $item = BantuanPenjualan::Item($k, ['Baris' => [['Produk' => $produk, 'Jumlah' => '2', 'Harga' => '38500.00', 'Staf' => $uuid]]]);
    expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$item]))->toBe([['Diterima', null]]);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $komisi = Komisi::query()->pluck('Jumlah', 'IdKaryawan');
    $tanggal = CarbonImmutable::parse(Komisi::query()->firstOrFail()->TanggalBisnis);
    $awal = $tanggal->startOfMonth();
    BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);

    // Tanggal 1 bulan itu sudah digaji lebih dulu, sisanya masih memuat tanggal penjualannya.
    expect($tanggal->day)->toBeGreaterThan(1);
    $this->post('/kelola/karyawan/gaji', ['Dari' => $awal->toDateString(), 'Sampai' => $awal->toDateString(), 'Karyawan' => $uuid])->assertSessionHasNoErrors();
    $kueriKomisi = 0;
    DB::listen(function ($kueri) use (&$kueriKomisi): void {
        $kueriKomisi += (int) str_contains($kueri->sql, 'from `Komisi`');
    });
    $this->post('/kelola/karyawan/gaji', ['Periode' => $awal->format('Y-m')])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $baris = RekapGajiBaris::query()->where('IdRekapGaji', RekapGaji::query()->max('Id'))->pluck('Komisi', 'IdKaryawan');

    // Satu untuk seluruh periode, satu untuk rentang sisa yang sama milik kedua karyawan.
    expect($kueriKomisi)->toBe(2)
        ->and($baris->sortKeys()->all())->toBe($komisi->sortKeys()->all());
});
