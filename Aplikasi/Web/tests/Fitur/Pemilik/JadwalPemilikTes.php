<?php

declare(strict_types=1);

use App\Domain\Bersama\Peristiwa\PeristiwaIntegrasi;
use App\Domain\Karyawan\Aksi\KelolaTukarShift;
use App\Domain\Karyawan\Enum\KonfirmasiJadwal;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Enum\StatusTukarShift;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KebutuhanStaf;
use App\Domain\Karyawan\Model\PermintaanTukarShift;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Kasir\Model\Shift;
use App\Domain\Kasir\Penangan\BeritahuSelisihKasShift;
use App\Domain\Kasir\Tugas\BeritahuSelisihKasShiftTugas;
use App\Domain\Organisasi\Enum\JenisNotifikasiPengguna;
use App\Domain\Organisasi\Model\NotifikasiPengguna;
use App\Domain\Organisasi\Model\Pengguna;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Penjualan\BantuanPenjualan;
use Tests\Pendukung\Tenant\BantuanAutentikasi;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-366: Aplikasi Owner memutuskan shift kosong & tukar shift (D-361), melihat jadwal hari ini, kekurangan staf, dan
 * shift yang ditolak karyawan, serta menerima kabar seketika saat shift ditutup dengan selisih kas di luar toleransi.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
    // Senin 21 September 2026 pukul 10.00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-09-21 03:00:00', 'UTC'));
});

/** @return array{0: array<string, mixed>, 1: Karyawan, 2: Karyawan, 3: array<string, string>} */
function SiapkanJadwalPemilikUji(object $tes, string $nama = 'Kedai Jadwal Owner'): array
{
    $k = BantuanPenjualan::Siapkan($tes, $nama);
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $rina = Karyawan::query()->create(['Nama' => 'Rina Kartika Sari', 'IdOutlet' => $k['Outlet']->Id]);
    $dimas = Karyawan::query()->create(['Nama' => 'Dimas Pratama', 'IdOutlet' => $k['Outlet']->Id]);
    /** @var Pengguna $pemilik */
    $pemilik = $k['Pemilik'];
    $pemilik->forceFill(['EmailDiverifikasiPada' => now()])->save();
    $token = (string) $tes->postJson('/api/pemilik/v1/masuk', ['Email' => $pemilik->Email, 'KataSandi' => BantuanAutentikasi::KATA_SANDI, 'NamaPerangkat' => 'HP Uji'])->assertOk()->json('Token');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    return [$k, $rina, $dimas, ['Authorization' => "Bearer {$token}", 'X-Tenant' => $k['Tenant']->Uuid, 'X-Versi-Aplikasi' => '1.0.4']];
}

it('shift kosong yang diambil karyawan dan tukar shift tampil di persetujuan Owner, lalu diputuskan dengan aturan back-office', function (): void {
    [$k, $rina, $dimas, $kepala] = SiapkanJadwalPemilikUji($this);
    $kosong = ShiftTerbuka::query()->create([
        'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-26', 'JamMulai' => '17:00', 'JamSelesai' => '22:00', 'Catatan' => 'Malam Minggu ramai',
        'Status' => StatusShiftTerbuka::Diajukan, 'IdKaryawanPengaju' => $rina->Id, 'DiajukanPada' => now(),
    ]);
    $shiftRina = JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-24', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    $tukar = app(KelolaTukarShift::class);
    $p = $tukar->Ajukan($rina, $shiftRina->Uuid, $dimas->Uuid, null, 'Wisuda adik');
    $tukar->Tanggapi($dimas, $p->Uuid, true);

    $this->withHeaders($kepala)->getJson('/api/pemilik/v1/persetujuan-dokumen')->assertOk()
        ->assertJsonPath('ShiftKosong.0.Uuid', $kosong->Uuid)
        ->assertJsonPath('ShiftKosong.0.NamaKaryawan', 'Rina Kartika Sari')
        ->assertJsonPath('ShiftKosong.0.JamMulai', '17:00')
        ->assertJsonPath('ShiftKosong.0.NamaOutlet', $k['Outlet']->Nama)
        ->assertJsonPath('TukarShift.0.Uuid', $p->Uuid)
        ->assertJsonPath('TukarShift.0.Pemohon', 'Rina Kartika Sari')
        ->assertJsonPath('TukarShift.0.Rekan', 'Dimas Pratama')
        ->assertJsonPath('TukarShift.0.Alasan', 'Wisuda adik');

    $this->withHeaders($kepala)->postJson("/api/pemilik/v1/persetujuan-dokumen/shift-kosong/{$kosong->Uuid}/setujui")->assertOk()->assertJsonPath('Dokumen.Status', 'Terisi');
    $this->withHeaders($kepala)->postJson("/api/pemilik/v1/persetujuan-dokumen/shift-kosong/{$kosong->Uuid}/setujui")->assertStatus(422);
    $this->withHeaders($kepala)->postJson("/api/pemilik/v1/persetujuan-dokumen/tukar-shift/{$p->Uuid}/tolak", ['Alasan' => 'x'])->assertStatus(422);
    $this->withHeaders($kepala)->postJson("/api/pemilik/v1/persetujuan-dokumen/tukar-shift/{$p->Uuid}/tolak", ['Alasan' => 'Dimas sudah penuh minggu ini'])->assertOk()->assertJsonPath('Dokumen.Status', 'Ditolak');
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    expect(JadwalKerja::query()->where('IdKaryawan', $rina->Id)->whereDate('Tanggal', '2026-09-26')->exists())->toBeTrue()
        ->and(PermintaanTukarShift::query()->whereKey($p->Id)->value('Status'))->toBe(StatusTukarShift::Ditolak)
        ->and($shiftRina->refresh()->IdKaryawan)->toBe($rina->Id);
    $this->withHeaders($kepala)->getJson('/api/pemilik/v1/persetujuan-dokumen')->assertOk()->assertJsonPath('ShiftKosong', [])->assertJsonPath('TukarShift', []);
});

it('isolasi tenant: shift kosong tenant lain = 422 tanpa mengubah apa pun', function (): void {
    [$a] = SiapkanJadwalPemilikUji($this, 'Kedai A');
    $rinaA = Karyawan::query()->where('Nama', 'Rina Kartika Sari')->firstOrFail();
    $milikA = ShiftTerbuka::query()->create(['IdOutlet' => $a['Outlet']->Id, 'Tanggal' => '2026-09-26', 'JamMulai' => '17:00', 'JamSelesai' => '22:00', 'Status' => StatusShiftTerbuka::Diajukan, 'IdKaryawanPengaju' => $rinaA->Id, 'DiajukanPada' => now()]);
    [$b, , , $kepalaB] = SiapkanJadwalPemilikUji($this, 'Kedai B');

    $this->withHeaders($kepalaB)->postJson("/api/pemilik/v1/persetujuan-dokumen/shift-kosong/{$milikA->Uuid}/setujui")->assertStatus(422);
    BantuanOrganisasi::AturKonteks($a['Tenant']->Id);
    expect($milikA->refresh()->Status)->toBe(StatusShiftTerbuka::Diajukan);
});

it('pantau karyawan memuat jadwal hari ini, kekurangan staf, dan shift yang ditolak karyawan (hanya jadwal terbit)', function (): void {
    [$k, $rina, $dimas, $kepala] = SiapkanJadwalPemilikUji($this);
    KebutuhanStaf::query()->create(['IdOutlet' => $k['Outlet']->Id, 'HariKe' => 1, 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Minimal' => 2]);
    JadwalKerja::query()->create(['IdKaryawan' => $rina->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-21', 'JamMulai' => '08:00', 'JamSelesai' => '16:00']);
    // Draf tidak dihitung sebagai staf terjadwal.
    JadwalKerja::query()->create(['IdKaryawan' => $dimas->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-21', 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Draf' => true]);
    JadwalKerja::query()->create(['IdKaryawan' => $dimas->Id, 'IdOutlet' => $k['Outlet']->Id, 'Tanggal' => '2026-09-23', 'JamMulai' => '10:00', 'JamSelesai' => '18:00', 'Konfirmasi' => KonfirmasiJadwal::Ditolak, 'AlasanTolak' => 'Ujian kuliah']);

    $this->withHeaders($kepala)->getJson('/api/pemilik/v1/karyawan')->assertOk()
        ->assertJsonPath('JadwalHariIni', [['NamaKaryawan' => 'Rina Kartika Sari', 'NamaOutlet' => $k['Outlet']->Nama, 'Jadwal' => '08:00–16:00', 'Cuti' => false, 'TidakBisa' => false]])
        ->assertJsonPath('KurangStaf', [['NamaOutlet' => $k['Outlet']->Nama, 'JamMulai' => '08:00', 'JamSelesai' => '16:00', 'Minimal' => 2, 'Terjadwal' => 1, 'Kurang' => 1]])
        ->assertJsonPath('ShiftDitolak', [['Tanggal' => '2026-09-23', 'NamaKaryawan' => 'Dimas Pratama', 'NamaOutlet' => $k['Outlet']->Nama, 'Jadwal' => '10:00–18:00', 'Alasan' => 'Ujian kuliah']]);
});

it('shift ditutup dengan selisih kas di luar toleransi dikabarkan seketika sekali, di dalam toleransi tidak', function (): void {
    [$k] = SiapkanJadwalPemilikUji($this);
    $shift = Shift::query()->where('Uuid', $k['UuidShift'])->firstOrFail();
    $kabar = fn (): array => NotifikasiPengguna::query()->where('Jenis', JenisNotifikasiPengguna::SelisihKas->value)->get()->all();
    $tutup = fn (string $selisih, string $kunci): PeristiwaIntegrasi => new PeristiwaIntegrasi($k['Tenant']->Id, 'shift.ditutup', $shift->Id, [
        'Uuid' => $shift->Uuid, 'KasSeharusnya' => '1250000.00', 'KasAktual' => bcadd('1250000.00', $selisih, 2), 'Selisih' => $selisih,
    ], $kunci);

    expect(Event::hasListeners(PeristiwaIntegrasi::class))->toBeTrue();
    // Toleransi bawaan Rp 10.000: kurang Rp 5.000 tidak dikabarkan.
    app(BeritahuSelisihKasShift::class)->handle($tutup('-5000.00', '1'));
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($kabar())->toBe([]);

    app(BeritahuSelisihKasShift::class)->handle($tutup('-25000.00', '1'));
    app(BeritahuSelisihKasShift::class)->handle($tutup('-25000.00', '1'));
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    $daftar = $kabar();
    expect($daftar)->toHaveCount(1)
        ->and($daftar[0]->IdPengguna)->toBe($k['Pemilik']->Id)
        ->and($daftar[0]->Judul)->toBe('Kas shift kurang Rp 25.000')
        ->and($daftar[0]->Isi)->toContain('Kas seharusnya Rp 1.250.000, dihitung Rp 1.225.000')
        ->and($daftar[0]->Data['Tautan'])->toBe('shift');

    // Tutup ulang setelah buka ulang = kejadian baru.
    app(BeritahuSelisihKasShift::class)->handle($tutup('30000.00', '2'));
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
    expect($kabar())->toHaveCount(2)->and($kabar()[1]->Judul)->toBe('Kas shift lebih Rp 30.000');
});

it('D-374 kabar selisih kas hanya mengantrekan tugas untuk penutupan shift berselisih, bukan setiap peristiwa integrasi', function (): void {
    Queue::fake();

    event(new PeristiwaIntegrasi(1, 'produk.diubah', 10, ['Uuid' => 'X']));
    event(new PeristiwaIntegrasi(1, 'stok.disesuaikan', 11, ['Uuid' => 'Y']));
    event(new PeristiwaIntegrasi(1, 'shift.ditutup', 12, ['Uuid' => 'Z']));
    Queue::assertNotPushed(BeritahuSelisihKasShiftTugas::class);

    event(new PeristiwaIntegrasi(1, 'shift.ditutup', 12, ['Uuid' => 'Z', 'Selisih' => '-25000.00', 'KasSeharusnya' => '100000.00', 'KasAktual' => '75000.00'], 'K1'));
    Queue::assertPushed(BeritahuSelisihKasShiftTugas::class, fn (BeritahuSelisihKasShiftTugas $t): bool => $t->idTenant === 1 && $t->idShift === 12 && $t->kunci === 'K1');
});
