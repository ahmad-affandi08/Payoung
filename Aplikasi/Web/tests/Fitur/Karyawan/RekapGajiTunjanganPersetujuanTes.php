<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Akuntansi\Model\JurnalDetail;
use App\Domain\Bersama\Dokumen\Model\RiwayatStatusDokumen;
use App\Domain\Karyawan\Aksi\AturTautanAbsen;
use App\Domain\Karyawan\Aksi\UbahStatusKaryawan;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\SatuanTarif;
use App\Domain\Karyawan\Enum\SiklusGaji;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Karyawan\Model\TunjanganKaryawan;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\TenantPengguna;
use App\Domain\Tenant\Kueri\ProfilTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * F-18 rekap gaji tahap 1 (D-376): tunjangan tetap per karyawan (per siklus ikut prorata, per hari masuk × hari masuk),
 * prorata gaji pokok per hari kalender untuk karyawan yang mulai atau berhenti kerja di tengah periode, persetujuan
 * sebelum dibayar (four-eyes adaptif D-38), dan slip gaji milik sendiri di halaman Absen (login & tautan pribadi).
 */

beforeEach(function (): void {
    // 20 Oktober 2026 pukul 10.00 WIB.
    Carbon::setTestNow(Carbon::parse('2026-10-20 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

afterEach(fn () => Carbon::setTestNow());

function AbsenHariUji(Karyawan $karyawan, int $idOutlet, string $tanggal): void
{
    Absensi::query()->create([
        'IdKaryawan' => $karyawan->Id,
        'IdOutlet' => $idOutlet,
        'TanggalBisnis' => $tanggal,
        'MasukPada' => CarbonImmutable::parse("{$tanggal} 08:00:00", 'Asia/Jakarta')->utc(),
        'KeluarPada' => CarbonImmutable::parse("{$tanggal} 16:00:00", 'Asia/Jakarta')->utc(),
    ]);
}

describe('D-376 tunjangan tetap & prorata', function (): void {
    it('formulir karyawan menyimpan tunjangan (diganti utuh) dan tanggal kerja, dengan validasi', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Tunjangan');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $ani = Karyawan::query()->create(['Nama' => 'Ani Lestari', 'GajiPokok' => '3100000', 'IdOutlet' => $k['Outlet']->Id]);
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $alamat = "/kelola/karyawan/{$ani->Uuid}";
        $isian = ['Nama' => 'Ani Lestari', 'GajiPokok' => '3100000', 'TanggalMulaiKerja' => '2026-10-11', 'TanggalBerhentiKerja' => null, 'Tunjangan' => [
            ['Nama' => 'Tunjangan jabatan', 'Dasar' => 'Tetap', 'Jumlah' => '310000'],
            ['Nama' => 'Uang makan', 'Dasar' => 'PerHariMasuk', 'Jumlah' => '25000'],
        ]];

        $this->put($alamat, [...$isian, 'TanggalBerhentiKerja' => '2026-10-01'])->assertSessionHasErrors(['TanggalBerhentiKerja' => 'Tanggal berhenti kerja tidak boleh sebelum tanggal mulai kerja.']);
        $this->put($alamat, [...$isian, 'Tunjangan' => [['Nama' => 'Bonus', 'Dasar' => 'Tetap', 'Jumlah' => '0']]])->assertSessionHasErrors('Tunjangan.0.Jumlah');
        $this->put($alamat, [...$isian, 'Tunjangan' => array_fill(0, 11, ['Nama' => 'X', 'Dasar' => 'Tetap', 'Jumlah' => '1000'])])->assertSessionHasErrors('Tunjangan');
        $this->put($alamat, $isian)->assertSessionHasNoErrors();

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(TunjanganKaryawan::query()->orderBy('Urutan')->pluck('Nama')->all())->toBe(['Tunjangan jabatan', 'Uang makan'])
            ->and($ani->refresh()->TanggalMulaiKerja?->toDateString())->toBe('2026-10-11');

        // Tanpa kunci Tunjangan = tidak diubah; daftar kosong = hapus semua.
        $this->put($alamat, ['Nama' => 'Ani Lestari', 'GajiPokok' => '3100000'])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(TunjanganKaryawan::query()->count())->toBe(2);
        $this->put($alamat, ['Nama' => 'Ani Lestari', 'Tunjangan' => []])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(TunjanganKaryawan::query()->count())->toBe(0);
    });

    it('draf: pokok & tunjangan tetap diprorata per hari kalender, tunjangan harian × hari masuk, nonaktif mengisi tanggal berhenti, jurnal memuat tunjangan', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Prorata');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $outlet = $k['Outlet']->Id;
        $ani = Karyawan::query()->create(['Nama' => 'Ani Baru Masuk', 'GajiPokok' => '3100000', 'IdOutlet' => $outlet, 'TanggalMulaiKerja' => '2026-10-11']);
        TunjanganKaryawan::query()->create(['IdKaryawan' => $ani->Id, 'Nama' => 'Tunjangan jabatan', 'Dasar' => 'Tetap', 'Jumlah' => '310000', 'Urutan' => 0]);
        TunjanganKaryawan::query()->create(['IdKaryawan' => $ani->Id, 'Nama' => 'Uang makan', 'Dasar' => 'PerHariMasuk', 'Jumlah' => '25000', 'Urutan' => 1]);
        AbsenHariUji($ani, $outlet, '2026-10-12');
        AbsenHariUji($ani, $outlet, '2026-10-13');
        $budi = Karyawan::query()->create(['Nama' => 'Budi Resign', 'GajiPokok' => '2000000', 'IdOutlet' => $outlet]);
        $citra = Karyawan::query()->create(['Nama' => 'Citra Harian', 'GajiPokok' => '100000', 'DasarGaji' => DasarGaji::PerHariMasuk, 'SiklusGaji' => SiklusGaji::Bulanan, 'IdOutlet' => $outlet]);
        TunjanganKaryawan::query()->create(['IdKaryawan' => $citra->Id, 'Nama' => 'Transport', 'Dasar' => 'PerHariMasuk', 'Jumlah' => '10000', 'Urutan' => 0]);
        TunjanganKaryawan::query()->create(['IdKaryawan' => $citra->Id, 'Nama' => 'Pulsa', 'Dasar' => 'Tetap', 'Jumlah' => '31000', 'Urutan' => 1]);
        AbsenHariUji($citra, $outlet, '2026-10-14');
        Karyawan::query()->create(['Nama' => 'Dedi Lama Keluar', 'GajiPokok' => '1000000', 'Status' => StatusKaryawan::Nonaktif, 'TanggalBerhentiKerja' => '2026-09-30']);

        // Budi dinonaktifkan 20 Oktober: tanggal berhenti terisi hari ini, tetap masuk rekap Oktober dengan gaji 20/31.
        app(UbahStatusKaryawan::class)->Jalankan($budi, StatusKaryawan::Nonaktif, $k['Pemilik']->Id);
        expect($budi->refresh()->TanggalBerhentiKerja?->toDateString())->toBe('2026-10-20');

        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $rekap = RekapGaji::query()->sole();
        $baris = RekapGajiBaris::query()->get()->keyBy('IdKaryawan');

        expect($baris)->toHaveCount(3)
            // Ani: 21 dari 31 hari. Pokok 3.100.000 × 21/31, jabatan 310.000 × 21/31, makan 25.000 × 2 hari.
            ->and($baris[$ani->Id]->HariProrata)->toBe(21)
            ->and($baris[$ani->Id]->GajiPokok)->toBe('2100000.00')
            ->and($baris[$ani->Id]->Tunjangan)->toBe('260000.00')
            // MySQL JSON menyimpan kunci terurut, jadi dibandingkan tanpa memedulikan urutan kunci.
            ->and($baris[$ani->Id]->RincianTunjangan)->toEqual([
                ['Nama' => 'Tunjangan jabatan', 'Dasar' => 'Tetap', 'Nilai' => '310000.00', 'Hari' => 21, 'Jumlah' => '210000.00'],
                ['Nama' => 'Uang makan', 'Dasar' => 'PerHariMasuk', 'Nilai' => '25000.00', 'Hari' => 2, 'Jumlah' => '50000.00'],
            ])
            ->and($baris[$ani->Id]->Bersih)->toBe('2360000.00')
            // Budi: 2.000.000 × 20/31 = 1.290.322,58 (dibulatkan sekali ke sen).
            ->and($baris[$budi->Id]->HariProrata)->toBe(20)
            ->and($baris[$budi->Id]->GajiPokok)->toBe('1290322.58')
            // Citra berupah harian: tidak diprorata, tunjangan harian ikut hari masuk.
            ->and($baris[$citra->Id]->HariProrata)->toBeNull()
            ->and($baris[$citra->Id]->GajiPokok)->toBe('100000.00')
            ->and($baris[$citra->Id]->Tunjangan)->toBe('41000.00');

        // Hari masuk Citra dikoreksi jadi 3: upah dan tunjangan transport ikut, pulsa tetap.
        $this->put("/kelola/karyawan/gaji/{$rekap->Uuid}/baris/{$citra->Uuid}", ['Tambahan' => '0', 'PotonganKasbon' => '0', 'PotonganLain' => '0', 'HariMasuk' => 3])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $citraBaris = RekapGajiBaris::query()->where('IdKaryawan', $citra->Id)->sole();
        expect($citraBaris->GajiPokok)->toBe('300000.00')
            ->and($citraBaris->Tunjangan)->toBe('61000.00')
            ->and($citraBaris->Bersih)->toBe('361000.00')
            ->and($rekap->refresh()->TotalKotor)->toBe('4011322.58');

        $this->get("/kelola/karyawan/gaji/{$rekap->Uuid}")->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Baris.0.Nama', 'Ani Baru Masuk')
            ->where('Baris.0.HariProrata', 21)
            ->where('Baris.0.Tunjangan', '260000.00')
            ->where('Baris.0.RincianTunjangan.1.Nama', 'Uang makan')
            ->where('Izin.Setujui', true));

        $kas = Akun::query()->where('KasBank', true)->orderBy('Kode')->firstOrFail();
        $beban = Akun::query()->where('Kode', '6-1000')->firstOrFail();
        $this->post("/kelola/karyawan/gaji/{$rekap->Uuid}/setujui")->assertSessionHasNoErrors();
        $this->post("/kelola/karyawan/gaji/{$rekap->Uuid}/bayar", ['Tanggal' => '2026-10-20', 'AkunKasBank' => $kas->Uuid, 'AkunBeban' => $beban->Uuid])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        // Beban gaji = Σ kotor termasuk tunjangan, jurnal seimbang.
        $detail = JurnalDetail::query()->where('IdJurnal', $rekap->refresh()->IdJurnal)->get();
        expect((string) $detail->where('IdAkun', $beban->Id)->sum('Debit'))->toBe('4011322.58')
            ->and(bccomp((string) $detail->sum('Debit'), (string) $detail->sum('Kredit'), 2))->toBe(0);
    });

    it('jadwal di luar masa kerja bukan hari tidak masuk, dan potongan persen memakai gaji prorata', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Berhenti');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $outlet = $k['Outlet']->Id;
        $jadwalkan = function (Karyawan $orang, array $tanggal) use ($outlet): void {
            foreach ($tanggal as $hari) {
                JadwalKerja::query()->create(['IdKaryawan' => $orang->Id, 'IdOutlet' => $outlet, 'Tanggal' => $hari, 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
            }
        };
        $eka = Karyawan::query()->create(['Nama' => 'Eka Berhenti', 'GajiPokok' => '3100000', 'IdOutlet' => $outlet, 'Status' => StatusKaryawan::Nonaktif, 'TanggalBerhentiKerja' => '2026-10-10', 'PotonganTidakMasukPerHari' => '10000']);
        $jadwalkan($eka, ['2026-10-08', '2026-10-09', '2026-10-12', '2026-10-15']);
        AbsenHariUji($eka, $outlet, '2026-10-08');
        $fajar = Karyawan::query()->create(['Nama' => 'Fajar Baru', 'GajiPokok' => '3100000', 'IdOutlet' => $outlet, 'TanggalMulaiKerja' => '2026-10-11', 'PotonganTidakMasukPerHari' => '100', 'SatuanPotonganTidakMasuk' => SatuanTarif::Persen]);
        $jadwalkan($fajar, ['2026-10-05', '2026-10-12', '2026-10-13']);
        AbsenHariUji($fajar, $outlet, '2026-10-12');

        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $baris = RekapGajiBaris::query()->get()->keyBy('IdKaryawan');

        // Eka: hanya 9 Oktober yang alpa. 12 dan 15 sesudah berhenti.
        expect($baris[$eka->Id]->HariTidakMasuk)->toBe(1)
            ->and($baris[$eka->Id]->PotonganTidakMasuk)->toBe('10000.00')
            // Fajar: 5 Oktober sebelum mulai. Upah sehari = 2.100.000 ÷ 2 hari berjadwal dalam masa kerja.
            ->and($baris[$fajar->Id]->HariTidakMasuk)->toBe(1)
            ->and($baris[$fajar->Id]->PotonganTidakMasuk)->toBe('1050000.00')
            ->and($baris[$fajar->Id]->Bersih)->toBe('1050000.00');
    });
});

describe('D-376 persetujuan rekap gaji', function (): void {
    it('bayar wajib disetujui, pembuat tidak menyetujui sendiri bila ada penyetuju lain, Akuntan tanpa izin setujui, disetujui terkunci, bisa dikembalikan ke draf', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Setujui Gaji');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $sari = Karyawan::query()->create(['Nama' => 'Sari', 'GajiPokok' => '2500000', 'IdOutlet' => $k['Outlet']->Id]);
        $admin = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Admin);
        $akuntan = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Akuntan);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $kas = Akun::query()->where('KasBank', true)->orderBy('Kode')->firstOrFail();
        $beban = Akun::query()->where('Kode', '6-1000')->firstOrFail();
        $bayar = ['Tanggal' => '2026-10-20', 'AkunKasBank' => $kas->Uuid, 'AkunBeban' => $beban->Uuid];

        BantuanOrganisasi::Masuk($this, $admin, $k['Tenant']->Id);
        $this->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $rekap = RekapGaji::query()->sole();
        $alamat = "/kelola/karyawan/gaji/{$rekap->Uuid}";

        $this->post("{$alamat}/bayar", $bayar)->assertSessionHasErrors(['Umum' => 'Setujui rekap gaji dulu sebelum dibayar.']);
        $this->post("{$alamat}/setujui")->assertSessionHasErrors(['Umum' => 'Rekap ini Anda buat sendiri. Minta Pemilik atau Admin lain menyetujuinya.']);
        BantuanOrganisasi::Masuk($this, $akuntan, $k['Tenant']->Id)->post("{$alamat}/setujui")->assertForbidden();
        BantuanOrganisasi::Masuk($this, $akuntan, $k['Tenant']->Id)->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('Izin.Setujui', false));

        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id)->post("{$alamat}/setujui")->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($rekap->refresh()->Status)->toBe(StatusRekapGaji::Disetujui)
            ->and($rekap->DisetujuiOleh)->toBe($k['Pemilik']->Id);
        $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('Rekap.Status', 'Disetujui')->whereType('Rekap.DisetujuiOleh', 'string'));

        // Disetujui terkunci dari ubahan.
        BantuanOrganisasi::Masuk($this, $admin, $k['Tenant']->Id)->put("{$alamat}/baris/{$sari->Uuid}", ['Tambahan' => '100000', 'PotonganKasbon' => '0', 'PotonganLain' => '0'])
            ->assertSessionHasErrors(['Umum' => 'Rekap gaji sudah disetujui. Kembalikan ke draf dulu untuk mengubahnya.']);
        $this->delete($alamat)->assertSessionHasErrors('Umum');

        // Kembali ke draf, lalu bisa diubah. Setujui lagi oleh Pemilik, lalu dibayar Akuntan.
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id)->post("{$alamat}/kembalikan")->assertSessionHasNoErrors();
        BantuanOrganisasi::Masuk($this, $admin, $k['Tenant']->Id)->put("{$alamat}/baris/{$sari->Uuid}", ['Tambahan' => '100000', 'PotonganKasbon' => '0', 'PotonganLain' => '0'])->assertSessionHasNoErrors();
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id)->post("{$alamat}/setujui")->assertSessionHasNoErrors();
        BantuanOrganisasi::Masuk($this, $akuntan, $k['Tenant']->Id)->post("{$alamat}/bayar", $bayar)->assertSessionHasNoErrors();
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id)->post("{$alamat}/kembalikan")->assertSessionHasErrors(['Umum' => 'Rekap gaji yang sudah dibayar tidak bisa dikembalikan ke draf.']);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($rekap->refresh()->Status)->toBe(StatusRekapGaji::Dibayar)
            ->and(RiwayatStatusDokumen::query()->where('JenisDokumen', 'RekapGaji')->orderBy('Id')->get()->map(fn ($r): string => "{$r->StatusDari}>{$r->StatusKe}")->all())
            ->toBe(['Draf>Disetujui', 'Disetujui>Draf', 'Draf>Disetujui', 'Disetujui>Dibayar']);
    });

    it('penyetuju tunggal (Admin tanpa Pemilik lain yang aktif) boleh menyetujui rekap buatannya sendiri', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Penyetuju Tunggal');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        Karyawan::query()->create(['Nama' => 'Tono', 'GajiPokok' => '2000000', 'IdOutlet' => $k['Outlet']->Id]);
        // Pemilik dikeluarkan dari daftar anggota aktif supaya Admin menjadi satu-satunya penyetuju.
        $admin = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Admin);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        TenantPengguna::query()->where('IdTenant', $k['Tenant']->Id)->where('IdPengguna', $k['Pemilik']->Id)->update(['Pemilik' => false, 'Status' => 'Nonaktif']);

        BantuanOrganisasi::Masuk($this, $admin, $k['Tenant']->Id)->post('/kelola/karyawan/gaji', ['Periode' => '2026-10'])->assertRedirect();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $rekap = RekapGaji::query()->sole();
        $this->post("/kelola/karyawan/gaji/{$rekap->Uuid}/setujui")->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($rekap->refresh()->Status)->toBe(StatusRekapGaji::Disetujui);
    });
});

describe('D-376 slip gaji di halaman Absen', function (): void {
    it('karyawan hanya melihat slip rekap yang sudah dibayar dan barisnya sendiri, lewat login maupun tautan pribadi', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Slip Saya');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $akun = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Karyawan);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $rina = Karyawan::query()->create(['Nama' => 'Rina', 'IdOutlet' => $k['Outlet']->Id, 'IdPengguna' => $akun->Id]);
        $joko = Karyawan::query()->create(['Nama' => 'Joko', 'IdOutlet' => $k['Outlet']->Id, 'IkutAbsensi' => false]);
        $buatRekap = function (string $periode, StatusRekapGaji $status, array $karyawan): RekapGaji {
            $awal = CarbonImmutable::parse("{$periode}-01");
            $rekap = RekapGaji::query()->create(['Periode' => $periode, 'Siklus' => SiklusGaji::Bulanan, 'TanggalMulai' => $awal->toDateString(), 'TanggalSelesai' => $awal->endOfMonth()->toDateString(), 'Status' => $status, 'TotalKotor' => '9000000', 'TotalBersih' => '9000000', 'TanggalBayar' => $status === StatusRekapGaji::Dibayar ? $awal->endOfMonth()->toDateString() : null]);

            foreach ($karyawan as $x) {
                RekapGajiBaris::query()->create(['IdRekapGaji' => $rekap->Id, 'IdKaryawan' => $x->Id, 'GajiPokok' => '3000000', 'Komisi' => '0', 'Tambahan' => '0', 'PotonganKasbon' => '0', 'PotonganLain' => '0', 'Bersih' => '3000000']);
            }

            return $rekap;
        };
        $september = $buatRekap('2026-09', StatusRekapGaji::Dibayar, [$rina, $joko]);
        $agustusJoko = $buatRekap('2026-08', StatusRekapGaji::Dibayar, [$joko]);
        $oktober = $buatRekap('2026-10', StatusRekapGaji::Disetujui, [$rina]);

        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);
        $this->get('/kelola/absen')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->has('SlipGaji', 1)
            ->where('SlipGaji.0.UuidRekap', $september->Uuid)
            ->where('SlipGaji.0.LabelPeriode', 'September 2026')
            ->where('SlipGaji.0.Bersih', '3000000.00'));
        $this->get("/kelola/absen/slip/{$september->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->component('Kelola/Absen/Slip')
            ->has('Baris', 1)
            ->where('Baris.0.Nama', 'Rina')
            ->missing('Rekap.TotalBersih')
            ->missing('Rekap.TotalKotor')
            ->where('AlamatKembali', '/kelola/absen'));
        // Rekap yang belum dibayar dan rekap tanpa dirinya = 404.
        $this->get("/kelola/absen/slip/{$oktober->Uuid}")->assertNotFound();
        $this->get("/kelola/absen/slip/{$agustusJoko->Uuid}")->assertNotFound();

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $token = app(AturTautanAbsen::class)->Jalankan($joko, true, $k['Pemilik']->Id);
        $slug = app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id);
        auth()->logout();
        $this->get("/{$slug}/absen/{$token}")->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->has('SlipGaji', 2)->where('SlipGaji.0.UuidRekap', $september->Uuid));
        $this->get("/{$slug}/absen/{$token}/slip/{$agustusJoko->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->component('Publik/SlipGaji')
            ->where('Baris.0.Nama', 'Joko')
            ->missing('Rekap.TotalBersih'));
        $this->get("/{$slug}/absen/{$token}/slip/{$oktober->Uuid}")->assertNotFound();
    });
});

describe('D-379 slip gaji dari menu akun', function (): void {
    it('Manajer yang tidak ikut absensi melihat slip dibayar miliknya di /kelola/slip-gaji. Akun tanpa data karyawan tidak', function (): void {
        $k = BantuanPenjualan::Siapkan($this, 'Kedai Slip Manajer');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $akun = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::ManajerOutlet);
        $admin = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Admin);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $dimas = Karyawan::query()->create(['Nama' => 'Dimas Manajer', 'IdOutlet' => $k['Outlet']->Id, 'IdPengguna' => $akun->Id, 'IkutAbsensi' => false]);
        $sari = Karyawan::query()->create(['Nama' => 'Sari Kasir', 'IdOutlet' => $k['Outlet']->Id]);
        $buatRekap = function (string $periode, StatusRekapGaji $status, array $karyawan): RekapGaji {
            $awal = CarbonImmutable::parse("{$periode}-01");
            $rekap = RekapGaji::query()->create(['Periode' => $periode, 'Siklus' => SiklusGaji::Bulanan, 'TanggalMulai' => $awal->toDateString(), 'TanggalSelesai' => $awal->endOfMonth()->toDateString(), 'Status' => $status, 'TotalKotor' => '9000000', 'TotalBersih' => '9000000', 'TanggalBayar' => $status === StatusRekapGaji::Dibayar ? $awal->endOfMonth()->toDateString() : null]);

            foreach ($karyawan as $x) {
                RekapGajiBaris::query()->create(['IdRekapGaji' => $rekap->Id, 'IdKaryawan' => $x->Id, 'GajiPokok' => '6000000', 'Komisi' => '0', 'Tambahan' => '0', 'PotonganKasbon' => '0', 'PotonganLain' => '0', 'Bersih' => '6000000']);
            }

            return $rekap;
        };
        $september = $buatRekap('2026-09', StatusRekapGaji::Dibayar, [$dimas, $sari]);
        $agustusSari = $buatRekap('2026-08', StatusRekapGaji::Dibayar, [$sari]);
        $oktober = $buatRekap('2026-10', StatusRekapGaji::Disetujui, [$dimas]);

        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);
        // Tidak ikut absensi: halaman Absen tidak ada, tetapi slip gaji tetap bisa dilihat.
        $this->get('/kelola/absen')->assertNotFound();
        $this->get('/kelola/slip-gaji')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->component('Kelola/SlipGaji/Saya')
            ->where('SlipSaya', true)
            ->where('NamaKaryawan', 'Dimas Manajer')
            ->has('Slip', 1)
            ->where('Slip.0.UuidRekap', $september->Uuid)
            ->where('Slip.0.Bersih', '6000000.00'));
        $this->get("/kelola/slip-gaji/{$september->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->component('Kelola/Absen/Slip')
            ->has('Baris', 1)
            ->where('Baris.0.Nama', 'Dimas Manajer')
            ->missing('Rekap.TotalBersih')
            ->where('AlamatKembali', '/kelola/slip-gaji')
            ->where('LabelKembali', 'Kembali ke slip gaji saya'));
        // Belum dibayar, atau slip orang lain = 404.
        $this->get("/kelola/slip-gaji/{$oktober->Uuid}")->assertNotFound();
        $this->get("/kelola/slip-gaji/{$agustusSari->Uuid}")->assertNotFound();

        // Akun tanpa data karyawan: tanpa menu dan halamannya 404.
        BantuanOrganisasi::Masuk($this, $admin, $k['Tenant']->Id);
        $this->get('/kelola/karyawan/gaji')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('SlipSaya', false));
        $this->get('/kelola/slip-gaji')->assertNotFound();
    });
});
