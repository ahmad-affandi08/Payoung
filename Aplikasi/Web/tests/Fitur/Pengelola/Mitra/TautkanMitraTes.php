<?php

declare(strict_types=1);

use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Pengelola\Tagihan\Aksi\TerimaPembayaranLangganan;
use App\Domain\Pengelola\TimInternal\Enum\PeranPengelolaBawaan;
use App\Domain\Pengelola\TimInternal\Model\LogAuditPengelola;
use App\Domain\Tenant\Model\AtribusiMitra;
use App\Domain\Tenant\Model\KomisiMitra;
use App\Domain\Tenant\Model\Mitra;
use App\Domain\Tenant\Model\TagihanLangganan;
use App\Domain\Tenant\Model\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Pengelola\BantuanPengelola;
use Tests\Pendukung\Tenant\BantuanTagihan;
use Tests\TestCase;

/*
 * D-435 (P-12, BR-P12.2): tenant yang dulu mendaftar langsung ditautkan ke mitra oleh petugas konsol. Opsi A: komisi
 * hanya untuk tagihan yang lunas sesudah penautan, komisi lama tetap milik mitra lamanya.
 */

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-09-23 10:00:00', 'Asia/Jakarta'));
    BantuanTagihan::SiapkanPrasyarat();
    Storage::fake('local');
    Mail::fake();
});

function MasukTautkanMitra(TestCase $tes, PeranPengelolaBawaan $peran): void
{
    $tes->actingAs(BantuanPengelola::BuatAnggota($peran), 'pengelola')->withSession(BantuanPengelola::SesiTerverifikasi());
}

function BuatMitraTautkan(string $kode, array $timpa = []): Mitra
{
    return Mitra::query()->create(['Kode' => $kode, 'Nama' => "Mitra {$kode}", 'Jenis' => 'Reseller', 'PersenKomisi' => '20.00', 'KomisiBerulang' => true, ...$timpa]);
}

function LunasiTagihanTautkan(TestCase $tes, Tenant $tenant, Pengguna $pemilik): TagihanLangganan
{
    BantuanTagihan::Masuk($tes, $pemilik, $tenant)
        ->post(BantuanTagihan::Url('/kelola/langganan/tagihan'), ['KodePaket' => 'PRO', 'Siklus' => 'Bulanan'])->assertSessionHasNoErrors();
    $tagihan = TagihanLangganan::query()->withoutGlobalScopes()->where('IdTenant', $tenant->Id)->latest('Id')->firstOrFail();
    $pembayaran = BantuanTagihan::UnggahBuktiLangsung($tenant, $pemilik, $tagihan);
    $tes->flushSession();
    app(TerimaPembayaranLangganan::class)->Jalankan(BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Keuangan), $pembayaran->Uuid, $tagihan->Total);

    return $tagihan->refresh();
}

it('tautkan: tenant langsung ditautkan Manual, tagihan lama tidak dihitung mundur, tagihan berikutnya berkomisi (opsi A)', function (): void {
    $agen = BuatMitraTautkan('AGEN-SOLO');
    ['Tenant' => $tenant, 'Pengguna' => $pemilik] = BantuanTagihan::DaftarTenant();
    $lama = LunasiTagihanTautkan($this, $tenant, $pemilik);
    expect(KomisiMitra::query()->count())->toBe(0);

    MasukTautkanMitra($this, PeranPengelolaBawaan::MitraPenjualan);
    $url = BantuanPengelola::Url("/tenant/{$tenant->Uuid}/mitra");
    $this->put($url, ['UuidMitra' => $agen->Uuid, 'Alasan' => 'pendek'])->assertSessionHasErrors('Alasan');
    $this->put($url, ['UuidMitra' => 'tidak-ada', 'Alasan' => 'Mendaftar dari tautan agen, dikonfirmasi pemilik'])->assertSessionHasErrors('UuidMitra');
    $this->put($url, ['UuidMitra' => $agen->Uuid, 'Alasan' => 'Mendaftar dari tautan agen, dikonfirmasi pemilik'])->assertSessionHasNoErrors();

    $atribusi = AtribusiMitra::query()->sole();
    expect($atribusi->IdMitra)->toBe($agen->Id)->and($atribusi->Sumber)->toBe('Manual')->and($atribusi->IdTenant)->toBe($tenant->Id)
        ->and(KomisiMitra::query()->count())->toBe(0);
    $audit = LogAuditPengelola::query()->where('Aksi', 'mitra.atribusi.tautkan')->sole();
    expect($audit->IdTenant)->toBe($tenant->Id)->and($audit->Alasan)->toContain('dikonfirmasi pemilik')
        ->and($audit->NilaiLama['Mitra'])->toBeNull()->and($audit->NilaiBaru['Mitra'])->toBe('AGEN-SOLO');

    $baru = LunasiTagihanTautkan($this, $tenant, $pemilik);
    $komisi = KomisiMitra::query()->sole();
    expect($komisi->IdTagihanLangganan)->toBe($baru->Id)->and($komisi->IdTagihanLangganan)->not->toBe($lama->Id)->and($komisi->IdMitra)->toBe($agen->Id);
});

it('pindah: komisi lama tetap milik mitra lama, tagihan berikutnya ke mitra baru. Mitra sama dan mitra ditangguhkan ditolak', function (): void {
    $lamaMitra = BuatMitraTautkan('MITRA-LAMA');
    $baruMitra = BuatMitraTautkan('MITRA-BARU');
    $tutup = BuatMitraTautkan('MITRA-TUTUP', ['Status' => 'Ditangguhkan']);
    ['Tenant' => $tenant, 'Pengguna' => $pemilik] = BantuanTagihan::DaftarTenant();
    AtribusiMitra::query()->create(['IdMitra' => $lamaMitra->Id, 'IdTenant' => $tenant->Id, 'Sumber' => 'Tautan', 'MulaiPada' => now()]);
    LunasiTagihanTautkan($this, $tenant, $pemilik);
    expect(KomisiMitra::query()->where('IdMitra', $lamaMitra->Id)->count())->toBe(1);

    MasukTautkanMitra($this, PeranPengelolaBawaan::MitraPenjualan);
    $url = BantuanPengelola::Url("/tenant/{$tenant->Uuid}/mitra");
    $alasan = 'Salah catat, tenant ini dibawa mitra baru';
    $this->put($url, ['UuidMitra' => $lamaMitra->Uuid, 'Alasan' => $alasan])->assertSessionHasErrors('UuidMitra');
    $this->put($url, ['UuidMitra' => $tutup->Uuid, 'Alasan' => $alasan])->assertSessionHasErrors('UuidMitra');
    $this->put($url, ['UuidMitra' => $baruMitra->Uuid, 'Alasan' => $alasan])->assertSessionHasNoErrors();

    expect(AtribusiMitra::query()->count())->toBe(1)->and(AtribusiMitra::query()->sole()->IdMitra)->toBe($baruMitra->Id);
    $audit = LogAuditPengelola::query()->where('Aksi', 'mitra.atribusi.pindah')->sole();
    expect($audit->NilaiLama['Mitra'])->toBe('MITRA-LAMA')->and($audit->NilaiBaru['Mitra'])->toBe('MITRA-BARU');

    LunasiTagihanTautkan($this, $tenant, $pemilik);
    expect(KomisiMitra::query()->where('IdMitra', $lamaMitra->Id)->count())->toBe(1)
        ->and(KomisiMitra::query()->where('IdMitra', $baruMitra->Id)->count())->toBe(1);
});

it('lepas: atribusi diakhiri, tagihan berikutnya tidak berkomisi, dan bisa ditautkan lagi. Tenant tanpa mitra tidak bisa dilepas', function (): void {
    $agen = BuatMitraTautkan('AGEN-SOLO');
    ['Tenant' => $tenant, 'Pengguna' => $pemilik] = BantuanTagihan::DaftarTenant();
    MasukTautkanMitra($this, PeranPengelolaBawaan::MitraPenjualan);
    $url = BantuanPengelola::Url("/tenant/{$tenant->Uuid}/mitra");
    $alasan = 'Tautan keliru, pemilik mendaftar sendiri';

    $this->put($url, ['UuidMitra' => '', 'Alasan' => $alasan])->assertSessionHasErrors('UuidMitra');
    $this->put($url, ['UuidMitra' => $agen->Uuid, 'Alasan' => $alasan])->assertSessionHasNoErrors();
    $this->put($url, ['UuidMitra' => '', 'Alasan' => $alasan])->assertSessionHasNoErrors();
    $this->travel(1)->seconds();
    expect(AtribusiMitra::query()->sole()->BerakhirPada)->not->toBeNull()
        ->and(LogAuditPengelola::query()->where('Aksi', 'mitra.atribusi.lepas')->count())->toBe(1);

    $this->get(BantuanPengelola::Url("/tenant/{$tenant->Uuid}"))->assertInertia(fn (AssertableInertia $h) => $h->where('Tenant.MitraPerujuk', null));
    LunasiTagihanTautkan($this, $tenant, $pemilik);
    expect(KomisiMitra::query()->count())->toBe(0);

    MasukTautkanMitra($this, PeranPengelolaBawaan::MitraPenjualan);
    $this->put($url, ['UuidMitra' => $agen->Uuid, 'Alasan' => $alasan])->assertSessionHasNoErrors();
    expect(AtribusiMitra::query()->sole()->BerakhirPada)->toBeNull();
    LunasiTagihanTautkan($this, $tenant, $pemilik);
    expect(KomisiMitra::query()->count())->toBe(1);
});

it('izin: hanya yang berhak mitra.kelola, dan tampilan tenant memuat sumber & pilihan mitra aktif', function (): void {
    $agen = BuatMitraTautkan('AGEN-SOLO');
    BuatMitraTautkan('MITRA-TUTUP', ['Status' => 'Ditangguhkan']);
    ['Tenant' => $tenant] = BantuanTagihan::DaftarTenant();
    $url = BantuanPengelola::Url("/tenant/{$tenant->Uuid}/mitra");
    $isi = ['UuidMitra' => $agen->Uuid, 'Alasan' => 'Mendaftar dari tautan agen, dikonfirmasi pemilik'];

    MasukTautkanMitra($this, PeranPengelolaBawaan::Keuangan);
    $this->put($url, $isi)->assertForbidden();
    $this->get(BantuanPengelola::Url("/tenant/{$tenant->Uuid}"))->assertInertia(fn (AssertableInertia $h) => $h->where('Pilihan.Mitra', []));
    expect(AtribusiMitra::query()->count())->toBe(0);

    MasukTautkanMitra($this, PeranPengelolaBawaan::MitraPenjualan);
    $this->put($url, $isi)->assertSessionHasNoErrors();
    $this->get(BantuanPengelola::Url("/tenant/{$tenant->Uuid}"))->assertInertia(fn (AssertableInertia $h) => $h
        ->has('Pilihan.Mitra', 1)
        ->where('Pilihan.Mitra.0.Nilai', $agen->Uuid)
        ->where('Tenant.MitraPerujuk.Kode', 'AGEN-SOLO')
        ->where('Tenant.MitraPerujuk.Sumber', 'Manual'));
});
