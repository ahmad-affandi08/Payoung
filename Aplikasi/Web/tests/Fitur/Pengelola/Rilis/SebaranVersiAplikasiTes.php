<?php

declare(strict_types=1);

use App\Domain\Pengelola\TimInternal\Enum\PeranPengelolaBawaan;
use App\Domain\Pengelola\TimInternal\Model\LogAuditPengelola;
use App\Domain\Tenant\Enum\AplikasiRilis;
use App\Domain\Tenant\Model\RilisAplikasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Organisasi\BantuanPerangkat;
use Tests\Pendukung\Pengelola\BantuanPengelola;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-431 (P-10): sebaran versi aplikasi kasir di perangkat aktif. Setelah rilis, pengelola melihat berapa perangkat yang
 * sudah memperbarui dan usaha mana yang masih di versi lama.
 */

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'Asia/Jakarta'));
    BantuanPendaftaran::SiapkanPrasyarat();
    Mail::fake();
});

afterEach(fn () => Carbon::setTestNow());

function PerangkatDenganVersi(object $tes, int $idTenant, ?string $versi, string $nama, bool $dicabut = false, bool $aktifBaru = true): int
{
    ['Perangkat' => $perangkat] = BantuanPerangkat::BuatDanAktifkan($tes, $idTenant, null, $nama);
    DB::table('Perangkat')->where('Id', $perangkat->Id)->update([
        'VersiAplikasi' => $versi,
        'TerakhirAktifPada' => $aktifBaru ? now() : now()->subDays(30),
        'DicabutPada' => $dicabut ? now() : null,
    ]);

    return (int) $perangkat->Id;
}

describe('D-431 sebaran versi aplikasi kasir', function (): void {
    it('menghitung per versi tanpa build, menandai lama/di bawah minimum, dan menunjuk usaha di versi lama', function (): void {
        RilisAplikasi::query()->create([
            'Aplikasi' => AplikasiRilis::Pos->value, 'Platform' => 'Android', 'Kanal' => 'Stabil', 'Versi' => '1.0.47',
            'Status' => 'Aktif', 'PersenRollout' => 100, 'VersiMinimum' => '1.0.40', 'VersiMinimumBerlakuPada' => now()->subDay(),
        ]);
        ['Tenant' => $a] = BantuanOrganisasi::BuatTenant('Kopi Alfa');
        ['Tenant' => $b] = BantuanOrganisasi::BuatTenant('Roti Beta');
        PerangkatDenganVersi($this, $a->Id, '1.0.47+61', 'Kasir 1');
        PerangkatDenganVersi($this, $a->Id, '1.0.46+60', 'Kasir 2', aktifBaru: false);
        PerangkatDenganVersi($this, $b->Id, '1.0.0', 'Kasir 3');
        // Perangkat yang dicabut tidak dihitung.
        PerangkatDenganVersi($this, $b->Id, '0.9.0', 'Kasir 4', dicabut: true);

        $this->actingAs(BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Teknis), 'pengelola')->withSession(BantuanPengelola::SesiTerverifikasi());
        $this->get(BantuanPengelola::Url('/rilis/sebaran-versi'))->assertOk()->assertInertia(
            fn (AssertableInertia $h) => $h->component('Pengelola/Rilis/SebaranVersi')
                ->has('Sebaran', 1)
                ->where('Sebaran.0.Platform', 'Android')
                ->where('Sebaran.0.VersiTerbaru', '1.0.47')
                ->where('Sebaran.0.VersiMinimal', '1.0.40')
                ->where('Sebaran.0.TotalPerangkat', 3)
                ->where('Sebaran.0.PerangkatLama', 2)
                ->where('Sebaran.0.Baris.0.Versi', '1.0.47')
                ->where('Sebaran.0.Baris.0.Status', 'Terbaru')
                ->where('Sebaran.0.Baris.0.Persen', 33)
                ->where('Sebaran.0.Baris.1.Versi', '1.0.46')
                ->where('Sebaran.0.Baris.1.Status', 'Lama')
                ->where('Sebaran.0.Baris.1.JumlahAktif', 0)
                ->where('Sebaran.0.Baris.2.Versi', '1.0.0')
                ->where('Sebaran.0.Baris.2.Status', 'DiBawahMinimum')
                ->where('Sebaran.0.TenantLama.0.NamaTenant', 'Kopi Alfa')
                ->where('Sebaran.0.TenantLama.0.PerangkatLama', 1)
                ->where('Sebaran.0.TenantLama.0.PerangkatTotal', 2)
                ->where('Sebaran.0.TenantLama.0.VersiTerendah', '1.0.46')
                ->where('Sebaran.0.TenantLama.1.NamaTenant', 'Roti Beta')
                ->where('Sebaran.0.TenantLama.1.PerangkatTotal', 1),
        );
        // Membaca lintas tenant selalu meninggalkan jejak audit.
        expect(LogAuditPengelola::query()->where('Aksi', 'tenant.data.akses')->count())->toBeGreaterThan(0);
    });

    it('tanpa rilis aktif semua versi dianggap terbaru, dan Keuangan tidak boleh membukanya', function (): void {
        ['Tenant' => $a] = BantuanOrganisasi::BuatTenant('Toko Gamma');
        PerangkatDenganVersi($this, $a->Id, '1.0.3', 'Kasir 1');

        $this->actingAs(BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Keuangan), 'pengelola')->withSession(BantuanPengelola::SesiTerverifikasi());
        $this->get(BantuanPengelola::Url('/rilis/sebaran-versi'))->assertForbidden();

        $this->actingAs(BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Teknis), 'pengelola')->withSession(BantuanPengelola::SesiTerverifikasi());
        $this->get(BantuanPengelola::Url('/rilis/sebaran-versi'))->assertOk()->assertInertia(
            fn (AssertableInertia $h) => $h->where('Sebaran.0.VersiTerbaru', null)->where('Sebaran.0.Baris.0.Status', 'Terbaru')->where('Sebaran.0.PerangkatLama', 0)->where('Sebaran.0.TenantLama', []),
        );
    });
});
