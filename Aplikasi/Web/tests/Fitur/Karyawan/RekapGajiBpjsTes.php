<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Akuntansi\Model\JurnalDetail;
use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Karyawan\Aksi\SiapkanTarifBpjsBawaan;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use App\Domain\Karyawan\Kueri\TarifBpjsBerlaku;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Karyawan\Model\TunjanganKaryawan;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * F-18 rekap gaji tahap 2a (D-380): iuran BPJS opsional per usaha (bawaan mati), per karyawan bisa dikecualikan, tarif dari
 * data bertanggal berlaku, bagian pekerja memotong gaji (kekurangan ditanggung usaha), bagian usaha jadi beban, dan J-18.2
 * mencatat Utang BPJS. Angka harapan dihitung tangan dari tarif di `database/Data/TarifBpjsAwal.json`.
 */

beforeEach(function (): void {
    // 20 Oktober 2026 pukul 10.00 WIB.
    Carbon::setTestNow(Carbon::parse('2026-10-20 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

afterEach(fn () => Carbon::setTestNow());

it('tarif BPJS dari berkas data: idempoten, dan batas upah JP mengikuti tanggal berlaku (Maret)', function (): void {
    expect(app(SiapkanTarifBpjsBawaan::class)->Jalankan())->toBe(11)
        ->and(app(SiapkanTarifBpjsBawaan::class)->Jalankan())->toBe(0);

    $tarif = app(TarifBpjsBerlaku::class);
    expect($tarif->Ambil('2026-02-28', TingkatRisikoJkk::SangatRendah)['Jp']['BatasUpah'])->toBe('10547400.00')
        ->and($tarif->Ambil('2026-03-01', TingkatRisikoJkk::SangatRendah)['Jp']['BatasUpah'])->toBe('11086300.00')
        ->and($tarif->Ambil('2026-10-01', TingkatRisikoJkk::Tinggi)['Jkk']['PersenPemberiKerja'])->toBe('1.270000')
        ->and($tarif->Ambil('2026-10-01', TingkatRisikoJkk::SangatRendah)['Kesehatan']['BatasUpah'])->toBe('12000000.00');
});

it('BPJS mati bawaan: rekap tidak berubah. Dinyalakan: iuran per program, batas upah, kekurangan ditanggung usaha, hari masuk dikoreksi, jurnal seimbang', function (): void {
    app(SiapkanTarifBpjsBawaan::class)->Jalankan();
    $k = BantuanPenjualan::Siapkan($this, 'Kedai BPJS');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $outlet = $k['Outlet']->Id;
    $ani = Karyawan::query()->create(['Nama' => 'Ani Manajer', 'GajiPokok' => '15000000', 'IdOutlet' => $outlet]);
    TunjanganKaryawan::query()->create(['IdKaryawan' => $ani->Id, 'Nama' => 'Tunjangan jabatan', 'Dasar' => 'Tetap', 'Jumlah' => '1000000', 'Urutan' => 0]);
    $budi = Karyawan::query()->create(['Nama' => 'Budi Kasir', 'GajiPokok' => '4000000', 'IdOutlet' => $outlet, 'IkutBpjsKetenagakerjaan' => false]);
    $citra = Karyawan::query()->create(['Nama' => 'Citra Baru', 'GajiPokok' => '3100000', 'IdOutlet' => $outlet, 'TanggalMulaiKerja' => '2026-10-31']);
    $dodi = Karyawan::query()->create(['Nama' => 'Dodi Harian', 'GajiPokok' => '200000', 'DasarGaji' => DasarGaji::PerHariMasuk, 'IdOutlet' => $outlet]);
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

    // Bawaan mati: halaman Aturan gaji menampilkan tarif, rekap September tanpa BPJS.
    $this->get('/kelola/karyawan/aturan-gaji')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->component('Kelola/Karyawan/AturanGaji')
        ->where('Aturan.BpjsKesehatanAktif', false)
        ->where('Aturan.BpjsKetenagakerjaanAktif', false));
    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-09'])->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(RekapGajiBaris::query()->where('IdKaryawan', $budi->Id)->sole())
        ->BpjsPekerja->toBe('0.00')
        ->BpjsPemberiKerja->toBe('0.00')
        ->RincianBpjs->toBeNull();

    $this->put('/kelola/karyawan/aturan-gaji', ['BpjsKesehatanAktif' => true, 'BpjsKetenagakerjaanAktif' => true, 'IkutJht' => true, 'IkutJp' => true, 'TingkatRisikoJkk' => 'Bogus'])
        ->assertSessionHasErrors('TingkatRisikoJkk');
    $this->put('/kelola/karyawan/aturan-gaji', ['BpjsKesehatanAktif' => true, 'BpjsKetenagakerjaanAktif' => true, 'IkutJht' => true, 'IkutJp' => true, 'TingkatRisikoJkk' => 'SangatRendah'])
        ->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(LogAudit::query()->where('Peristiwa', 'aturan-gaji.simpan')->count())->toBe(1);

    $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rekap = RekapGaji::query()->where('Periode', '2026-10')->sole();
    $baris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->get()->keyBy('IdKaryawan');

    // Ani: upah 16 jt. Kesehatan dibatasi 12 jt (120.000 + 480.000), JHT 16 jt (320.000 + 592.000), JP dibatasi
    // 11.086.300 (110.863 + 221.726), JKK 0,24% 38.400, JKM 0,3% 48.000.
    expect($baris[$ani->Id]->BpjsPekerja)->toBe('550863.00')
        ->and($baris[$ani->Id]->BpjsPemberiKerja)->toBe('1380126.00')
        ->and($baris[$ani->Id]->Bersih)->toBe('15449137.00')
        ->and(collect($baris[$ani->Id]->RincianBpjs)->firstWhere('Program', 'Kesehatan')['DasarUpah'])->toBe('12000000.00')
        ->and(collect($baris[$ani->Id]->RincianBpjs)->firstWhere('Program', 'Jp')['DasarUpah'])->toBe('11086300.00')
        // Budi tidak ikut BPJS Ketenagakerjaan: hanya Kesehatan.
        ->and(collect($baris[$budi->Id]->RincianBpjs)->pluck('Program')->all())->toBe(['Kesehatan'])
        ->and($baris[$budi->Id]->BpjsPekerja)->toBe('40000.00')
        ->and($baris[$budi->Id]->BpjsPemberiKerja)->toBe('160000.00')
        // Citra mulai 31 Oktober: gaji 100.000, bagian pekerja 124.000 dari upah sebulan penuh. Gaji hanya menutup
        // 100.000, kekurangan 24.000 ditanggung usaha (317.440 + 24.000).
        ->and($baris[$citra->Id]->GajiPokok)->toBe('100000.00')
        ->and($baris[$citra->Id]->BpjsPekerja)->toBe('100000.00')
        ->and($baris[$citra->Id]->BpjsPemberiKerja)->toBe('341440.00')
        ->and($baris[$citra->Id]->Bersih)->toBe('0.00')
        ->and(collect($baris[$citra->Id]->RincianBpjs)->firstWhere('Program', 'DitanggungUsaha')['PemberiKerja'])->toBe('24000.00')
        // Dodi berupah harian tanpa absensi: hari masuk 0, belum ada iuran.
        ->and($baris[$dodi->Id]->BpjsPekerja)->toBe('0.00');

    // Hari masuk Dodi dikoreksi 20 hari: upah 4 jt, iuran dihitung dari aturan sekarang.
    $this->put("/kelola/karyawan/gaji/{$rekap->Uuid}/baris/{$dodi->Uuid}", ['Tambahan' => '0', 'PotonganKasbon' => '0', 'PotonganLain' => '0', 'HariMasuk' => 20])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $dodiBaris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->where('IdKaryawan', $dodi->Id)->sole();
    expect($dodiBaris->BpjsPekerja)->toBe('160000.00')
        ->and($dodiBaris->BpjsPemberiKerja)->toBe('409600.00')
        ->and($dodiBaris->Bersih)->toBe('3840000.00');

    $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}")->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Baris.0.Nama', 'Ani Manajer')
        ->where('Baris.0.BpjsPekerja', '550863.00')
        ->where('Baris.0.RincianBpjs.0.Program', 'Kesehatan'));

    $kas = Akun::query()->where('KasBank', true)->orderBy('Kode')->firstOrFail();
    $beban = Akun::query()->where('Kode', '6-1000')->firstOrFail();
    $this->post("/kelola/karyawan/gaji/{$rekap->Uuid}/setujui")->assertSessionHasNoErrors();
    $this->post("/kelola/karyawan/gaji/{$rekap->Uuid}/bayar", ['Tanggal' => '2026-10-20', 'AkunKasBank' => $kas->Uuid, 'AkunBeban' => $beban->Uuid])->assertSessionHasNoErrors();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $detail = JurnalDetail::query()->where('IdJurnal', $rekap->refresh()->IdJurnal)->get();
    $bebanBpjs = Akun::query()->where('Kode', '6-1100')->sole();
    $utangBpjs = Akun::query()->where('Kode', '2-1250')->sole();
    // Usaha: 1.380.126 + 160.000 + 341.440 + 409.600. Utang = bagian usaha + bagian pekerja (850.863).
    expect(bccomp((string) $detail->where('IdAkun', $bebanBpjs->Id)->sum('Debit'), '2291166', 2))->toBe(0)
        ->and(bccomp((string) $detail->where('IdAkun', $utangBpjs->Id)->sum('Kredit'), '3142029', 2))->toBe(0)
        ->and(bccomp((string) $detail->sum('Debit'), (string) $detail->sum('Kredit'), 2))->toBe(0);
});
