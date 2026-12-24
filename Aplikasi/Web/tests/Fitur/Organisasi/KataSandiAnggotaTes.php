<?php

declare(strict_types=1);

use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\Merek;
use App\Domain\Organisasi\Model\Outlet;
use App\Domain\Organisasi\Model\OutletPengguna;
use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Organisasi\Model\Peran;
use App\Domain\Organisasi\Model\PeranIzin;
use App\Domain\Organisasi\Model\TenantPengguna;
use App\Domain\Organisasi\Surel\KataSandiDiubah;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/** @param  list<IzinTenant>  $izin */
function PelakuPeranKustom(int $idTenant, array $izin, ?int $idOutlet = null): Pengguna
{
    $pelaku = BantuanOrganisasi::TambahAnggota($idTenant, PeranTenantBawaan::Kasir, semuaOutlet: $idOutlet === null);
    BantuanOrganisasi::AturKonteks($idTenant);
    $peran = Peran::query()->create(['Nama' => 'Peran Kustom', 'Bawaan' => false]);

    foreach (array_unique(array_map(fn (IzinTenant $i): string => $i->value, $izin)) as $kunci) {
        PeranIzin::query()->create(['IdPeran' => $peran->Id, 'KunciIzin' => $kunci]);
    }

    TenantPengguna::query()->where('IdTenant', $idTenant)->where('IdPengguna', $pelaku->Id)->update(['IdPeran' => $peran->Id]);

    if ($idOutlet !== null) {
        OutletPengguna::query()->create(['IdOutlet' => $idOutlet, 'IdPengguna' => $pelaku->Id, 'IdPeran' => $peran->Id]);
    }

    return $pelaku;
}

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
    Mail::fake();
});

describe('D-351 atur ulang kata sandi anggota (izin pengguna.ubah)', function (): void {
    it('Pemilik mengatur kata sandi sementara: wajib diganti, tercatat di audit, anggota diberi tahu lewat email', function (): void {
        ['Tenant' => $tenant, 'Pemilik' => $pemilik] = BantuanOrganisasi::BuatTenant();
        $admin = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Admin);

        BantuanOrganisasi::Masuk($this, $pemilik, $tenant->Id)
            ->put("/kelola/pengguna/{$admin->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasNoErrors();

        $segar = Pengguna::query()->findOrFail($admin->Id);
        expect(Hash::check('Sementara2026', $segar->KataSandi))->toBeTrue()
            ->and($segar->WajibGantiKataSandi)->toBeTrue()
            ->and(LogAudit::query()->where('IdTenant', $tenant->Id)->where('Peristiwa', 'pengguna.kata-sandi.atur-ulang')->sole()->IdPengguna)->toBe($pemilik->Id);
        Mail::assertQueued(KataSandiDiubah::class, fn (KataSandiDiubah $surel): bool => $surel->hasTo($admin->Email));
    });

    it('menolak kata sandi lemah dan tidak mengubah apa pun', function (): void {
        ['Tenant' => $tenant, 'Pemilik' => $pemilik] = BantuanOrganisasi::BuatTenant();
        $admin = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Admin);
        $lama = Pengguna::query()->findOrFail($admin->Id)->KataSandi;

        BantuanOrganisasi::Masuk($this, $pemilik, $tenant->Id)
            ->put("/kelola/pengguna/{$admin->Uuid}/kata-sandi", ['KataSandi' => 'pendek1'])
            ->assertSessionHasErrors('KataSandi');

        expect(Pengguna::query()->findOrFail($admin->Id)->KataSandi)->toBe($lama);
    });

    it('Kasir tidak punya izin, Admin tidak bisa mengatur Pemilik atau dirinya sendiri', function (): void {
        ['Tenant' => $tenant, 'Pemilik' => $pemilik] = BantuanOrganisasi::BuatTenant();
        $kasir = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Kasir);
        $admin = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Admin);

        BantuanOrganisasi::Masuk($this, $kasir, $tenant->Id)
            ->put("/kelola/pengguna/{$admin->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertForbidden();
        BantuanOrganisasi::Masuk($this, $admin, $tenant->Id)
            ->put("/kelola/pengguna/{$pemilik->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasErrors(['KataSandi' => 'Hanya Pemilik yang bisa mengatur ulang kata sandi Pemilik lain.']);
        BantuanOrganisasi::Masuk($this, $admin, $tenant->Id)
            ->put("/kelola/pengguna/{$admin->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasErrors('KataSandi');

        expect(Pengguna::query()->findOrFail($pemilik->Id)->WajibGantiKataSandi)->toBeFalse();
    });

    it('anggota tanpa email (kasir PIN saja) ditolak dengan arahan memakai PIN', function (): void {
        ['Tenant' => $tenant, 'Pemilik' => $pemilik] = BantuanOrganisasi::BuatTenant();
        $kasir = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Kasir);
        Pengguna::query()->whereKey($kasir->Id)->update(['Email' => null]);

        BantuanOrganisasi::Masuk($this, $pemilik, $tenant->Id)
            ->put("/kelola/pengguna/{$kasir->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasErrors(['KataSandi' => 'Anggota ini masuk lewat PIN dan tidak punya kata sandi. Atur ulang PIN-nya saja.']);
    });

    it('akun yang juga anggota usaha lain tidak bisa diambil alih lewat atur ulang dari sini', function (): void {
        ['Tenant' => $tenantA, 'Pemilik' => $pemilikA] = BantuanOrganisasi::BuatTenant();
        ['Pemilik' => $pemilikB] = BantuanOrganisasi::BuatTenant();
        TenantPengguna::query()->create([
            'IdTenant' => $tenantA->Id,
            'IdPengguna' => $pemilikB->Id,
            'IdPeran' => BantuanOrganisasi::Peran($tenantA->Id, PeranTenantBawaan::Kasir)->Id,
            'SemuaOutlet' => true,
        ]);
        $lama = Pengguna::query()->findOrFail($pemilikB->Id)->KataSandi;

        BantuanOrganisasi::Masuk($this, $pemilikA, $tenantA->Id)
            ->put("/kelola/pengguna/{$pemilikB->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasErrors('KataSandi');

        expect(Pengguna::query()->findOrFail($pemilikB->Id)->KataSandi)->toBe($lama);
        Mail::assertNothingQueued();
    });

    it('anggota tenant lain tidak bisa disentuh (isolasi tenant)', function (): void {
        ['Tenant' => $tenantA, 'Pemilik' => $pemilikA] = BantuanOrganisasi::BuatTenant();
        ['Tenant' => $tenantB] = BantuanOrganisasi::BuatTenant();
        $adminB = BantuanOrganisasi::TambahAnggota($tenantB->Id, PeranTenantBawaan::Admin);

        BantuanOrganisasi::Masuk($this, $pemilikA, $tenantA->Id)
            ->put("/kelola/pengguna/{$adminB->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertNotFound();

        expect(Pengguna::query()->findOrFail($adminB->Id)->WajibGantiKataSandi)->toBeFalse();
    });

    it('anti-eskalasi: peran kustom tidak bisa mengambil alih atau mengubah anggota yang izinnya lebih tinggi', function (): void {
        ['Tenant' => $tenant] = BantuanOrganisasi::BuatTenant();
        $akuntan = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Akuntan);
        $kasir = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Kasir);
        $sdm = PelakuPeranKustom($tenant->Id, [IzinTenant::PenggunaLihat, IzinTenant::PenggunaUbah, ...PeranTenantBawaan::Kasir->AmbilIzin()]);
        $peranKasir = BantuanOrganisasi::Peran($tenant->Id, PeranTenantBawaan::Kasir);
        $lama = Pengguna::query()->findOrFail($akuntan->Id)->KataSandi;

        BantuanOrganisasi::Masuk($this, $sdm, $tenant->Id)
            ->put("/kelola/pengguna/{$akuntan->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasErrors(['KataSandi' => 'Anggota ini punya izin yang tidak Anda miliki. Minta Pemilik mengatur ulang kata sandinya.']);
        BantuanOrganisasi::Masuk($this, $sdm, $tenant->Id)
            ->put("/kelola/pengguna/{$akuntan->Uuid}/akses", ['Peran' => $peranKasir->Uuid, 'SemuaOutlet' => true])
            ->assertSessionHasErrors('Umum');
        BantuanOrganisasi::Masuk($this, $sdm, $tenant->Id)
            ->put("/kelola/pengguna/{$kasir->Uuid}/kata-sandi", ['KataSandi' => 'Sementara2026'])
            ->assertSessionHasNoErrors();

        expect(Pengguna::query()->findOrFail($akuntan->Id)->KataSandi)->toBe($lama)
            ->and(TenantPengguna::query()->where('IdPengguna', $akuntan->Id)->value('IdPeran'))->not->toBe($peranKasir->Id)
            ->and(Pengguna::query()->findOrFail($kasir->Id)->WajibGantiKataSandi)->toBeTrue();
    });

    it('anti-eskalasi PIN: tidak bisa membuat PIN orang yang berhak menyetujui hal di luar izin pelaku', function (): void {
        ['Tenant' => $tenant] = BantuanOrganisasi::BuatTenant();
        $supervisor = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Supervisor);
        $gudang = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::StafGudang);
        $pelaku = PelakuPeranKustom($tenant->Id, [IzinTenant::PenggunaLihat, IzinTenant::PenggunaPinAtur]);
        $masuk = fn () => BantuanOrganisasi::Masuk($this, $pelaku, $tenant->Id);

        $masuk()->put("/kelola/pengguna/{$supervisor->Uuid}/pin", ['Pin' => '703518', 'KonfirmasiPin' => '703518'])->assertSessionHasErrors('Pin');
        // Staf gudang punya izin yang tidak dimiliki pelaku, tetapi tidak satu pun terbuka hanya dengan PIN.
        $masuk()->put("/kelola/pengguna/{$gudang->Uuid}/pin", ['Pin' => '703518', 'KonfirmasiPin' => '703518'])->assertSessionHasNoErrors();

        expect(TenantPengguna::query()->where('IdPengguna', $supervisor->Id)->value('HashPin'))->toBeNull()
            ->and(TenantPengguna::query()->where('IdPengguna', $gudang->Id)->value('HashPin'))->not->toBeNull();
    });

    it('pelaku satu outlet tidak bisa menonaktifkan anggota outlet lain', function (): void {
        ['Tenant' => $tenant] = BantuanOrganisasi::BuatTenant();
        BantuanOrganisasi::AturKonteks($tenant->Id);
        $utama = Outlet::query()->orderBy('Id')->firstOrFail();
        $solo = Outlet::query()->create(['IdMerek' => Merek::query()->value('Id'), 'Kode' => 'SOLO', 'Nama' => 'Cabang Solo']);
        $pelaku = PelakuPeranKustom($tenant->Id, [IzinTenant::PenggunaLihat, IzinTenant::PenggunaNonaktifkan, ...PeranTenantBawaan::Kasir->AmbilIzin()], $solo->Id);
        $kasirUtama = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Kasir, semuaOutlet: false);
        $kasirSolo = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Kasir, semuaOutlet: false);
        $peranKasir = BantuanOrganisasi::Peran($tenant->Id, PeranTenantBawaan::Kasir);
        BantuanOrganisasi::AturKonteks($tenant->Id);
        OutletPengguna::query()->create(['IdOutlet' => $utama->Id, 'IdPengguna' => $kasirUtama->Id, 'IdPeran' => $peranKasir->Id]);
        OutletPengguna::query()->create(['IdOutlet' => $solo->Id, 'IdPengguna' => $kasirSolo->Id, 'IdPeran' => $peranKasir->Id]);

        foreach ([[$kasirUtama, 'Aktif'], [$kasirSolo, 'Nonaktif']] as [$target, $status]) {
            BantuanOrganisasi::Masuk($this, $pelaku, $tenant->Id)->post('/kelola/tim/status', ['Aksi' => 'Nonaktifkan', 'UuidPengguna' => $target->Uuid]);
            expect(TenantPengguna::query()->where('IdPengguna', $target->Id)->sole()->Status->value)->toBe($status);
        }
    });
});
