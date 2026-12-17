<?php

declare(strict_types=1);

use App\Domain\Pengelola\Tenant\Layanan\PenyusunDiagnosisTenant;
use App\Domain\Pengelola\TimInternal\Enum\PeranPengelolaBawaan;
use App\Domain\Tenant\Enum\AplikasiRilis;
use App\Domain\Tenant\Enum\StatusLangganan;
use App\Domain\Tenant\Model\Langganan;
use App\Domain\Tenant\Model\RilisAplikasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanPerangkat;
use Tests\Pendukung\Pengelola\BantuanPengelola;
use Tests\Pendukung\Pengelola\BantuanTenantPengelola;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-432 (P-07): diagnosis "tenant ini kenapa" di tampilan 360°. Dinilai dari angka yang sudah dikumpulkan, jadi tes
 * penilaiannya memakai data langsung, dan dua tes lewat halaman memastikan kabelnya sampai ke Inertia.
 */

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-17 10:00:00', 'Asia/Jakarta'));
    BantuanPendaftaran::SiapkanPrasyarat();
});

/** @return array{Data: list<array<string, mixed>>, JumlahAktif: int, JumlahOffline: int, TotalOutboxTertunda: int} */
function PerangkatUjiDiagnosis(array $data = []): array
{
    return ['Data' => $data, 'JumlahAktif' => count($data), 'JumlahOffline' => count(array_filter($data, fn (array $p): bool => $p['LamaOffline'] ?? false)), 'TotalOutboxTertunda' => 0];
}

function KodeTemuan(array $hasil): array
{
    return array_column($hasil['Temuan'], 'Kode');
}

function PerangkatSehatDiagnosis(): array
{
    return PerangkatUjiDiagnosis([['Dicabut' => false, 'LamaOffline' => false, 'OutboxTertunda' => 0, 'VersiAplikasi' => null, 'Platform' => null]]);
}

describe('D-432 penilaian diagnosis tenant', function (): void {
    it('tenant sehat tanpa temuan bertingkat Aman, dan menyebut apa yang diperiksa', function (): void {
        $hasil = app(PenyusunDiagnosisTenant::class)->Susun(
            'Aktif',
            ['Status' => 'Aktif'],
            PerangkatSehatDiagnosis(),
            ['Data' => [], 'JumlahTerbuka' => 0, 'TotalTerbuka' => '0.00'],
            ['Data' => [], 'JumlahTerbuka' => 0, 'JumlahLewatSla' => 0],
            [['Label' => 'Outlet', 'Pakai' => 1, 'Batas' => 3]],
            null,
            ['Kategori' => 'Sehat', 'Skor' => 90],
        );

        expect($hasil['Tingkat'])->toBe('Aman')
            ->and($hasil['Temuan'])->toBe([])
            ->and($hasil['Diperiksa'])->toContain('Tagihan', 'Tiket dukungan', 'Langganan')
            ->and($hasil['TidakDiperiksa'])->toBe([]);
    });

    it('tanpa izin tagihan dan tiket, bagian itu disebut tidak diperiksa dan bukan dianggap sehat', function (): void {
        $hasil = app(PenyusunDiagnosisTenant::class)->Susun('Aktif', ['Status' => 'Aktif'], PerangkatSehatDiagnosis(), null, null, [], null, null);

        expect($hasil['TidakDiperiksa'])->toHaveCount(2)
            ->and($hasil['Diperiksa'])->not->toContain('Tagihan');
    });

    it('urut dari yang paling mendesak: ditangguhkan, kuota penuh, lalu tiket lewat SLA', function (): void {
        $hasil = app(PenyusunDiagnosisTenant::class)->Susun(
            'Aktif',
            ['Status' => 'Ditangguhkan'],
            PerangkatSehatDiagnosis(),
            null,
            ['Data' => [], 'JumlahTerbuka' => 2, 'JumlahLewatSla' => 1],
            [['Label' => 'Transaksi bulan ini', 'Pakai' => 300, 'Batas' => 300], ['Label' => 'Outlet', 'Pakai' => 9, 'Batas' => 10], ['Label' => 'Pengguna', 'Pakai' => 1, 'Batas' => null]],
            null,
            null,
        );

        expect(KodeTemuan($hasil))->toBe(['langganan-ditangguhkan', 'kuota-transaksi-bulan-ini', 'kuota-outlet', 'tiket-lewat-sla'])
            ->and($hasil['Tingkat'])->toBe('Bahaya')
            ->and($hasil['Temuan'][0]['Tab'])->toBe('tagihan')
            ->and($hasil['Temuan'][2]['Tingkat'])->toBe('Perhatian');
    });

    it('uji coba: hampir habis diperingatkan, yang sudah lewat jadi bahaya, yang masih lama tidak disebut', function (): void {
        $nilai = fn (string $berakhir): array => KodeTemuan(app(PenyusunDiagnosisTenant::class)->Susun('Aktif', ['Status' => 'Trial', 'TrialBerakhirPada' => $berakhir], PerangkatSehatDiagnosis(), null, null, [], null, null));

        expect($nilai('2026-12-19T00:00:00+07:00'))->toBe(['trial-hampir-habis'])
            ->and($nilai('2026-12-15T00:00:00+07:00'))->toBe(['trial-lewat'])
            ->and($nilai('2026-12-30T00:00:00+07:00'))->toBe([]);
    });

    it('tagihan terbuka: jatuh tempo jadi perhatian, belum jatuh tempo hanya info, dan tidak diulang saat sudah tertunggak', function (): void {
        $s = app(PenyusunDiagnosisTenant::class);
        $terbuka = fn (string $status): array => ['Data' => [['Status' => $status]], 'JumlahTerbuka' => 1, 'TotalTerbuka' => '249000.00'];

        $lewat = $s->Susun('Aktif', ['Status' => 'Aktif'], PerangkatSehatDiagnosis(), $terbuka('JatuhTempo'), null, [], null, null);
        $belum = $s->Susun('Aktif', ['Status' => 'Aktif'], PerangkatSehatDiagnosis(), $terbuka('Terbit'), null, [], null, null);
        $tertunggak = $s->Susun('Aktif', ['Status' => 'Tertunggak'], PerangkatSehatDiagnosis(), $terbuka('JatuhTempo'), null, [], null, null);

        expect($lewat['Temuan'][0]['Tingkat'])->toBe('Perhatian')
            ->and($lewat['Temuan'][0]['Uraian'])->toContain('Rp 249.000')
            ->and($belum['Temuan'][0]['Tingkat'])->toBe('Info')
            ->and(KodeTemuan($tertunggak))->toBe(['langganan-tertunggak']);
    });

    it('QRIS ditolak dan skor berisiko jadi perhatian, dan akun ditutup tidak dinilai lagi', function (): void {
        $s = app(PenyusunDiagnosisTenant::class);
        $hasil = $s->Susun('Aktif', ['Status' => 'Aktif'], PerangkatSehatDiagnosis(), null, null, [], ['Status' => 'Ditolak', 'AlasanPenolakan' => 'Foto KTP buram'], ['Kategori' => 'Berisiko', 'Skor' => 20]);
        $ditutup = $s->Susun('Ditutup', ['Status' => 'Berhenti'], PerangkatUjiDiagnosis(), null, null, [], ['Status' => 'Ditolak'], ['Kategori' => 'Berisiko', 'Skor' => 1]);

        expect(KodeTemuan($hasil))->toBe(['qris-ditolak', 'kesehatan-berisiko'])
            ->and($hasil['Temuan'][0]['Uraian'])->toBe('Foto KTP buram')
            ->and(KodeTemuan($ditutup))->toBe(['akun-ditutup']);
    });

    it('perangkat lama offline dengan data belum terkirim jadi bahaya, perangkat dicabut tidak dihitung', function (): void {
        $hasil = app(PenyusunDiagnosisTenant::class)->Susun('Aktif', ['Status' => 'Aktif'], PerangkatUjiDiagnosis([
            ['Dicabut' => false, 'LamaOffline' => true, 'OutboxTertunda' => 4],
            ['Dicabut' => true, 'LamaOffline' => false, 'OutboxTertunda' => 99],
        ]), null, null, [], null, null);

        expect(KodeTemuan($hasil))->toBe(['perangkat-antrean-macet'])
            ->and($hasil['Temuan'][0]['Uraian'])->toContain('4 data');
    });
});

describe('D-432 diagnosis di halaman 360°', function (): void {
    it('membaca perangkat sungguhan: versi di bawah minimum dan antrean macet muncul di Inertia, urut bahaya dulu', function (): void {
        RilisAplikasi::query()->create([
            'Aplikasi' => AplikasiRilis::Pos->value, 'Platform' => 'Android', 'Kanal' => 'Stabil', 'Versi' => '1.0.47',
            'Status' => 'Aktif', 'PersenRollout' => 100, 'VersiMinimum' => '1.0.40', 'VersiMinimumBerlakuPada' => now()->subDay(),
        ]);
        $tenant = BantuanTenantPengelola::BuatTenant('Kopi Diagnosis', 'diag@kopi.id');
        Langganan::query()->where('IdTenant', $tenant->Id)->update(['Status' => StatusLangganan::Aktif->value]);
        ['Perangkat' => $perangkat] = BantuanPerangkat::BuatDanAktifkan($this, $tenant->Id, null, 'Kasir Depan');
        DB::table('Perangkat')->where('Id', $perangkat->Id)->update([
            'VersiAplikasi' => '1.0.0+1', 'TerakhirAktifPada' => now()->subDays(10), 'JumlahOutboxTertunda' => 3,
        ]);
        BantuanTenantPengelola::Masuk($this, PeranPengelolaBawaan::SuperAdmin);

        $this->get(BantuanPengelola::Url("/tenant/{$tenant->Uuid}"))->assertOk()->assertInertia(
            fn (AssertableInertia $h) => $h->where('Tenant.Diagnosis.Tingkat', 'Bahaya')
                ->where('Tenant.Diagnosis.Temuan.0.Tingkat', 'Bahaya')
                ->where('Tenant.Diagnosis.TidakDiperiksa', [])
                ->where('Tenant.Diagnosis.Temuan', fn ($temuan) => collect($temuan)->pluck('Kode')->contains('perangkat-antrean-macet') && collect($temuan)->pluck('Kode')->contains('versi-dibawah-minimum')),
        );
    });

    it('Dukungan tanpa izin tagihan melihat diagnosis dengan catatan tagihan tidak diperiksa', function (): void {
        $tenant = BantuanTenantPengelola::BuatTenant('Toko Dukungan', 'dukung@toko.id');
        BantuanTenantPengelola::Masuk($this, PeranPengelolaBawaan::Dukungan);

        $this->get(BantuanPengelola::Url("/tenant/{$tenant->Uuid}"))->assertOk()->assertInertia(
            fn (AssertableInertia $h) => $h->has('Tenant.Diagnosis.Diperiksa')->where('Tenant.Diagnosis.TidakDiperiksa', fn ($daftar) => collect($daftar)->contains(fn ($d) => str_starts_with((string) $d, 'Tagihan'))),
        );
    });
});
