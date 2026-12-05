<?php

declare(strict_types=1);

use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Karyawan\Aksi\KelolaTukarShift;
use App\Domain\Karyawan\Enum\KonfirmasiJadwal;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Kueri\JadwalSaya;
use App\Domain\Karyawan\Model\AturanKehadiran;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KebutuhanStaf;
use App\Domain\Karyawan\Model\KetersediaanKaryawan;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\Pengguna;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;
use Tests\TestCase;

/*
 * F-18 jadwal kerja profesional (D-361): draf lalu terbit, konfirmasi karyawan (terima/tolak beralasan), shift kosong yang
 * diambil karyawan dan disetujui pengelola, waktu rutin tidak bisa kerja, susun otomatis sebagai draf, aturan jadwal,
 * dan isolasi tenant.
 */

beforeEach(function (): void {
    // Senin 21 September 2026 pukul 10.00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-09-21 03:00:00', 'UTC'));
    BantuanPendaftaran::SiapkanPrasyarat();
    Mail::fake();
});

/**
 * Tenant dengan pemilik yang sedang masuk, karyawan berakun Rina (ikut absensi) dan Dimas di outlet utama.
 *
 * @return array{0: array<string, mixed>, 1: Karyawan, 2: Karyawan, 3: Pengguna}
 */
function SiapkanJadwalD361(TestCase $tes, string $nama = 'Kedai Jadwal Profesional'): array
{
    $k = BantuanPenjualan::Siapkan($tes, $nama);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $akun = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Karyawan);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rina = Karyawan::query()->create(['Nama' => 'Rina Kartika Sari', 'IdOutlet' => $k['Outlet']->Id, 'IdPengguna' => $akun->Id, 'GajiPokok' => '3460000']);
    $dimas = Karyawan::query()->create(['Nama' => 'Dimas Pratama', 'IdOutlet' => $k['Outlet']->Id]);
    BantuanPersediaan::MasukSebagai($tes, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    return [$k, $rina->refresh(), $dimas->refresh(), $akun];
}

/** @param  array<string, mixed>  $k */
function SimpanSelD361(TestCase $tes, array $k, Karyawan $orang, string $tanggal, array $shift): void
{
    $tes->put('/kelola/karyawan/jadwal', ['UuidOutlet' => $k['Outlet']->Uuid, 'Senin' => '2026-09-21', 'Sel' => [
        ['UuidKaryawan' => $orang->Uuid, 'Tanggal' => $tanggal, 'Shift' => $shift],
    ]])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
}

describe('draf lalu terbit', function (): void {
    it('bawaan mati: jadwal langsung terbit seperti sebelumnya', function (): void {
        [$k, $rina] = SiapkanJadwalD361($this);
        SimpanSelD361($this, $k, $rina, '2026-09-22', [['JamMulai' => '08:00', 'JamSelesai' => '16:00']]);

        expect(JadwalKerja::query()->sole()->Draf)->toBeFalse();
    });

    it('saklar menyala: simpan jadi draf, tidak terlihat karyawan, terbit lewat tombol, lalu terlihat dan diaudit', function (): void {
        [$k, $rina] = SiapkanJadwalD361($this);
        AturanKehadiran::query()->create(['JadwalPerluTerbit' => true]);
        SimpanSelD361($this, $k, $rina, '2026-09-22', [['JamMulai' => '08:00', 'JamSelesai' => '16:00']]);

        expect(JadwalKerja::query()->sole()->Draf)->toBeTrue()
            ->and(app(JadwalSaya::class)->Ambil($rina)['Shift'])->toBe([]);
        $this->get('/kelola/karyawan/jadwal?minggu=2026-09-21')->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Jadwal.JumlahDraf', 1)
            ->where('Jadwal.Aturan.JadwalPerluTerbit', true));

        $this->post('/kelola/karyawan/jadwal/terbitkan', ['UuidOutlet' => $k['Outlet']->Uuid, 'Senin' => '2026-09-21'])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect(JadwalKerja::query()->sole()->Draf)->toBeFalse()
            ->and(app(JadwalSaya::class)->Ambil($rina)['Shift'])->toHaveCount(1)
            ->and(LogAudit::query()->where('Peristiwa', 'jadwal-kerja.terbit')->count())->toBe(1);
    });

    it('saklar menyala: shift hari ini tetap langsung berlaku supaya absensi yang berjalan tidak kehilangan jadwal', function (): void {
        [$k, $rina] = SiapkanJadwalD361($this);
        AturanKehadiran::query()->create(['JadwalPerluTerbit' => true]);
        SimpanSelD361($this, $k, $rina, '2026-09-21', [['JamMulai' => '08:00', 'JamSelesai' => '16:00']]);

        expect(JadwalKerja::query()->sole()->Draf)->toBeFalse();
    });

    it('salin minggu lalu tidak menerbitkan draf minggu lalu', function (): void {
        [$k, $rina, $dimas] = SiapkanJadwalD361($this);
        JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-15', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Draf' => true]);
        JadwalKerja::query()->create(['IdKaryawan' => $dimas->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-15', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);

        $this->post('/kelola/karyawan/jadwal/salin', ['UuidOutlet' => $k['Outlet']->Uuid, 'Senin' => '2026-09-21'])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect(JadwalKerja::query()->where('Tanggal', '2026-09-22')->pluck('IdKaryawan')->all())->toBe([$dimas->Id]);
    });

    it('mengubah jam shift terbit menghapus jawaban karyawan karena jamnya sudah lain', function (): void {
        [$k, $rina] = SiapkanJadwalD361($this);
        SimpanSelD361($this, $k, $rina, '2026-09-22', [['JamMulai' => '08:00', 'JamSelesai' => '16:00']]);
        JadwalKerja::query()->sole()->forceFill(['Konfirmasi' => KonfirmasiJadwal::Diterima, 'DikonfirmasiPada' => now()])->save();
        SimpanSelD361($this, $k, $rina, '2026-09-22', [['JamMulai' => '08:00', 'JamSelesai' => '17:00']]);

        expect(JadwalKerja::query()->sole()->Konfirmasi)->toBeNull();
    });
});

describe('konfirmasi karyawan', function (): void {
    it('karyawan menerima, menolak dengan alasan wajib, lalu pengelola melihatnya di jadwal dan Kotak Tindakan', function (): void {
        [$k, $rina, , $akun] = SiapkanJadwalD361($this);
        $shift = JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-23', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);

        $this->postJson("/kelola/absen/jadwal/{$shift->Uuid}/konfirmasi", ['Terima' => true])->assertOk()->assertJsonPath('Konfirmasi', 'Diterima');
        $this->postJson("/kelola/absen/jadwal/{$shift->Uuid}/konfirmasi", ['Terima' => false, 'Alasan' => ''])->assertStatus(422);
        $this->postJson("/kelola/absen/jadwal/{$shift->Uuid}/konfirmasi", ['Terima' => false, 'Alasan' => 'Anak sakit, harus ke dokter'])->assertOk();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect($shift->refresh()->Konfirmasi)->toBe(KonfirmasiJadwal::Ditolak)
            ->and($shift->AlasanTolak)->toBe('Anak sakit, harus ke dokter')
            ->and(LogAudit::query()->where('Peristiwa', 'jadwal-kerja.konfirmasi')->count())->toBe(2);

        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
        $this->get('/kelola/karyawan/jadwal?minggu=2026-09-21')->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Jadwal.Baris.1.Jadwal.2026-09-23.0.Konfirmasi', 'Ditolak')
            ->where('Jadwal.Baris.1.Jadwal.2026-09-23.0.AlasanTolak', 'Anak sakit, harus ke dokter'));
        $this->get('/kelola/tindakan')->assertInertia(fn (AssertableInertia $h) => $h->where('Butir', fn ($butir): bool => collect($butir)->contains(fn ($b): bool => $b['Kunci'] === 'karyawan.shift-ditolak' && $b['Jumlah'] === 1)));
    });

    it('shift yang ditolak lalu ditukar ke rekan kehilangan jawaban lama dan butir Kotak Tindakan padam', function (): void {
        [$k, $rina, $dimas] = SiapkanJadwalD361($this);
        $shift = JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-24', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Konfirmasi' => KonfirmasiJadwal::Ditolak, 'AlasanTolak' => 'Urusan keluarga']);
        $tukar = app(KelolaTukarShift::class);
        $p = $tukar->Ajukan($rina, $shift->Uuid, $dimas->Uuid, null, '');
        $tukar->Tanggapi($dimas, $p->Uuid, true);
        $this->post("/kelola/karyawan/jadwal/tukar-shift/{$p->Uuid}/putuskan", ['Setuju' => true])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect($shift->refresh()->IdKaryawan)->toBe($dimas->Id)
            ->and([$shift->Konfirmasi, $shift->AlasanTolak])->toBe([null, null]);
        $this->get('/kelola/tindakan')->assertInertia(fn (AssertableInertia $h) => $h->where('Butir', fn ($butir): bool => ! collect($butir)->contains(fn ($b): bool => $b['Kunci'] === 'karyawan.shift-ditolak')));
    });

    it('shift orang lain, shift draf, dan shift yang sudah lewat tidak bisa dijawab', function (): void {
        [$k, $rina, $dimas, $akun] = SiapkanJadwalD361($this);
        $milikDimas = JadwalKerja::query()->create(['IdKaryawan' => $dimas->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-23', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
        $draf = JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-24', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Draf' => true]);
        $lewat = JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-20', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);

        foreach ([$milikDimas, $draf, $lewat] as $jadwal) {
            $this->postJson("/kelola/absen/jadwal/{$jadwal->Uuid}/konfirmasi", ['Terima' => true])->assertStatus(422);
        }
    });
});

describe('shift kosong', function (): void {
    it('pengelola membuat, karyawan mengambil, rekan lain tidak bisa mengambil yang sama, disetujui jadi jadwal terbit', function (): void {
        [$k, $rina, , $akun] = SiapkanJadwalD361($this);
        AturanKehadiran::query()->create(['JadwalPerluTerbit' => true]);
        $this->post('/kelola/karyawan/jadwal/shift-kosong', [
            'UuidOutlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-09-26', 'JamMulai' => '17:00', 'JamSelesai' => '22:00', 'Jumlah' => 2, 'Catatan' => 'Malam Minggu ramai',
        ])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $kosong = ShiftTerbuka::query()->orderBy('Id')->get();
        expect($kosong)->toHaveCount(2);

        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);
        $this->get('/kelola/absen')->assertInertia(fn (AssertableInertia $h) => $h->has('JadwalSaya.ShiftTerbuka', 2));
        $this->postJson("/kelola/absen/shift-kosong/{$kosong[0]->Uuid}/ambil")->assertOk()->assertJsonPath('Status', 'Diajukan');
        $this->postJson("/kelola/absen/shift-kosong/{$kosong[0]->Uuid}/ambil")->assertStatus(422);

        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
        $this->get('/kelola/tindakan')->assertInertia(fn (AssertableInertia $h) => $h->where('Butir', fn ($butir): bool => collect($butir)->contains(fn ($b): bool => $b['Kunci'] === 'karyawan.shift-kosong-diambil')));
        $this->post("/kelola/karyawan/jadwal/shift-kosong/{$kosong[0]->Uuid}/putuskan", ['Setuju' => true])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        $jadwal = JadwalKerja::query()->where('IdKaryawan', $rina->Id)->sole();
        expect($kosong[0]->refresh()->Status)->toBe(StatusShiftTerbuka::Terisi)
            ->and($kosong[0]->IdJadwalKerja)->toBe($jadwal->Id)
            ->and([$jadwal->Tanggal->toDateString(), $jadwal->JamMulai, $jadwal->JamSelesai, $jadwal->Draf])->toBe(['2026-09-26', '17:00', '22:00', false])
            ->and(LogAudit::query()->where('Peristiwa', 'shift-terbuka.setujui')->count())->toBe(1);
    });

    it('ditolak kembali terbuka, dibatalkan tidak bisa diambil, tanggal lewat ditolak, bentrok dengan shift sendiri ditolak saat disetujui', function (): void {
        [$k, $rina, , $akun] = SiapkanJadwalD361($this);
        $this->post('/kelola/karyawan/jadwal/shift-kosong', ['UuidOutlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-09-20', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Jumlah' => 1])->assertSessionHasErrors('Tanggal');
        $this->post('/kelola/karyawan/jadwal/shift-kosong', ['UuidOutlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-09-24', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Jumlah' => 2])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        [$satu, $dua] = ShiftTerbuka::query()->orderBy('Id')->get()->all();
        JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-24', 'JamMulai' => '12:00', 'JamSelesai' => '20:00']);

        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);
        $this->postJson("/kelola/absen/shift-kosong/{$satu->Uuid}/ambil")->assertOk();
        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
        $this->post("/kelola/karyawan/jadwal/shift-kosong/{$satu->Uuid}/putuskan", ['Setuju' => true])->assertSessionHasErrors();
        $this->post("/kelola/karyawan/jadwal/shift-kosong/{$satu->Uuid}/putuskan", ['Setuju' => false])->assertSessionHasNoErrors();
        $this->post("/kelola/karyawan/jadwal/shift-kosong/{$dua->Uuid}/batal")->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        expect($satu->refresh()->Status)->toBe(StatusShiftTerbuka::Terbuka)
            ->and($satu->IdKaryawanPengaju)->toBeNull()
            ->and($dua->refresh()->Status)->toBe(StatusShiftTerbuka::Dibatalkan);
        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);
        $this->postJson("/kelola/absen/shift-kosong/{$dua->Uuid}/ambil")->assertStatus(422);
    });

    it('tanpa izin karyawan.kelola tidak bisa membuat shift kosong', function (): void {
        [$k] = SiapkanJadwalD361($this);
        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Kasir);
        $this->post('/kelola/karyawan/jadwal/shift-kosong', ['UuidOutlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-09-24', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Jumlah' => 1])->assertForbidden();
    });

    it('isolasi tenant: shift kosong tenant lain tidak bisa diputuskan atau dibatalkan', function (): void {
        [$k] = SiapkanJadwalD361($this);
        $this->post('/kelola/karyawan/jadwal/shift-kosong', ['UuidOutlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-09-24', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Jumlah' => 1])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $milikA = ShiftTerbuka::query()->sole();

        [$b] = SiapkanJadwalD361($this, 'Kedai Lain Tenant B');
        $this->post("/kelola/karyawan/jadwal/shift-kosong/{$milikA->Uuid}/batal")->assertSessionHasErrors('Umum');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($milikA->refresh()->Status)->toBe(StatusShiftTerbuka::Terbuka)
            ->and($b['Tenant']->Id)->not->toBe($k['Tenant']->Id);
    });
});

describe('waktu tidak bisa kerja', function (): void {
    it('karyawan menyimpan daftar yang menggantikan daftar lama, jam tidak sah ditolak, pengelola melihatnya di jadwal', function (): void {
        [$k, $rina, , $akun] = SiapkanJadwalD361($this);
        BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);

        $this->putJson('/kelola/absen/ketersediaan', ['Baris' => [
            ['HariKe' => 2, 'JamMulai' => '08:00', 'JamSelesai' => '12:00', 'Catatan' => 'Kuliah'],
            ['HariKe' => 5, 'JamMulai' => null, 'JamSelesai' => null, 'Catatan' => null],
        ]])->assertOk()->assertJsonPath('Jumlah', 2);
        $this->putJson('/kelola/absen/ketersediaan', ['Baris' => [['HariKe' => 2, 'JamMulai' => '12:00', 'JamSelesai' => '08:00']]])->assertStatus(422);
        $this->putJson('/kelola/absen/ketersediaan', ['Baris' => [['HariKe' => 3, 'JamMulai' => '08:00', 'JamSelesai' => null]]])->assertStatus(422);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(KetersediaanKaryawan::query()->where('IdKaryawan', $rina->Id)->count())->toBe(2);

        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Pemilik);
        $this->get('/kelola/karyawan/jadwal?minggu=2026-09-21')->assertInertia(fn (AssertableInertia $h) => $h
            ->has('Jadwal.Baris.1.TidakBisa', 2)
            ->where('Jadwal.Baris.1.TidakBisa.0.Catatan', 'Kuliah'));
    });
});

describe('susun otomatis', function (): void {
    it('mengisi kebutuhan staf sebagai draf, hanya hari ini dan sesudahnya, menghindari waktu tidak bisa', function (): void {
        // Rabu 23 September: Senin dan Selasa sudah lewat.
        $this->travelTo(CarbonImmutable::parse('2026-09-23 03:00:00', 'UTC'));
        [$k, $rina, $dimas] = SiapkanJadwalD361($this);
        foreach ([1, 3, 4] as $hari) {
            KebutuhanStaf::query()->create(['IdOutlet' => $k['Outlet']->Id, 'HariKe' => $hari, 'JamMulai' => '10:00', 'JamSelesai' => '14:00', 'Minimal' => 1]);
        }
        KetersediaanKaryawan::query()->create(['IdKaryawan' => $dimas->Id, 'HariKe' => 3, 'JamMulai' => null, 'JamSelesai' => null]);

        $this->post('/kelola/karyawan/jadwal/susun-otomatis', ['UuidOutlet' => $k['Outlet']->Uuid, 'Senin' => '2026-09-21'])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $jadwal = JadwalKerja::query()->orderBy('Tanggal')->get();

        expect($jadwal->map(fn (JadwalKerja $j): string => $j->Tanggal->toDateString())->all())->toBe(['2026-09-23', '2026-09-24'])
            ->and($jadwal->every(fn (JadwalKerja $j): bool => $j->Draf))->toBeTrue()
            ->and($jadwal[0]->IdKaryawan)->toBe($rina->Id)
            ->and(LogAudit::query()->where('Peristiwa', 'jadwal-kerja.susun-otomatis')->count())->toBe(1);
    });

    it('tanpa kebutuhan staf dan tanpa transaksi per staf ditolak dengan petunjuk', function (): void {
        [$k] = SiapkanJadwalD361($this);
        $this->post('/kelola/karyawan/jadwal/susun-otomatis', ['UuidOutlet' => $k['Outlet']->Uuid, 'Senin' => '2026-09-21'])->assertSessionHasErrors('Umum');
    });
});

describe('aturan jadwal dan data pembanding', function (): void {
    it('aturan baru tersimpan, kosong berarti tanpa batas, target di atas 100 ditolak', function (): void {
        [$k] = SiapkanJadwalD361($this);
        $dasar = ['WajibJadwal' => false, 'MasukPalingAwalMenit' => 60, 'ToleransiTerlambatMenit' => 5, 'ToleransiPulangCepatMenit' => 5, 'LemburSetelahMenit' => 30, 'PengingatShiftAktif' => false, 'PengingatShiftMenitSebelum' => 30, 'PeringatanPengelolaAktif' => false, 'PeringatanPengelolaSetelahMenit' => 15];

        $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'TargetPersenBiayaStaf' => '150'])->assertSessionHasErrors('TargetPersenBiayaStaf');
        $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'BatasJamMingguan' => null, 'JedaIstirahatMinimalJam' => 10, 'JadwalPerluTerbit' => true, 'TargetPersenBiayaStaf' => '22.5', 'TransaksiPerStafPerJam' => 15])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $aturan = AturanKehadiran::query()->sole();

        expect([$aturan->BatasJamMingguan, $aturan->JedaIstirahatMinimalJam, $aturan->JadwalPerluTerbit, (string) $aturan->TargetPersenBiayaStaf, $aturan->TransaksiPerStafPerJam])
            ->toBe([null, 10, true, '22.50', 15]);
    });

    it('pengguna yang tidak memegang outlet mana pun tetap bisa membuka halaman jadwal (keadaan kosong)', function (): void {
        [$k] = SiapkanJadwalD361($this);
        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Supervisor, false);
        $this->get('/kelola/karyawan/jadwal')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Jadwal', null)
            ->where('Penjualan', null)
            ->has('HariIni'));
    });

    it('upah sejam untuk perkiraan biaya hanya terkirim bagi yang boleh mengelola gaji', function (): void {
        [$k] = SiapkanJadwalD361($this);
        $this->get('/kelola/karyawan/jadwal?minggu=2026-09-21')->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Izin.Gaji', true)
            ->where('Jadwal.Baris.1.UpahSejam', '20000.00')
            ->has('Penjualan.PerkiraanHarian'));

        // Supervisor boleh melihat jadwal tetapi tidak mengelola gaji.
        BantuanPersediaan::MasukSebagai($this, $k['Tenant']->Id, PeranTenantBawaan::Supervisor);
        $this->get('/kelola/karyawan/jadwal?minggu=2026-09-21')->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Izin.Gaji', false)
            ->where('Jadwal.Baris.1.UpahSejam', null));
    });
});
