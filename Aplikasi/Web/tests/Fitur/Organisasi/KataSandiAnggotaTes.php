<?php

declare(strict_types=1);

use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Organisasi\Model\TenantPengguna;
use App\Domain\Organisasi\Surel\KataSandiDiubah;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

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
});
