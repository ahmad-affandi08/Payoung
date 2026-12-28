<?php

declare(strict_types=1);

use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Aksi\AturTautanAbsen;
use App\Domain\Karyawan\Aksi\TinjauWajahKaryawan;
use App\Domain\Karyawan\Aksi\UbahStatusKaryawan;
use App\Domain\Karyawan\Enum\JenisCuti;
use App\Domain\Karyawan\Enum\StatusCuti;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Enum\StatusWajahKaryawan;
use App\Domain\Karyawan\Layanan\PenutupAbsensiOtomatis;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\AturanKehadiran;
use App\Domain\Karyawan\Model\CutiKaryawan;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\PermintaanKoreksiAbsensi;
use App\Domain\Karyawan\Model\ShiftKerja;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Karyawan\Model\WajahKaryawan;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Tenant\Kueri\ProfilTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Akuntansi\BantuanJurnal;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;
use Tests\TestCase;

/*
 * F-18 bagian 4 (D-37, D-180): absensi web dari HP pribadi setelah login. Daftar wajah sekali (persetujuan PDP), absen
 * masuk/keluar dengan wajah yang cocok (selalu ditolak bila tidak cocok); lokasi yang janggal tetap tercatat dan
 * ditandai "perlu dicek", kecuali aturan tolak-di-luar-radius menyala.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00:00', 'Asia/Jakarta'));
});

/** Sidik wajah uji: 128 bilangan bulat; [geser] menghasilkan wajah yang berbeda. */
function SidikWajahUji(int $geser = 0): array
{
    return array_map(fn (int $i): int => (int) round(1000 * sin(($i + $geser * 37) * 0.7)), range(0, 127));
}

function SwafotoAbsenWebUji(): string
{
    return base64_encode("\xFF\xD8\xFF\xE0".str_repeat('a', 200));
}

/**
 * Karyawan yang sudah login (peran Karyawan, tanpa izin back-office) di tenant uji dengan satu outlet ber-lokasi.
 *
 * @return array{0: array<string, mixed>, 1: Karyawan, 2: string, 3: Pengguna} [konteks, karyawan, alamat absen, akun]
 */
function SiapkanAbsensiWeb(TestCase $tes, bool $wajahDisetujui = true): array
{
    $k = BantuanPenjualan::Siapkan($tes, 'Kedai Absen Web');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $k['Outlet']->forceFill(['Lintang' => '-7.5560000', 'Bujur' => '110.8310000', 'RadiusAbsensiMeter' => 100])->save();
    $akun = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Karyawan);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan = Karyawan::query()->create(['Nama' => 'Rina Wulandari', 'IdOutlet' => $k['Outlet']->Id, 'IdPengguna' => $akun->Id]);
    $alamat = '/kelola/absen';
    BantuanOrganisasi::Masuk($tes, $akun, $k['Tenant']->Id);

    if ($wajahDisetujui) {
        $tes->postJson("{$alamat}/wajah", ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()], 'Persetujuan' => true])->assertCreated();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    }

    return [$k, $karyawan->refresh(), $alamat, $akun];
}

/** Masuk lagi sebagai karyawan setelah sempat bertindak sebagai pemilik toko. */
function MasukSebagaiKaryawanAbsen(TestCase $tes, array $k, Pengguna $akun): void
{
    BantuanOrganisasi::Masuk($tes, $akun, $k['Tenant']->Id);
}

/** @return array<string, mixed> */
function KirimanAbsenWebUji(array $ubah = []): array
{
    return ['Uuid' => (string) Str::ulid(), 'Lintang' => '-7.5560000', 'Bujur' => '110.8315000', 'AkurasiMeter' => 15, 'SidikWajah' => SidikWajahUji(), 'Swafoto' => SwafotoAbsenWebUji(), ...$ubah];
}

it('halaman Absen hanya untuk karyawan yang ikut absensi dan tertaut ke akunnya, tanpa sidik wajah atau koordinat karyawan', function (): void {
    [$k, $karyawan, $alamat, $akun] = SiapkanAbsensiWeb($this);

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Kelola/Absen/Saya')
        ->where('NamaKaryawan', 'Rina Wulandari')
        ->where('Wajah.Status', 'Disetujui')
        ->where('AbsensiTerbuka', null)
        ->where('SimpanFoto', true)
        ->where('BisaDashboard', false)
        ->where('Berlogin', true)
        ->where('AlamatDasar', '/kelola/absen')
        ->where('AbsenSaya', true)
        ->missing('SidikWajah'));

    // Pemilik toko tanpa data karyawan: tidak ada yang bisa diabsen, halaman dianggap tidak ada.
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->get($alamat)->assertNotFound();
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertNotFound();

    // Karyawan yang tidak ikut absensi (mis. dicopot pemilik toko): sama, 404.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->forceFill(['IkutAbsensi' => false])->save();
    MasukSebagaiKaryawanAbsen($this, $k, $akun);
    $this->get($alamat)->assertNotFound();
});

it('D-370 halaman Absen: shift hari ini, shift berikutnya, dan ringkasan Minggu ini (jam kerja, hari hadir, berjadwal, libur tetap). Draf jadwal tidak ikut', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->forceFill(['HariLibur' => [7]])->save();
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-10-05', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-10-07', 'JamMulai' => '09:00', 'JamSelesai' => '17:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-10-06', 'JamMulai' => '10:00', 'JamSelesai' => '18:00', 'Draf' => true]);

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();
    $this->travel(90)->minutes();

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->where('HariIni', '2026-10-05')
        ->has('ShiftHariIni', 1)
        ->where('ShiftHariIni.0.JamMulai', '08:00')
        ->where('ShiftHariIni.0.JamSelesai', '16:00')
        ->where('ShiftHariIni.0.NamaOutlet', $k['Outlet']->Nama)
        ->where('ShiftBerikutnya.Tanggal', '2026-10-07')
        ->where('ShiftBerikutnya.JamMulai', '09:00')
        ->where('MingguIni.Senin', '2026-10-05')
        ->where('MingguIni.Menit', 90)
        ->where('MingguIni.Hadir', ['2026-10-05'])
        ->where('MingguIni.Terjadwal', ['2026-10-05', '2026-10-07'])
        ->where('MingguIni.Libur', [7]));
});

it('D-371 kalender jadwal sebulan: nama shift, rekan satu shift, absen terlambat, tidak hadir, cuti, libur tetap, shift kosong. Draf tidak ikut, bulan di luar batas kembali ke bulan ini', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->forceFill(['HariLibur' => [7]])->save();
    $pagi = ShiftKerja::query()->create(['Nama' => 'Pagi', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    $dimas = Karyawan::query()->create(['Nama' => 'Dimas Pratama', 'IdOutlet' => $k['Outlet']->Id]);
    $outlet = $k['Outlet']->Id;
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $outlet, 'IdShiftKerja' => $pagi->Id, 'Tanggal' => '2026-10-05', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $dimas->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-05', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-01', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-02', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-06', 'JamMulai' => '10:00', 'JamSelesai' => '18:00', 'Draf' => true]);
    CutiKaryawan::query()->create(['IdKaryawan' => $karyawan->Id, 'Jenis' => JenisCuti::Sakit, 'TanggalMulai' => '2026-10-02', 'TanggalSelesai' => '2026-10-02', 'Status' => StatusCuti::Aktif]);
    $kosong = ShiftTerbuka::query()->create(['IdOutlet' => $outlet, 'Tanggal' => '2026-10-07', 'JamMulai' => '14:00', 'JamSelesai' => '22:00', 'Status' => StatusShiftTerbuka::Terbuka]);

    // Masuk 08.20, toleransi bawaan 5 menit: terlambat 20 menit.
    $this->travel(20)->minutes();
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->where('KalenderJadwal.Bulan', '2026-10')
        ->where('KalenderJadwal.HariIni', '2026-10-05')
        ->where('KalenderJadwal.BulanMin', '2025-10')
        ->where('KalenderJadwal.BulanMaks', '2027-01')
        ->has('KalenderJadwal.Hari', 31)
        // 1 Okt: shift lewat tanpa absen.
        ->where('KalenderJadwal.Hari.0.Status', 'TidakHadir')
        // 2 Okt: sakit, bukan tidak hadir.
        ->where('KalenderJadwal.Hari.1.Cuti', 'Sakit')
        ->where('KalenderJadwal.Hari.1.Status', null)
        // 4 Okt (Minggu): libur tetap.
        ->where('KalenderJadwal.Hari.3.LiburTetap', true)
        ->where('KalenderJadwal.Hari.4.Shift.0.Nama', 'Pagi')
        ->where('KalenderJadwal.Hari.4.Shift.0.Rekan', ['Dimas Pratama'])
        ->where('KalenderJadwal.Hari.4.Status', 'Terlambat')
        ->where('KalenderJadwal.Hari.4.Absen.0.JamMasuk', '08:20')
        ->where('KalenderJadwal.Hari.4.Absen.0.JamKeluar', null)
        ->where('KalenderJadwal.Hari.4.Absen.0.TerlambatMenit', 20)
        // 6 Okt: draf tidak terlihat karyawan.
        ->has('KalenderJadwal.Hari.5.Shift', 0)
        ->where('KalenderJadwal.Hari.6.ShiftKosong.0.Uuid', $kosong->Uuid)
        ->where('KalenderJadwal.Hari.6.ShiftKosong.0.Status', 'Terbuka'));

    $this->get("{$alamat}?bulan=2026-09")->assertInertia(fn (AssertableInertia $h) => $h->where('KalenderJadwal.Bulan', '2026-09')->has('KalenderJadwal.Hari', 30));
    $this->get("{$alamat}?bulan=2030-01")->assertInertia(fn (AssertableInertia $h) => $h->where('KalenderJadwal.Bulan', '2026-10'));
    $this->get("{$alamat}?bulan=salah")->assertInertia(fn (AssertableInertia $h) => $h->where('KalenderJadwal.Bulan', '2026-10'));
});

it('staf yang akunnya hanya untuk absen (tanpa izin back-office) dialihkan dari Beranda ke halaman Absen. Pemilik tidak', function (): void {
    [$k, , , $akun] = SiapkanAbsensiWeb($this);

    $this->get('/kelola')->assertRedirect(route('kelola.absen'));

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->get('/kelola')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Kelola/Beranda')->where('AbsenSaya', false));

    // Karyawan yang juga punya izin lain (Supervisor) tetap ke Beranda, dengan kartu pintasan Absen.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $spv = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Supervisor);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    Karyawan::query()->create(['Nama' => 'Susi Supervisor', 'IdOutlet' => $k['Outlet']->Id, 'IdPengguna' => $spv->Id, 'IkutAbsensi' => true]);
    BantuanOrganisasi::Masuk($this, $spv, $k['Tenant']->Id);
    $this->get('/kelola')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Kelola/Beranda')->where('AbsenSaya', true));
    $this->get('/kelola/absen')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('BisaDashboard', true));
    expect($akun->Id)->not->toBe($spv->Id);
});

it('daftar wajah: persetujuan pemrosesan wajib, jumlah foto pas, tidak bisa daftar ganda. Absen ditolak sebelum mendaftar dan langsung bisa sesudahnya (D-45)', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this, wajahDisetujui: false);
    $isi = ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()]];

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahBelumDisetujui');
    $this->postJson("{$alamat}/wajah", [...$isi, 'Persetujuan' => false])->assertStatus(422)->assertJsonPath('Galat.Kode', 'PersetujuanWajib');
    $this->postJson("{$alamat}/wajah", [...$isi, 'Foto' => [SwafotoAbsenWebUji()], 'Persetujuan' => true])->assertStatus(422)->assertJsonPath('Galat.Kode', 'JumlahFotoWajah');
    $this->postJson("{$alamat}/wajah", [...$isi, 'Persetujuan' => true])->assertCreated()->assertJsonPath('Status', 'Disetujui');
    $this->postJson("{$alamat}/wajah", [...$isi, 'Persetujuan' => true])->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahSudahTerdaftar');
    // Tanpa menunggu pengelola: setelah mendaftar, karyawan langsung bisa absen.
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(1)
        ->and(WajahKaryawan::query()->sole()->DitinjauOleh)->toBeNull();
});

it('D-230: absen masuk dini hari (sebelum jam tutup buku) tercatat di tanggal kalender, bukan hari kemarin', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    $this->travelTo(CarbonImmutable::parse('2026-10-06 02:30:00', 'Asia/Jakarta'));

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->sole()->TanggalBisnis->toDateString())->toBe('2026-10-06');
});

it('masuk & keluar di dalam radius dengan wajah cocok: Sumber Web, jarak & kemiripan tercatat, idempoten per Uuid', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
    $masuk = KirimanAbsenWebUji();

    $this->postJson("{$alamat}/masuk", $masuk)->assertOk()->assertJsonPath('JarakMeter', 55);
    $this->postJson("{$alamat}/masuk", $masuk)->assertOk();
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'SudahAbsenMasuk');

    $this->travel(8)->hours();
    $keluar = KirimanAbsenWebUji(['Uuid' => $masuk['Uuid'], 'Bujur' => '110.8310000']);
    $this->postJson("{$alamat}/keluar", $keluar)->assertOk()->assertJsonPath('JarakMeter', 0);
    $this->postJson("{$alamat}/keluar", $keluar)->assertOk();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $a = Absensi::query()->sole();
    expect($a->Sumber)->toBe('Web')
        ->and($a->IdKaryawan)->toBe($karyawan->Id)
        ->and($a->IdOutlet)->toBe($k['Outlet']->Id)
        ->and($a->IdPerangkat)->toBeNull()
        ->and($a->TanggalBisnis->toDateString())->toBe('2026-10-05')
        ->and($a->JarakMasukMeter)->toBe(55)
        ->and($a->KemiripanWajahMasuk)->toBe('1.0000')
        ->and($a->KeluarPada)->not->toBeNull()
        ->and($a->PathSwafotoMasuk)->not->toBeNull()
        ->and($a->PathSwafotoKeluar)->not->toBeNull()
        ->and($a->LintangMasuk)->toBe('-7.5560000')
        ->and($a->PerluDicek)->toBeFalse()
        ->and($a->CatatanPeriksa)->toBeNull();
});

it('wajah lain ditolak tanpa baris & tanpa swafoto. Jejaknya di audit tanpa sidik wajah', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SidikWajah' => SidikWajahUji(5)]))->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahTidakCocok');

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(0)
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.web.wajah-tidak-cocok')->sole()->NilaiBaru)->not->toHaveKey('SidikWajah')
        // Hanya 3 foto pendaftaran wajah yang tersimpan; swafoto absen yang ditolak tidak pernah ditulis.
        ->and(Storage::disk('local')->allFiles())->toHaveCount(3);
});

it('cek wajah langsung (D-186): hanya jawaban Cocok ya/tidak, tidak mencatat absen atau audit, tanpa skor atau sidik terdaftar', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);

    $cocok = $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => SidikWajahUji()])->assertOk();
    $beda = $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => SidikWajahUji(5)])->assertOk();

    expect($cocok->json())->toBe(['Cocok' => true])
        ->and($beda->json())->toBe(['Cocok' => false]);

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(0)
        ->and(LogAudit::query()->where('Peristiwa', 'like', 'absensi.web.%')->count())->toBe(0);
});

it('cek wajah langsung: sidik cacat ditolak 422, wajah belum disetujui selalu tidak cocok, dan pemilik tanpa data karyawan 404', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this, false);

    $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => SidikWajahUji()])->assertOk()->assertExactJson(['Cocok' => false]);
    $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => [1, 2, 3]])->assertStatus(422);
    $this->postJson("{$alamat}/cek-wajah", [])->assertStatus(422);

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => SidikWajahUji()])->assertNotFound();
});

it('bawaan: di luar radius, GPS lemah, atau outlet tanpa lokasi tetap tercatat dan ditandai perlu dicek dengan catatan', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);

    // 195 m dari outlet (radius 100 m).
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['Bujur' => '110.8330000']))->assertOk()->assertJsonPath('PerluDicek', true);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $a = Absensi::query()->sole();
    expect($a->PerluDicek)->toBeTrue()
        ->and($a->CatatanPeriksa)->toContain('Di luar radius')->toContain($k['Outlet']->Nama)
        ->and($a->JarakMasukMeter)->toBeGreaterThan(100)
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.web.di-luar-radius')->count())->toBe(1);

    // Keluar dengan sinyal GPS lemah: tanda masuk dipertahankan, catatan keluar ditambahkan.
    $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $a->Uuid, 'AkurasiMeter' => 500]))->assertOk()->assertJsonPath('PerluDicek', true);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($a->refresh()->CatatanPeriksa)->toContain('Di luar radius')->toContain('Keluar: Sinyal GPS lemah');

    // Hari berikutnya, outlet tanpa titik lokasi: tercatat di outlet karyawan, catatan menyebut titik belum diatur.
    $this->travel(1)->day();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $k['Outlet']->forceFill(['Lintang' => null, 'Bujur' => null])->save();
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk()->assertJsonPath('PerluDicek', true);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $kedua = Absensi::query()->latest('Id')->firstOrFail();
    expect($kedua->IdOutlet)->toBe($k['Outlet']->Id)->and($kedua->JarakMasukMeter)->toBeNull()->and($kedua->CatatanPeriksa)->toContain('belum diatur');
});

it('aturan tolak-di-luar-radius: di luar radius, akurasi buruk, atau outlet tanpa lokasi ditolak tanpa baris', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    AturanKehadiran::query()->create(['TolakDiLuarRadius' => true]);

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['Bujur' => '110.8330000']))->assertStatus(422)->assertJsonPath('Galat.Kode', 'DiLuarRadius');
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['AkurasiMeter' => 500]))->assertStatus(422)->assertJsonPath('Galat.Kode', 'AkurasiLokasiRendah');

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(0);

    $k['Outlet']->forceFill(['Lintang' => null, 'Bujur' => null])->save();
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'OutletTanpaLokasi');
});

it('aturan simpan foto bukti: dimatikan = swafoto tidak disimpan dan tidak diminta, wajah tetap dicocokkan. Dinyalakan = swafoto wajib', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    // Bawaan: foto wajib dikirim.
    $this->postJson("{$alamat}/masuk", [...KirimanAbsenWebUji(), 'Swafoto' => null])->assertStatus(422)->assertJsonPath('Galat.Kode', 'SwafotoWajib');

    AturanKehadiran::query()->create(['SimpanFotoBukti' => false]);
    $tanpaFoto = fn (array $ubah = []): array => [...KirimanAbsenWebUji($ubah), 'Swafoto' => null];
    // Wajah lain tetap ditolak walau foto tidak disimpan.
    $this->postJson("{$alamat}/masuk", $tanpaFoto(['SidikWajah' => SidikWajahUji(5)]))->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahTidakCocok');
    $masuk = $tanpaFoto();
    $this->postJson("{$alamat}/masuk", $masuk)->assertOk();
    $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('SimpanFoto', false));

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $a = Absensi::query()->sole();
    expect($a->PathSwafotoMasuk)->toBeNull()
        ->and($a->KemiripanWajahMasuk)->toBe('1.0000')
        // Hanya 3 foto pendaftaran wajah di disk.
        ->and(Storage::disk('local')->allFiles())->toHaveCount(3);
});

it('karyawan dinonaktifkan: halaman Absen tidak ada lagi dan wajah beserta fotonya dihapus', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    app(UbahStatusKaryawan::class)->Jalankan($karyawan, StatusKaryawan::Nonaktif, $k['Pemilik']->Id);

    $this->get($alamat)->assertNotFound();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(WajahKaryawan::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('tinjau wajah: tolak wajib beralasan dan menghapus sidik & foto. Sesudahnya karyawan bisa daftar ulang', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this, wajahDisetujui: false);
    $isi = ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()], 'Persetujuan' => true];
    $this->postJson("{$alamat}/wajah", $isi)->assertCreated();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $wajah = WajahKaryawan::query()->sole();
    expect(fn () => app(TinjauWajahKaryawan::class)->Jalankan($wajah, false, '  ', $k['Pemilik']->Id))->toThrow(PelanggaranAturanBisnis::class, 'alasan');

    app(TinjauWajahKaryawan::class)->Jalankan($wajah, false, 'Foto gelap, ulangi di tempat terang', $k['Pemilik']->Id);
    $wajah->refresh();
    expect($wajah->Status)->toBe(StatusWajahKaryawan::Ditolak)
        ->and($wajah->SidikWajah)->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('Wajah.AlasanTolak', 'Foto gelap, ulangi di tempat terang'));
    $this->postJson("{$alamat}/wajah", $isi)->assertCreated();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(WajahKaryawan::query()->sole()->Status)->toBe(StatusWajahKaryawan::Disetujui);
});

it('back-office panel wajah: panel tanpa sidik wajah, tinjau lewat HTTP, foto hanya karyawan.kelola', function (): void {
    [$k, $karyawan, $alamat, $akun] = SiapkanAbsensiWeb($this, wajahDisetujui: false);
    $this->postJson("{$alamat}/wajah", ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()], 'Persetujuan' => true])->assertCreated();
    $panel = "/kelola/karyawan/{$karyawan->Uuid}";

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->getJson("{$panel}/absen-hp")->assertOk()
        ->assertJsonPath('Wajah.Status', 'Disetujui')
        ->assertJsonPath('Wajah.JumlahFoto', 3)
        ->assertJsonMissingPath('Wajah.SidikWajah')
        // D-198: tautan absen pribadi ada lagi, tetapi belum dibuat sampai pengelola membuatnya.
        ->assertJsonPath('Tautan', null);
    $this->get("{$panel}/wajah/foto/0")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->post("{$panel}/tautan-absen")->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($this->getJson("{$panel}/absen-hp")->json('Tautan'))->toStartWith('http');

    $this->post("{$panel}/wajah/tinjau", ['Setujui' => false, 'Alasan' => ''])->assertSessionHasErrors('Alasan');
    // D-45: wajah yang sudah aktif tidak perlu disetujui lagi, tetapi pengelola masih boleh menolak fotonya.
    $this->post("{$panel}/wajah/tinjau", ['Setujui' => true])->assertSessionHasErrors();
    $this->post("{$panel}/wajah/tinjau", ['Setujui' => false, 'Alasan' => 'Foto gelap'])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(WajahKaryawan::query()->sole()->Status)->toBe(StatusWajahKaryawan::Ditolak);

    // Karyawan melihat alasannya di halaman Absen dan boleh mendaftar ulang.
    MasukSebagaiKaryawanAbsen($this, $k, $akun);
    $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('Wajah.Status', 'Ditolak')->where('Wajah.AlasanTolak', 'Foto gelap'));

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->delete("{$panel}/wajah")->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(WajahKaryawan::query()->count())->toBe(0);

    // Pemegang karyawan.lihat saja (Supervisor) tidak boleh melihat foto wajah maupun panel.
    $supervisor = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Supervisor);
    BantuanOrganisasi::Masuk($this, $supervisor, $k['Tenant']->Id);
    $this->getJson("{$panel}/absen-hp")->assertForbidden();
    $this->get("{$panel}/wajah/foto/0")->assertForbidden();

    // Karyawan tenant lain = 404.
    $lain = BantuanPenjualan::Siapkan($this, 'Toko Lain Panel');
    BantuanOrganisasi::Masuk($this, $lain['Pemilik'], $lain['Tenant']->Id);
    $this->getJson("{$panel}/absen-hp")->assertNotFound();
});

it('lokasi absensi outlet: simpan titik & radius (dinormalkan 7 desimal), validasi, hapus titik. Rekap absensi memuat jarak', function (): void {
    [$k, , $alamat, $akun] = SiapkanAbsensiWeb($this);
    $outlet = "/kelola/outlet/{$k['Outlet']->Uuid}";
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

    $this->post("{$outlet}/lokasi-absensi", ['Lintang' => '-7.55612', 'Bujur' => '110.83', 'RadiusAbsensiMeter' => 150])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $baris = $k['Outlet']->refresh();
    expect($baris->Lintang)->toBe('-7.5561200')->and($baris->Bujur)->toBe('110.8300000')->and($baris->RadiusAbsensiMeter)->toBe(150);

    $this->post("{$outlet}/lokasi-absensi", ['Lintang' => '-7.5', 'Bujur' => null, 'RadiusAbsensiMeter' => 100])->assertSessionHasErrors('Lintang');
    $this->post("{$outlet}/lokasi-absensi", ['Lintang' => '-97.5', 'Bujur' => '110', 'RadiusAbsensiMeter' => 100])->assertSessionHasErrors('Lintang');
    $this->post("{$outlet}/lokasi-absensi", ['Lintang' => '-7.5', 'Bujur' => '110', 'RadiusAbsensiMeter' => 5])->assertSessionHasErrors('RadiusAbsensiMeter');
    $this->get($outlet)->assertInertia(fn (AssertableInertia $h) => $h->where('LokasiAbsensi.RadiusMeter', 150));

    $this->post("{$outlet}/lokasi-absensi", ['Lintang' => '-7.5560000', 'Bujur' => '110.8310000', 'RadiusAbsensiMeter' => 100])->assertSessionHasNoErrors();
    MasukSebagaiKaryawanAbsen($this, $k, $akun);
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->getJson('/kelola/karyawan/absensi')->assertOk()
        ->assertJsonPath('Data.0.Sumber', 'Web')
        ->assertJsonPath('Data.0.JarakMasukMeter', 55)
        ->assertJsonPath('Data.0.KemiripanWajahMasuk', '1.0000');

    $this->post("{$outlet}/lokasi-absensi", ['Lintang' => null, 'Bujur' => null, 'RadiusAbsensiMeter' => 100])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($k['Outlet']->refresh()->Lintang)->toBeNull();
});

it('batas percobaan per akun: satu karyawan yang kena batas tidak menghabiskan jatah rekan satu wifi', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this, wajahDisetujui: false);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $akunRekan = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Karyawan);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    Karyawan::query()->create(['Nama' => 'Dewi Lestari', 'IdOutlet' => $k['Outlet']->Id, 'IdPengguna' => $akunRekan->Id]);

    foreach (range(1, 10) as $_) {
        $this->postJson("{$alamat}/masuk", [])->assertStatus(422);
    }

    $this->postJson("{$alamat}/masuk", [])->assertStatus(429);
    BantuanOrganisasi::Masuk($this, $akunRekan, $k['Tenant']->Id);
    $this->postJson("{$alamat}/masuk", [])->assertStatus(422);
});

it('masuk memilih outlet terdekat yang radiusnya memuat posisi. Jadwal dinilai per tanggal bisnis (kemarin boleh, besok tidak)', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    // Aturan tolak-di-luar-radius menyala supaya pemilihan outlet terlihat dari penolakan.
    AturanKehadiran::query()->create(['TolakDiLuarRadius' => true]);
    // Outlet A: radius 20 m, posisi ±30 m darinya. Outlet B: radius 100 m, posisi ±58 m darinya.
    $k['Outlet']->forceFill(['RadiusAbsensiMeter' => 20])->save();
    $b = BantuanJurnal::BuatOutlet('ABS-B', 'Outlet Sebelah');
    $b->forceFill(['Lintang' => '-7.5560000', 'Bujur' => '110.8318000', 'RadiusAbsensiMeter' => 100])->save();
    $posisi = ['Bujur' => '110.8312700'];

    // Outlet utama A saja: di luar radius A, walau di dalam radius B.
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji($posisi))->assertStatus(422)->assertJsonPath('Galat.Kode', 'DiLuarRadius');

    // Jadwal di B untuk besok (tanggal bisnis) tidak membuka B hari ini.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $b->Id, 'Tanggal' => '2026-10-06', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji($posisi))->assertStatus(422)->assertJsonPath('Galat.Kode', 'DiLuarRadius');

    // Jadwal kemarin (shift malam lewat tengah malam) membuka B; B dipilih walau A lebih dekat.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $b->Id, 'Tanggal' => '2026-10-04', 'JamMulai' => '22:00', 'JamSelesai' => '06:00']);
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji($posisi))->assertOk();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->sole()->IdOutlet)->toBe($b->Id)
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.web.di-luar-radius')->latest('Id')->first()?->Ip)->not->toBeNull();
});

it('keluar setelah titik lokasi outlet dihapus: bawaan tetap tercatat dan ditandai, dengan aturan tolak diarahkan ke koreksi absensi pengelola', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    $masuk = KirimanAbsenWebUji();
    $this->postJson("{$alamat}/masuk", $masuk)->assertOk();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $k['Outlet']->forceFill(['Lintang' => null, 'Bujur' => null])->save();
    AturanKehadiran::query()->create(['TolakDiLuarRadius' => true]);
    $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid']]))
        ->assertStatus(422)
        ->assertJsonPath('Galat.Kode', 'OutletTanpaLokasi')
        ->assertJsonPath('Galat.Pesan', fn (string $pesan): bool => str_contains($pesan, 'koreksi absensi'));

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    AturanKehadiran::query()->update(['TolakDiLuarRadius' => false]);
    $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid']]))->assertOk()->assertJsonPath('PerluDicek', true);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->sole()->KeluarPada)->not->toBeNull();
});

it('kalibrasi wajah: sebaran diterima & ditolak per kelompok 0,05, ringkasan, hanya karyawan.kelola', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SidikWajah' => SidikWajahUji(5)]))->assertStatus(422);
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $hasil = $this->getJson('/kelola/karyawan/absensi/kalibrasi-wajah')->assertOk()
        ->assertJsonPath('Ambang', '0.70')
        ->assertJsonPath('JumlahDiterima', 1)
        ->assertJsonPath('JumlahDitolak', 1)
        ->assertJsonPath('PersenDitolak', '50.0')
        ->assertJsonPath('TerendahDiterima', '1.00')
        ->assertJsonPath('CukupData', false)
        ->assertJsonCount(15, 'Kelompok');
    $kelompok = collect($hasil->json('Kelompok'));
    expect($kelompok->sum('Diterima'))->toBe(1)
        ->and($kelompok->sum('Ditolak'))->toBe(1)
        ->and($kelompok->last())->toMatchArray(['Dari' => '0.95', 'Sampai' => '1.00', 'Diterima' => 1]);

    $supervisor = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Supervisor);
    BantuanOrganisasi::Masuk($this, $supervisor, $k['Tenant']->Id);
    $this->getJson('/kelola/karyawan/absensi/kalibrasi-wajah')->assertForbidden();
});

it('minta koreksi: karyawan mengirim alasan, kirim ulang tidak menumpuk, alasan divalidasi, hanya yang wajib absen', function (): void {
    [$k, $karyawan, $alamat, $akun] = SiapkanAbsensiWeb($this);

    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Masuk', 'Alasan' => 'abc'])->assertStatus(422);
    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Lembur', 'Alasan' => 'Kamera depan rusak'])->assertStatus(422);
    $uuid = $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Masuk', 'Alasan' => 'Kamera depan rusak'])->assertCreated()->assertJsonPath('Status', 'Menunggu')->json('Uuid');
    // Kirim ulang untuk jenis yang sama mengembalikan permintaan yang sama.
    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Masuk', 'Alasan' => 'Kamera depan rusak lagi'])->assertCreated()->assertJsonPath('Uuid', $uuid);
    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Keluar', 'Alasan' => 'Wajah tidak dikenali'])->assertCreated();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(PermintaanKoreksiAbsensi::query()->count())->toBe(2)
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.koreksi.diminta')->count())->toBe(2);

    // Karyawan yang tidak ikut absensi tidak punya halaman maupun jalur permintaan.
    $karyawan->forceFill(['IkutAbsensi' => false])->save();
    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Masuk', 'Alasan' => 'Kamera depan rusak'])->assertNotFound();
});

it('pengelola: permintaan koreksi tampil di rekap & Kotak Tindakan, absensi manual menutupnya, tutup/tolak idempoten dan tidak bisa dibalik', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Masuk', 'Alasan' => 'Kamera depan rusak'])->assertCreated();
    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Keluar', 'Alasan' => 'Wajah tidak dikenali'])->assertCreated();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $masuk = PermintaanKoreksiAbsensi::query()->where('Jenis', 'Masuk')->sole();
    $keluar = PermintaanKoreksiAbsensi::query()->where('Jenis', 'Keluar')->sole();

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->get('/kelola/karyawan/absensi')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->has('PermintaanKoreksi', 2)
        ->where('PermintaanKoreksi.0.NamaKaryawan', 'Rina Wulandari'));
    $this->get('/kelola/tindakan')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Butir', fn ($butir) => collect($butir)->contains(fn ($b) => $b['Kunci'] === 'karyawan.permintaan-koreksi' && $b['Jumlah'] === 2)));

    // Mencatat absensi manual dari permintaan menutupnya sebagai Selesai.
    $this->post('/kelola/karyawan/absensi', ['Karyawan' => $karyawan->Uuid, 'Outlet' => $k['Outlet']->Uuid, 'Tanggal' => '2026-10-05', 'JamMasuk' => '08:00', 'Alasan' => 'Kamera rusak, dicek manual', 'UuidPermintaan' => $masuk->Uuid])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($masuk->refresh()->Status->value)->toBe('Selesai')->and($masuk->DiprosesOleh)->toBe($k['Pemilik']->Id);

    // Ditolak dengan sekali ketuk; mengulang status yang sama aman, membaliknya ditolak.
    $this->post("/kelola/karyawan/absensi/permintaan-koreksi/{$keluar->Uuid}/tutup", ['Status' => 'Ditolak'])->assertSessionHasNoErrors();
    $this->post("/kelola/karyawan/absensi/permintaan-koreksi/{$keluar->Uuid}/tutup", ['Status' => 'Ditolak'])->assertSessionHasNoErrors();
    $this->post("/kelola/karyawan/absensi/permintaan-koreksi/{$keluar->Uuid}/tutup", ['Status' => 'Selesai'])->assertSessionHasErrors();
    $this->post("/kelola/karyawan/absensi/permintaan-koreksi/{$keluar->Uuid}/tutup", ['Status' => 'Menunggu'])->assertSessionHasErrors('Status');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($keluar->refresh()->Status->value)->toBe('Ditolak')
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.koreksi.ditutup')->count())->toBe(2);

    $this->get('/kelola/karyawan/absensi')->assertInertia(fn (AssertableInertia $h) => $h->has('PermintaanKoreksi', 0));

    // Pemegang karyawan.lihat saja (Supervisor) tidak melihat daftar permintaan.
    $supervisor = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Supervisor);
    BantuanOrganisasi::Masuk($this, $supervisor, $k['Tenant']->Id);
    $this->post("/kelola/karyawan/absensi/permintaan-koreksi/{$keluar->Uuid}/tutup", ['Status' => 'Selesai'])->assertForbidden();
});

it('absen yang perlu dicek: terlihat di rekap & Kotak Tindakan, bisa difilter, ditandai sudah dicek (idempoten, teraudit)', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    // Di luar radius: tercatat tetapi ditandai.
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['Bujur' => '110.8330000']))->assertOk()->assertJsonPath('PerluDicek', true);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $a = Absensi::query()->sole();

    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->get('/kelola/tindakan')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Butir', fn ($butir) => collect($butir)->contains(fn ($b) => $b['Kunci'] === 'karyawan.absen-perlu-dicek' && $b['Jumlah'] === 1)));
    $this->getJson('/kelola/karyawan/absensi?saring[PerluDicek]=1')->assertOk()->assertJsonPath('Meta.Total', 1)->assertJsonPath('Data.0.PerluDicek', true);

    $this->post("/kelola/karyawan/absensi/{$a->Uuid}/dicek")->assertSessionHasNoErrors();
    $this->post("/kelola/karyawan/absensi/{$a->Uuid}/dicek")->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($a->refresh()->PerluDicek)->toBeFalse()->and($a->CatatanPeriksa)->toContain('Di luar radius')
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.dicek')->count())->toBe(1);
    $this->getJson('/kelola/karyawan/absensi?saring[PerluDicek]=1')->assertJsonPath('Meta.Total', 0);
});

it('aturan kehadiran: sakelar simpan foto bukti dan tolak-di-luar-radius tersimpan dan terbaca kembali', function (): void {
    [$k] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

    $this->get('/kelola/karyawan/aturan-kehadiran')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Aturan.SimpanFotoBukti', true)->where('Aturan.TolakDiLuarRadius', false));
    $this->put('/kelola/karyawan/aturan-kehadiran', ['WajibJadwal' => false, 'MasukPalingAwalMenit' => 60, 'ToleransiTerlambatMenit' => 10, 'ToleransiPulangCepatMenit' => 10, 'LemburSetelahMenit' => 30, 'PengingatShiftAktif' => false, 'PengingatShiftMenitSebelum' => 60, 'PeringatanPengelolaAktif' => false, 'PeringatanPengelolaSetelahMenit' => 30, 'SimpanFotoBukti' => false, 'TolakDiLuarRadius' => true])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $aturan = AturanKehadiran::query()->sole();
    expect($aturan->SimpanFotoBukti)->toBeFalse()->and($aturan->TolakDiLuarRadius)->toBeTrue();

    // Tidak dikirim = nilai tersimpan tidak berubah.
    $this->put('/kelola/karyawan/aturan-kehadiran', ['WajibJadwal' => false, 'MasukPalingAwalMenit' => 60, 'ToleransiTerlambatMenit' => 15, 'ToleransiPulangCepatMenit' => 10, 'LemburSetelahMenit' => 30, 'PengingatShiftAktif' => false, 'PengingatShiftMenitSebelum' => 60, 'PeringatanPengelolaAktif' => false, 'PeringatanPengelolaSetelahMenit' => 30])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($aturan->refresh()->SimpanFotoBukti)->toBeFalse()->and($aturan->TolakDiLuarRadius)->toBeTrue()->and($aturan->ToleransiTerlambatMenit)->toBe(15);
});

it('D-347 keaslian wajah kurang yakin: wajah cocok tetap tercatat, ditandai perlu dicek dengan skor di catatan dan audit', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    $masuk = KirimanAbsenWebUji(['SkorAsli' => 0.31, 'SkorHidup' => 0.42]);

    $this->postJson("{$alamat}/masuk", $masuk)->assertOk()->assertJsonPath('PerluDicek', true);

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $a = Absensi::query()->sole();
    expect($a->PerluDicek)->toBeTrue()
        ->and($a->CatatanPeriksa)->toContain('Keaslian wajah kurang yakin (asli 0,31, hidup 0,42)')
        ->and($a->KemiripanWajahMasuk)->toBe('1.0000');
    $audit = LogAudit::query()->where('Peristiwa', 'absensi.web.keaslian-rendah')->sole();
    expect($audit->NilaiBaru['Ditolak'])->toBeFalse()->and($audit->NilaiBaru)->not->toHaveKey('SidikWajah');

    // Keluar dengan skor baik: tanda dari masuk dipertahankan.
    $this->travel(8)->hours();
    $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid'], 'Bujur' => '110.8310000', 'SkorAsli' => 0.9, 'SkorHidup' => 0.8]))->assertOk();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($a->refresh()->PerluDicek)->toBeTrue()->and($a->KeluarPada)->not->toBeNull();
});

it('D-347 skor keaslian baik atau tidak dikirim (HP lama) tidak diberi tanda. Hanya salah satu skor rendah sudah cukup untuk ditandai', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SkorAsli' => 0.9, 'SkorHidup' => 0.8]))->assertOk()->assertJsonPath('PerluDicek', false);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->sole()->CatatanPeriksa)->toBeNull();
    expect(LogAudit::query()->where('Peristiwa', 'absensi.web.keaslian-rendah')->count())->toBe(0);

    Absensi::query()->delete();
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SkorAsli' => 0.95, 'SkorHidup' => 0.2]))->assertOk()->assertJsonPath('PerluDicek', true);
});

it('D-347 aturan ketat (terima keaslian rendah dimatikan): absen berskor rendah ditolak tanpa baris dan tanpa swafoto, skor baik tetap lolos', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    AturanKehadiran::query()->create(['TerimaKeaslianRendah' => false]);
    $fotoAwal = count(Storage::disk('local')->allFiles());

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SkorAsli' => 0.2, 'SkorHidup' => 0.2]))
        ->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahKurangJelas');

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toHaveCount($fotoAwal)
        ->and(LogAudit::query()->where('Peristiwa', 'absensi.web.keaslian-rendah')->sole()->NilaiBaru['Ditolak'])->toBeTrue();

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SkorAsli' => 0.8, 'SkorHidup' => 0.7]))->assertOk()->assertJsonPath('PerluDicek', false);
});

it('D-347 skor keaslian di luar 0 sampai 1 ditolak 422 dan wajah tidak cocok tetap ditolak walau skor rendah', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SkorAsli' => 1.5]))->assertStatus(422)->assertJsonValidationErrors('SkorAsli');
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SkorHidup' => -0.1]))->assertStatus(422)->assertJsonValidationErrors('SkorHidup');
    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SidikWajah' => SidikWajahUji(5), 'SkorAsli' => 0.2, 'SkorHidup' => 0.2]))
        ->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahTidakCocok');

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->count())->toBe(0);
});

it('D-347 aturan kehadiran: saklar terima keaslian rendah bawaan nyala, tersimpan, dan tidak berubah bila tidak dikirim', function (): void {
    [$k] = SiapkanAbsensiWeb($this);
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $dasar = ['WajibJadwal' => false, 'MasukPalingAwalMenit' => 60, 'ToleransiTerlambatMenit' => 10, 'ToleransiPulangCepatMenit' => 10, 'LemburSetelahMenit' => 30, 'PengingatShiftAktif' => false, 'PengingatShiftMenitSebelum' => 60, 'PeringatanPengelolaAktif' => false, 'PeringatanPengelolaSetelahMenit' => 30];

    $this->get('/kelola/karyawan/aturan-kehadiran')->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('Aturan.TerimaKeaslianRendah', true));
    $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'TerimaKeaslianRendah' => false])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(AturanKehadiran::query()->sole()->TerimaKeaslianRendah)->toBeFalse();

    $this->put('/kelola/karyawan/aturan-kehadiran', [...$dasar, 'ToleransiTerlambatMenit' => 15])->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(AturanKehadiran::query()->sole()->TerimaKeaslianRendah)->toBeFalse();
});

describe('D-349 absen pulang susulan setelah ditutup otomatis', function (): void {
    /** Masuk 08.00, lalu sistem menutupnya karena lupa keluar (tanpa jadwal: batas 23.59 + 5 jam tunggu = 04.59). */
    function MasukLaluDitutupOtomatis(TestCase $tes): array
    {
        [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($tes);
        $masuk = KirimanAbsenWebUji();
        $tes->postJson("{$alamat}/masuk", $masuk)->assertOk();
        $tes->travelTo(CarbonImmutable::parse('2026-10-06 05:00:00', 'Asia/Jakarta'));
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(app(PenutupAbsensiOtomatis::class)->TutupYangLewat(CarbonImmutable::now()))->toBe(1);

        return [$k, $alamat, $masuk];
    }

    it('selama jendela, karyawan yang masih bekerja absen pulang: jam keluar = jam absen, tanda otomatis dicabut, ditandai perlu dicek', function (): void {
        [$k, $alamat, $masuk] = MasukLaluDitutupOtomatis($this);
        $a = Absensi::query()->sole();
        expect($a->KeluarOtomatis)->toBeTrue()->and($a->DitutupOtomatisPada)->not->toBeNull()
            ->and($a->KeluarPada?->toIso8601ZuluString())->toBe(CarbonImmutable::parse('2026-10-05 23:59:00', 'Asia/Jakarta')->utc()->toIso8601ZuluString());

        $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->where('AbsensiTerbuka', null)
            ->where('PulangSusulan.Uuid', $masuk['Uuid'])
            ->has('PulangSusulan.SampaiPada'));

        $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid'], 'Bujur' => '110.8310000']))->assertOk()->assertJsonPath('PerluDicek', true);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $a->refresh();
        expect($a->KeluarOtomatis)->toBeFalse()
            ->and($a->DitutupOtomatisPada)->toBeNull()
            ->and($a->PerluDicek)->toBeTrue()
            ->and($a->KeluarPada?->toIso8601ZuluString())->toBe(CarbonImmutable::parse('2026-10-06 05:00:00', 'Asia/Jakarta')->utc()->toIso8601ZuluString())
            ->and($a->CatatanPeriksa)->toContain('Pulang susulan')
            ->and($a->PathSwafotoKeluar)->not->toBeNull()
            ->and(LogAudit::query()->where('Peristiwa', 'absensi.web.pulang-susulan')->count())->toBe(1);

        // Kirim ulang tidak mengubah apa pun, dan tawaran susulan hilang.
        $keluar = $a->KeluarPada;
        $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid']]))->assertOk();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($a->refresh()->KeluarPada?->equalTo($keluar))->toBeTrue();
        $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('PulangSusulan', null));
    });

    it('jendela habis: absen tetap tertutup otomatis, tawaran susulan hilang, kiriman keluar tidak mengubah apa pun', function (): void {
        [$k, $alamat, $masuk] = MasukLaluDitutupOtomatis($this);
        $this->travel(4)->hours();
        $this->travel(1)->minutes();

        $this->get($alamat)->assertInertia(fn (AssertableInertia $h) => $h->where('PulangSusulan', null));
        $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid']]))->assertOk();

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $a = Absensi::query()->sole();
        expect($a->KeluarOtomatis)->toBeTrue()->and($a->PathSwafotoKeluar)->toBeNull();
    });

    it('susulan tetap wajib wajah yang cocok: wajah lain ditolak dan catatan tidak berubah', function (): void {
        [$k, $alamat, $masuk] = MasukLaluDitutupOtomatis($this);

        $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid'], 'SidikWajah' => SidikWajahUji(5)]))
            ->assertStatus(422)->assertJsonPath('Galat.Kode', 'WajahTidakCocok');

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Absensi::query()->sole()->KeluarOtomatis)->toBeTrue();
    });
});

describe('D-44 jadwal kerja ↔ absensi web', function (): void {
    it('tanpa aturan WajibJadwal (bawaan) absen tanpa jadwal tetap diterima, dengan aturan ditolak tanpa baris dan tercatat di audit', function (): void {
        [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        AturanKehadiran::query()->create(['WajibJadwal' => true]);

        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'TidakAdaJadwal');

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Absensi::query()->count())->toBe(0)
            ->and(LogAudit::query()->where('Peristiwa', 'absensi.web.ditolak-jadwal')->count())->toBe(1);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        AturanKehadiran::query()->update(['WajibJadwal' => false]);
        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();
        expect($karyawan->refresh()->Nama)->toBe('Rina Wulandari');
    });

    it('jadwal membuka jendela masuk: terlalu awal dan shift sudah berakhir ditolak, di dalam jendela diterima', function (): void {
        [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        AturanKehadiran::query()->create(['WajibJadwal' => true, 'MasukPalingAwalMenit' => 60]);

        // Sekarang 08.00. Shift 10.00–18.00 baru dibuka 09.00.
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-10-05', 'JamMulai' => '10:00', 'JamSelesai' => '18:00']);
        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'TerlaluAwal');

        // Shift 00.00–07.00 sudah berakhir.
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        JadwalKerja::query()->where('IdKaryawan', $karyawan->Id)->update(['JamMulai' => '00:00', 'JamSelesai' => '07:00']);
        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'ShiftSudahBerakhir');

        // Shift 09.00–17.00: jendela buka 08.00 → diterima tepat 08.00.
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        JadwalKerja::query()->where('IdKaryawan', $karyawan->Id)->update(['JamMulai' => '09:00', 'JamSelesai' => '17:00']);
        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Absensi::query()->count())->toBe(1);
    });

    it('jadwal di outlet lain tidak membolehkan absen di outlet ini. Shift malam kemarin tetap sah di pagi hari', function (): void {
        [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        AturanKehadiran::query()->create(['WajibJadwal' => true]);
        $b = BantuanJurnal::BuatOutlet('PSR', 'Cabang Pasar');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $b->Id, 'Tanggal' => '2026-10-05', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);

        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertStatus(422)->assertJsonPath('Galat.Kode', 'JadwalDiOutletLain');

        // Shift malam 22.00–09.00 yang dimulai kemarin masih berlaku pukul 08.00 di outlet ini.
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-10-04', 'JamMulai' => '22:00', 'JamSelesai' => '09:00']);
        $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk();
    });
});

/*
 * D-198: tautan absen pribadi yang bisa dibagikan, jalan masuk kedua di samping login. Aksi dan aturannya sama
 * (wajah dicocokkan, lokasi menandai perlu-dicek); bedanya hanya cara karyawan dikenali.
 */

/**
 * Karyawan tanpa akun dashboard (staf yang hanya diberi tautan) di tenant uji dengan satu outlet ber-lokasi.
 *
 * @return array{0: array<string, mixed>, 1: Karyawan, 2: string, 3: string} [konteks, karyawan, alamat tautan, token]
 */
function SiapkanAbsenTautan(TestCase $tes): array
{
    $k = BantuanPenjualan::Siapkan($tes, 'Kedai Absen Tautan');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $k['Outlet']->forceFill(['Lintang' => '-7.5560000', 'Bujur' => '110.8310000', 'RadiusAbsensiMeter' => 100])->save();
    $karyawan = Karyawan::query()->create(['Nama' => 'Budi Tanpa Akun', 'IdOutlet' => $k['Outlet']->Id, 'IkutAbsensi' => false]);
    $token = app(AturTautanAbsen::class)->Jalankan($karyawan, true, $k['Pemilik']->Id);
    $slug = app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id);

    return [$k, $karyawan->refresh(), "/{$slug}/absen/{$token}", (string) $token];
}

it('D-198 pengelola membuat tautan: karyawan ikut absensi otomatis, tautan tampil di panel, buat ulang mematikan yang lama, cabut menghapusnya', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Kedai Tautan Pengelola');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan = Karyawan::query()->create(['Nama' => 'Budi Tanpa Akun', 'IdOutlet' => $k['Outlet']->Id, 'IkutAbsensi' => false]);
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

    $this->post("/kelola/karyawan/{$karyawan->Uuid}/tautan-absen")->assertRedirect();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->refresh();
    $lama = $this->getJson("/kelola/karyawan/{$karyawan->Uuid}/absen-hp")->assertOk()->json('Tautan');
    expect($karyawan->IkutAbsensi)->toBeTrue()
        ->and($karyawan->HashTokenAbsen)->toBe(AturTautanAbsen::Hash((string) $karyawan->TokenAbsen))
        ->and($lama)->toBe(url('/'.app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id).'/absen/'.$karyawan->TokenAbsen))
        ->and(LogAudit::query()->where('Peristiwa', 'karyawan.tautan-absen.buat')->exists())->toBeTrue();
    // Token mentah tidak pernah ikut ke log audit.
    expect(json_encode(LogAudit::query()->where('Peristiwa', 'karyawan.tautan-absen.buat')->first()?->NilaiBaru))->not->toContain((string) $karyawan->TokenAbsen);

    $this->post("/kelola/karyawan/{$karyawan->Uuid}/tautan-absen")->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $baru = $this->getJson("/kelola/karyawan/{$karyawan->Uuid}/absen-hp")->json('Tautan');
    expect($baru)->not->toBe($lama);

    $this->delete("/kelola/karyawan/{$karyawan->Uuid}/tautan-absen")->assertRedirect();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($this->getJson("/kelola/karyawan/{$karyawan->Uuid}/absen-hp")->json('Tautan'))->toBeNull()
        ->and($karyawan->refresh()->HashTokenAbsen)->toBeNull();
});

it('D-198 karyawan nonaktif tidak bisa diberi tautan, tanpa izin karyawan.kelola ditolak', function (): void {
    $k = BantuanPenjualan::Siapkan($this, 'Kedai Tautan Nonaktif');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan = Karyawan::query()->create(['Nama' => 'Budi Tanpa Akun', 'IdOutlet' => $k['Outlet']->Id, 'Status' => StatusKaryawan::Nonaktif->value]);
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

    $this->post("/kelola/karyawan/{$karyawan->Uuid}/tautan-absen")->assertSessionHasErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($karyawan->refresh()->HashTokenAbsen)->toBeNull();

    $kasir = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Kasir);
    BantuanOrganisasi::Masuk($this, $kasir, $k['Tenant']->Id);
    $this->post("/kelola/karyawan/{$karyawan->Uuid}/tautan-absen")->assertForbidden();
});

it('D-198 staf tanpa akun absen lewat tautan: halaman, daftar wajah, masuk, lalu keluar', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsenTautan($this);

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Publik/Absensi')
        ->where('NamaKaryawan', 'Budi Tanpa Akun')
        ->where('Berlogin', false)
        ->where('BisaDashboard', false)
        ->where('AlamatDasar', url($alamat))
        ->where('Wajah', null)
        ->missing('SidikWajah'));

    $this->postJson("{$alamat}/wajah", ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()], 'Persetujuan' => true])->assertCreated();
    $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => SidikWajahUji()])->assertOk()->assertJsonPath('Cocok', true);
    $this->postJson("{$alamat}/cek-wajah", ['SidikWajah' => SidikWajahUji(5)])->assertOk()->assertJsonPath('Cocok', false);

    $masuk = $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk()->assertJsonPath('PerluDicek', false)->json();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->where('IdKaryawan', $karyawan->Id)->whereNull('KeluarPada')->count())->toBe(1);

    $this->travel(8)->hours();
    $this->postJson("{$alamat}/keluar", KirimanAbsenWebUji(['Uuid' => $masuk['Uuid']]))->assertOk();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->where('IdKaryawan', $karyawan->Id)->whereNotNull('KeluarPada')->count())->toBe(1);
});

it('D-198 wajah yang tidak cocok tetap ditolak lewat tautan, dan permintaan koreksi ke manajer berjalan', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsenTautan($this);
    $this->postJson("{$alamat}/wajah", ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()], 'Persetujuan' => true])->assertCreated();

    $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji(['SidikWajah' => SidikWajahUji(5)]))->assertStatus(422);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(Absensi::query()->where('IdKaryawan', $karyawan->Id)->count())->toBe(0);

    $this->postJson("{$alamat}/minta-koreksi", ['Jenis' => 'Masuk', 'Alasan' => 'Kamera depan rusak'])->assertCreated();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect(PermintaanKoreksiAbsensi::query()->where('IdKaryawan', $karyawan->Id)->count())->toBe(1);
});

it('D-198 tautan salah, dicabut, dibuat ulang, karyawan nonaktif, tidak ikut absensi, atau slug salah = 404 yang sama', function (): void {
    [$k, $karyawan, $alamat, $token] = SiapkanAbsenTautan($this);
    $slug = app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id);

    $this->get("/{$slug}/absen/".str_repeat('a', 40))->assertNotFound();
    $this->get("/slug-lain-tidak-ada/absen/{$token}")->assertNotFound();
    $this->postJson("/{$slug}/absen/".str_repeat('a', 40).'/masuk', KirimanAbsenWebUji())->assertNotFound();
    $this->get($alamat)->assertOk();

    // Tiap permintaan publik mengosongkan konteks tenant, jadi ditetapkan lagi sebelum menyentuh data.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->forceFill(['IkutAbsensi' => false])->save();
    $this->get($alamat)->assertNotFound();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->forceFill(['IkutAbsensi' => true])->save();
    $this->get($alamat)->assertOk();

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    app(UbahStatusKaryawan::class)->Jalankan($karyawan, StatusKaryawan::Nonaktif, $k['Pemilik']->Id);
    $this->get($alamat)->assertNotFound();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $karyawan->forceFill(['Status' => StatusKaryawan::Aktif->value])->save();

    app(AturTautanAbsen::class)->Jalankan($karyawan->refresh(), true, $k['Pemilik']->Id);
    $this->get($alamat)->assertNotFound();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    app(AturTautanAbsen::class)->Jalankan($karyawan->refresh(), false, $k['Pemilik']->Id);
    expect($karyawan->refresh()->TokenAbsen)->toBeNull();
});

it('D-198 tautan karyawan tenant lain tidak membuka karyawan ini: token hanya berlaku di slug tenantnya', function (): void {
    [, , , $token] = SiapkanAbsenTautan($this);
    $lain = BantuanPenjualan::Siapkan($this, 'Kedai Tetangga');
    $slugLain = app(ProfilTenant::class)->AmbilSlug($lain['Tenant']->Id);

    $this->get("/{$slugLain}/absen/{$token}")->assertNotFound();
});

it('D-198 karyawan yang punya akun login juga bisa absen lewat tautan, dan catatannya sama dengan absen berlogin', function (): void {
    [$k, $karyawan, $alamatLogin, $akun] = SiapkanAbsensiWeb($this);
    $token = app(AturTautanAbsen::class)->Jalankan($karyawan, true, $k['Pemilik']->Id);
    $alamatTautan = '/'.app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id)."/absen/{$token}";

    // Rute tautan tidak memakai perantara autentikasi (dibuktikan juga oleh tes staf tanpa akun di atas): siapa pun yang
    // memegang tautan, berakun atau tidak, dikenali dari tokennya.
    $this->get($alamatTautan)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Publik/Absensi')
        ->where('NamaKaryawan', 'Rina Wulandari')
        ->where('Berlogin', false)
        ->where('Wajah.Status', 'Disetujui'));
    $this->postJson("{$alamatTautan}/masuk", KirimanAbsenWebUji())->assertOk();

    // Sesudah login, halaman berlogin melihat absen yang sama (satu karyawan, satu riwayat).
    BantuanOrganisasi::Masuk($this, $akun, $k['Tenant']->Id);
    $this->get($alamatLogin)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->where('AbsensiTerbuka', fn ($terbuka) => $terbuka !== null));
});

it('D-211 PWA absen berlogin: manifest dan service worker terbatas ke /kelola/absen, hanya untuk karyawan yang ikut absensi', function (): void {
    [$k, , $alamat] = SiapkanAbsensiWeb($this);

    $manifest = $this->get("{$alamat}/manifest")->assertOk();
    expect($manifest->headers->get('Content-Type'))->toStartWith('application/manifest+json');
    $manifest->assertJsonPath('start_url', '/kelola/absen')
        ->assertJsonPath('scope', '/kelola/absen')
        ->assertJsonPath('display', 'standalone')
        ->assertJsonPath('short_name', 'Absen')
        ->assertJsonPath('icons.0.src', '/ikon-pwa-192.png');
    expect($manifest->json('name'))->toContain('Absen');

    $pekerja = $this->get("{$alamat}/pekerja-layanan")->assertOk();
    expect($pekerja->headers->get('Content-Type'))->toStartWith('application/javascript')
        ->and($pekerja->headers->get('Service-Worker-Allowed'))->toBe('/kelola/absen')
        ->and($pekerja->getContent())->toContain('/model-wajah/');

    // Pemilik tanpa data karyawan: sama seperti halamannya, 404.
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    $this->get("{$alamat}/manifest")->assertNotFound();
    $this->get("{$alamat}/pekerja-layanan")->assertOk();

    // Tanpa masuk sama sekali, manifest tidak terbuka.
    $this->flushSession();
    $this->get("{$alamat}/manifest")->assertRedirect();
});

it('D-211 PWA absen lewat tautan: manifest per tautan, service worker di jalur tautan, tautan salah 404', function (): void {
    [$k, $karyawan, $alamat, $token] = SiapkanAbsenTautan($this);
    $slug = app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id);

    $manifest = $this->get("{$alamat}/manifest")->assertOk();
    $manifest->assertJsonPath('start_url', $alamat)->assertJsonPath('scope', $alamat)->assertJsonPath('id', $alamat);
    expect($manifest->headers->get('Content-Type'))->toStartWith('application/manifest+json')
        ->and($manifest->json('description'))->toContain('Budi Tanpa Akun');

    $pekerja = $this->get("{$alamat}/pekerja-layanan")->assertOk();
    expect($pekerja->headers->get('Service-Worker-Allowed'))->toBe($alamat);

    $this->get("/{$slug}/absen/".str_repeat('a', 40).'/manifest')->assertNotFound();
    $this->get("/{$slug}/absen/".str_repeat('a', 40).'/pekerja-layanan')->assertNotFound();

    // Tautan dicabut = manifest dan service worker ikut hilang.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    app(AturTautanAbsen::class)->Jalankan($karyawan->refresh(), false, $k['Pemilik']->Id);
    $this->get("{$alamat}/manifest")->assertNotFound();
    $this->get("{$alamat}/pekerja-layanan")->assertNotFound();
    expect($token)->not->toBe('');
});

it('D-372 tautan pribadi: jadwal & kalender sama dengan halaman berlogin, jawab shift, ambil shift kosong, waktu tidak bisa, dan tukar shift lewat tautan', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsenTautan($this);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $outlet = $k['Outlet']->Id;
    $rekan = Karyawan::query()->create(['Nama' => 'Sari Rekan', 'IdOutlet' => $outlet]);
    $shift = JadwalKerja::query()->create(['IdKaryawan' => $karyawan->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-07', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    JadwalKerja::query()->create(['IdKaryawan' => $rekan->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-08', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    $milikRekan = JadwalKerja::query()->create(['IdKaryawan' => $rekan->Id, 'IdOutlet' => $outlet, 'Tanggal' => '2026-10-09', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    $kosong = ShiftTerbuka::query()->create(['IdOutlet' => $outlet, 'Tanggal' => '2026-10-10', 'JamMulai' => '14:00', 'JamSelesai' => '22:00', 'Status' => StatusShiftTerbuka::Terbuka]);

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Publik/Absensi')
        ->where('JadwalSaya.Shift.0.Uuid', $shift->Uuid)
        ->where('KalenderJadwal.Bulan', '2026-10')
        ->where('KalenderJadwal.Hari.6.Shift.0.Uuid', $shift->Uuid)
        ->where('KalenderJadwal.Hari.9.ShiftKosong.0.Uuid', $kosong->Uuid));
    $this->get("{$alamat}?bulan=2026-11")->assertInertia(fn (AssertableInertia $h) => $h->where('KalenderJadwal.Bulan', '2026-11'));

    $this->postJson("{$alamat}/jadwal/{$shift->Uuid}/konfirmasi", ['Terima' => true])->assertOk()->assertJsonPath('Konfirmasi', 'Diterima');
    // Shift milik rekan tidak bisa dijawab lewat tautan ini.
    $this->postJson("{$alamat}/jadwal/{$milikRekan->Uuid}/konfirmasi", ['Terima' => true])->assertStatus(422);
    $this->postJson("{$alamat}/shift-kosong/{$kosong->Uuid}/ambil")->assertOk()->assertJsonPath('Status', 'Diajukan');
    $this->putJson("{$alamat}/ketersediaan", ['Baris' => [['HariKe' => 2, 'JamMulai' => null, 'JamSelesai' => null, 'Catatan' => 'Kuliah']]])->assertOk()->assertJsonPath('Jumlah', 1);
    $tukar = $this->postJson("{$alamat}/tukar-shift", ['UuidJadwal' => $shift->Uuid, 'UuidRekan' => $rekan->Uuid, 'Alasan' => 'Acara keluarga'])->assertCreated()->json('Uuid');
    $this->postJson("{$alamat}/tukar-shift/{$tukar}/batal")->assertOk()->assertJsonPath('Status', 'Dibatalkan');

    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($shift->refresh()->Konfirmasi?->value)->toBe('Diterima')
        ->and($milikRekan->refresh()->Konfirmasi)->toBeNull()
        ->and($kosong->refresh()->IdKaryawanPengaju)->toBe($karyawan->Id);

    // Tautan salah = 404 sebelum isi kiriman dibaca.
    $slug = app(ProfilTenant::class)->AmbilSlug($k['Tenant']->Id);
    $this->postJson("/{$slug}/absen/".str_repeat('a', 40)."/jadwal/{$shift->Uuid}/konfirmasi", ['Terima' => true])->assertNotFound();
});

it('D-459 peta & foto Riwayat: titik outlet yang boleh dipakai absen ikut, foto absen hanya milik karyawan itu sendiri (login & tautan)', function (): void {
    [$k, $karyawan, $alamat] = SiapkanAbsensiWeb($this);
    $masuk = $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk()->json('Uuid');

    $this->get($alamat)->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
        ->has('LokasiToko', 1)
        ->where('LokasiToko.0.Nama', $k['Outlet']->Nama)
        ->has('LokasiToko.0.RadiusMeter')
        ->missing('LokasiToko.0.Id')
        ->where('Riwayat.0.Uuid', $masuk)
        ->where('Riwayat.0.FotoMasuk', true)
        ->where('Riwayat.0.FotoKeluar', false)
        ->missing('Riwayat.0.LintangMasuk')
        ->missing('Riwayat.0.PathSwafotoMasuk'));

    $this->get("{$alamat}/foto/{$masuk}/masuk")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get("{$alamat}/foto/{$masuk}/keluar")->assertNotFound();

    // Absensi rekan di usaha yang sama: tetap 404, walau fotonya ada.
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rekan = Karyawan::query()->create(['Nama' => 'Sari Rekan', 'IdOutlet' => $k['Outlet']->Id]);
    Absensi::query()->where('Uuid', $masuk)->firstOrFail()->forceFill(['IdKaryawan' => $rekan->Id])->save();
    $this->get("{$alamat}/foto/{$masuk}/masuk")->assertNotFound();
});

it('D-459 foto Riwayat lewat tautan pribadi: milik pemegang tautan terbuka, tautan salah 404', function (): void {
    [, , $alamat] = SiapkanAbsenTautan($this);
    $this->postJson("{$alamat}/wajah", ['SidikWajah' => [SidikWajahUji(), SidikWajahUji(), SidikWajahUji()], 'Foto' => [SwafotoAbsenWebUji(), SwafotoAbsenWebUji(), SwafotoAbsenWebUji()], 'Persetujuan' => true])->assertCreated();
    $masuk = $this->postJson("{$alamat}/masuk", KirimanAbsenWebUji())->assertOk()->json('Uuid');

    $this->get("{$alamat}/foto/{$masuk}/masuk")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(substr($alamat, 0, -1).(str_ends_with($alamat, 'A') ? 'B' : 'A')."/foto/{$masuk}/masuk")->assertNotFound();
});
