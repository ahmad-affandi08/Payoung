<?php

declare(strict_types=1);

use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Model\PeranIzin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

it('tiap rute throttle angka punya penghitung sendiri: memuat gambar tidak menghabiskan jatah tombol Pesan', function (): void {
    Route::get('/uji-batas/gambar/{nomor}', fn () => 'ok')->middleware('throttle:5,1')->name('uji.gambar');
    Route::get('/uji-batas/pesan', fn () => 'ok')->middleware('throttle:2,1')->name('uji.pesan');

    foreach (range(1, 5) as $nomor) {
        $this->get("/uji-batas/gambar/{$nomor}")->assertOk();
    }

    // Parameter berbeda tetap satu rute, jadi batasnya tetap berlaku.
    $this->get('/uji-batas/gambar/6')->assertStatus(429);
    $this->get('/uji-batas/pesan')->assertOk();
    $this->get('/uji-batas/pesan')->assertOk();
    $this->get('/uji-batas/pesan')->assertStatus(429);
});

it('masuk yang berhasil tidak menghabiskan jatah percobaan per IP (wifi toko dipakai banyak staf)', function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
    ['Pemilik' => $pemilik] = BantuanOrganisasi::BuatTenant();
    $pemilik->forceFill(['KataSandi' => 'RahasiaToko2026'])->save();

    foreach (range(1, 22) as $ke) {
        $this->post('/masuk', ['Email' => $pemilik->Email, 'KataSandi' => 'RahasiaToko2026'])->assertSessionHasNoErrors();
        auth('web')->logout();
    }

    foreach (range(1, 5) as $ke) {
        $this->post('/masuk', ['Email' => $pemilik->Email, 'KataSandi' => 'salah-terus'])->assertSessionHasErrors(['Email' => 'Email atau kata sandi salah.']);
    }

    // Percobaan keenam ditahan walau kata sandinya benar.
    $this->post('/masuk', ['Email' => $pemilik->Email, 'KataSandi' => 'RahasiaToko2026'])->assertSessionHasErrors('Email');
});

it('izin pengguna dibaca sekali per permintaan dan langsung segar setelah peran berubah', function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
    ['Tenant' => $tenant] = BantuanOrganisasi::BuatTenant();
    $kasir = BantuanOrganisasi::TambahAnggota($tenant->Id, PeranTenantBawaan::Kasir);
    BantuanOrganisasi::AturKonteks($tenant->Id);
    app(AksesPengguna::class)->Lupakan();
    $jumlah = 0;
    DB::listen(function ($kueri) use (&$jumlah): void {
        $jumlah += str_contains($kueri->sql, 'from `PeranIzin`') ? 1 : 0;
    });
    $cek = fn (): bool => app(AksesPengguna::class)->CekIzin($tenant->Id, $kasir->Id, IzinTenant::PenjualanVoid);

    expect($cek())->toBeFalse()->and($cek())->toBeFalse()->and($jumlah)->toBe(1);

    PeranIzin::query()->create(['IdPeran' => BantuanOrganisasi::Peran($tenant->Id, PeranTenantBawaan::Kasir)->Id, 'KunciIzin' => IzinTenant::PenjualanVoid->value]);
    expect($cek())->toBeTrue();
});
