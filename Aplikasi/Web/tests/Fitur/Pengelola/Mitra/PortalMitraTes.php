<?php

declare(strict_types=1);

use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Pengelola\Mitra\Aksi\MintaKodeMasukMitra;
use App\Domain\Pengelola\Mitra\Aksi\VerifikasiKodeMasukMitra;
use App\Domain\Pengelola\Mitra\Layanan\SesiPortalMitra;
use App\Domain\Pengelola\Mitra\Surel\KodeMasukMitraSurel;
use App\Domain\Pengelola\Tagihan\Aksi\TerimaPembayaranLangganan;
use App\Domain\Pengelola\TimInternal\Enum\PeranPengelolaBawaan;
use App\Domain\Situs\Layanan\AturanSlugSitus;
use App\Domain\Tenant\Model\AtribusiMitra;
use App\Domain\Tenant\Model\KodeMasukMitra;
use App\Domain\Tenant\Model\Mitra;
use App\Domain\Tenant\Model\SesiMitra;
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
 * PGL-23 (D-434): portal mitra eksternal `/mitra`. Masuk dengan kode 6 digit lewat email (tanpa kata sandi), lalu mitra
 * hanya melihat rujukan, komisi, pencairan, dan materi miliknya sendiri. BR-P12.3: tanpa akses ke data tenant.
 */

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-09-23 10:00:00', 'Asia/Jakarta'));
    BantuanTagihan::SiapkanPrasyarat();
    Storage::fake('local');
    Mail::fake();
});

function BuatMitraPortal(string $kode, string $email, array $timpa = []): Mitra
{
    return Mitra::query()->create([
        'Kode' => $kode, 'Nama' => "Mitra {$kode}", 'Jenis' => 'Reseller', 'Email' => $email, 'PersenKomisi' => '20.00', 'KomisiBerulang' => true,
        'Catatan' => 'Catatan internal Payoung', 'NomorRekening' => '002301000123567', ...$timpa,
    ]);
}

/** Minta kode lewat HTTP dan ambil kode polos dari surel yang dikirim. */
function MintaKodePortal(TestCase $tes, string $email): string
{
    // Lewati jeda 60 detik antar permintaan dan buang surel permintaan sebelumnya supaya yang dibaca selalu yang terbaru.
    $tes->travel(61)->seconds();
    Mail::fake();
    $tes->post(BantuanTagihan::Url('/mitra/kode'), ['Email' => $email])->assertRedirect('/mitra');
    $kode = '';
    Mail::assertSent(KodeMasukMitraSurel::class, function (KodeMasukMitraSurel $surel) use (&$kode): bool {
        $kode = $surel->kode;

        return true;
    });

    return $kode;
}

/** Masuk lewat HTTP dan kembalikan token sesi dari cookie. */
function MasukPortal(TestCase $tes, string $email): string
{
    $kode = MintaKodePortal($tes, $email);
    $respons = $tes->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => $email, 'Kode' => $kode])->assertRedirect('/mitra')->assertSessionHasNoErrors();

    return (string) $respons->getCookie(SesiPortalMitra::NAMA_COOKIE)?->getValue();
}

function LunasiTagihanPortal(TestCase $tes, Tenant $tenant, Pengguna $pemilik): TagihanLangganan
{
    BantuanTagihan::Masuk($tes, $pemilik, $tenant)
        ->post(BantuanTagihan::Url('/kelola/langganan/tagihan'), ['KodePaket' => 'PRO', 'Siklus' => 'Bulanan'])->assertSessionHasNoErrors();
    $tagihan = TagihanLangganan::query()->withoutGlobalScopes()->where('IdTenant', $tenant->Id)->latest('Id')->firstOrFail();
    $pembayaran = BantuanTagihan::UnggahBuktiLangsung($tenant, $pemilik, $tagihan);
    $tes->flushSession();
    app(TerimaPembayaranLangganan::class)->Jalankan(BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Keuangan), $pembayaran->Uuid, $tagihan->Total);

    return $tagihan->refresh();
}

it('kode masuk: email tak dikenal dijawab sama tanpa surel, email mitra aktif dikirimi kode, jeda 60 detik dan 5 kali per jam', function (): void {
    BuatMitraPortal('AGEN-SOLO', 'Agen@Solo.id');
    BuatMitraPortal('MITRA-TUTUP', 'tutup@solo.id', ['Status' => 'Ditangguhkan']);

    $this->post(BantuanTagihan::Url('/mitra/kode'), ['Email' => 'siapa@saja.id'])->assertRedirect('/mitra')->assertSessionHasNoErrors();
    $this->post(BantuanTagihan::Url('/mitra/kode'), ['Email' => 'tutup@solo.id'])->assertRedirect('/mitra')->assertSessionHasNoErrors();
    Mail::assertNothingSent();
    expect(KodeMasukMitra::query()->count())->toBe(0);

    // Huruf besar/kecil email tidak berpengaruh. Surel berisi kode 6 digit, basis data hanya HMAC-nya.
    $kode = MintaKodePortal($this, 'agen@solo.id');
    expect($kode)->toMatch('/^\d{6}$/')->and(KodeMasukMitra::query()->sole()->HashKode)->not->toBe($kode);

    $this->post(BantuanTagihan::Url('/mitra/kode'), ['Email' => 'agen@solo.id'])->assertSessionHasErrors('Email');

    foreach (range(1, 6) as $ke) {
        $this->travel(61)->seconds();
        $this->post(BantuanTagihan::Url('/mitra/kode'), ['Email' => 'agen@solo.id']);
    }
    expect(KodeMasukMitra::query()->count())->toBe(MintaKodeMasukMitra::BATAS_PER_JAM);
});

it('masuk: kode benar membuka sesi 7 hari, kode lama hangus oleh kode baru, 5 kali salah menghanguskan kode', function (): void {
    BuatMitraPortal('AGEN-SOLO', 'agen@solo.id');
    $lama = MintaKodePortal($this, 'agen@solo.id');
    $this->travel(61)->seconds();
    Mail::fake();
    $baru = MintaKodePortal($this, 'agen@solo.id');

    $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'agen@solo.id', 'Kode' => $lama === $baru ? '000000' : $lama])->assertSessionHasErrors('Kode');
    $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'agen@solo.id', 'Kode' => 'abcdef'])->assertSessionHasErrors('Kode');

    $respons = $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'agen@solo.id', 'Kode' => $baru])->assertRedirect('/mitra');
    expect($respons->getCookie(SesiPortalMitra::NAMA_COOKIE))->not->toBeNull()
        ->and(SesiMitra::query()->sole()->KedaluwarsaPada->toDateString())->toBe(now()->addDays(SesiPortalMitra::HARI_BERLAKU)->toDateString());

    // Kode yang sudah dipakai tidak bisa dipakai lagi.
    $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'agen@solo.id', 'Kode' => $baru])->assertSessionHasErrors('Kode');

    // Lima kali salah menghanguskan kode, bahkan kode yang benar.
    $this->travel(61)->seconds();
    Mail::fake();
    $kode = MintaKodePortal($this, 'agen@solo.id');
    $salah = $kode === '123456' ? '654321' : '123456';
    foreach (range(1, VerifikasiKodeMasukMitra::BATAS_PERCOBAAN) as $ke) {
        $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'agen@solo.id', 'Kode' => $salah])->assertSessionHasErrors('Kode');
    }
    $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'agen@solo.id', 'Kode' => $kode])->assertSessionHasErrors('Kode');
    $this->post(BantuanTagihan::Url('/mitra/masuk'), ['Email' => 'siapa@saja.id', 'Kode' => '123456'])->assertSessionHasErrors('Kode');
});

it('portal: tanpa sesi hanya halaman masuk. Sesi habis, dicabut, atau mitra ditangguhkan tidak berlaku', function (): void {
    $mitra = BuatMitraPortal('AGEN-SOLO', 'agen@solo.id');
    $this->get(BantuanTagihan::Url('/mitra'))->assertOk()->assertInertia(fn (AssertableInertia $h) => $h->component('Publik/PortalMitra')->where('Portal', null));

    $token = MasukPortal($this, 'agen@solo.id');
    $lihat = fn () => $this->withCookie(SesiPortalMitra::NAMA_COOKIE, $token)->get(BantuanTagihan::Url('/mitra'));
    $lihat()->assertInertia(fn (AssertableInertia $h) => $h->where('Portal.Kode', 'AGEN-SOLO'));

    $mitra->forceFill(['Status' => 'Ditangguhkan'])->save();
    $lihat()->assertInertia(fn (AssertableInertia $h) => $h->where('Portal', null));
    $mitra->forceFill(['Status' => 'Aktif'])->save();
    $lihat()->assertInertia(fn (AssertableInertia $h) => $h->where('Portal.Kode', 'AGEN-SOLO'));

    $this->withCookie(SesiPortalMitra::NAMA_COOKIE, $token)->post(BantuanTagihan::Url('/mitra/keluar'))->assertRedirect('/mitra');
    $lihat()->assertInertia(fn (AssertableInertia $h) => $h->where('Portal', null));

    $token2 = MasukPortal($this, 'agen@solo.id');
    $this->travel(SesiPortalMitra::HARI_BERLAKU + 1)->days();
    $this->withCookie(SesiPortalMitra::NAMA_COOKIE, $token2)->get(BantuanTagihan::Url('/mitra'))
        ->assertInertia(fn (AssertableInertia $h) => $h->where('Portal', null));
});

it('portal: mitra hanya melihat rujukan & komisinya sendiri, tanpa email, rekening, NPWP, atau catatan internal (BR-P12.3)', function (): void {
    $agen = BuatMitraPortal('AGEN-SOLO', 'agen@solo.id');
    $lain = BuatMitraPortal('MITRA-LAIN', 'lain@solo.id');
    ['Tenant' => $tenantA, 'Pengguna' => $pemilikA] = BantuanTagihan::DaftarTenant();
    ['Tenant' => $tenantB, 'Pengguna' => $pemilikB] = BantuanTagihan::DaftarTenant('budi@toko.id', '081211112222', 'Toko Budi');
    AtribusiMitra::query()->create(['IdMitra' => $agen->Id, 'IdTenant' => $tenantA->Id, 'Sumber' => 'Tautan', 'MulaiPada' => now()]);
    AtribusiMitra::query()->create(['IdMitra' => $lain->Id, 'IdTenant' => $tenantB->Id, 'Sumber' => 'Tautan', 'MulaiPada' => now()]);
    $tagihan = LunasiTagihanPortal($this, $tenantA, $pemilikA);
    LunasiTagihanPortal($this, $tenantB, $pemilikB);

    $token = MasukPortal($this, 'agen@solo.id');
    $respons = $this->withCookie(SesiPortalMitra::NAMA_COOKIE, $token)->get(BantuanTagihan::Url('/mitra'))->assertOk();
    $respons->assertInertia(fn (AssertableInertia $h) => $h
        ->where('Portal.Nama', 'Mitra AGEN-SOLO')
        ->where('Portal.TautanPendaftaran', url('/daftar?mitra=AGEN-SOLO'))
        ->where('Portal.Ringkasan.JumlahTenant', 1)
        ->has('Portal.Tenant', 1)
        ->where('Portal.Tenant.0.Nama', $tenantA->Nama)
        ->has('Portal.Komisi', 1)
        ->where('Portal.Komisi.0.NomorTagihan', $tagihan->Nomor)
        ->has('Portal.Materi', 2)
        ->missing('Portal.Email')
        ->missing('Portal.Catatan')
        ->missing('Portal.RekeningTersamar'));

    $isi = (string) $respons->getContent();
    expect($isi)->not->toContain($tenantB->Nama)->and($isi)->not->toContain('Catatan internal Payoung')->and($isi)->not->toContain('agen@solo.id')
        ->and($isi)->not->toContain('3567');
});

it('rute /mitra dilayani tenant-domain dan slug "mitra" tidak bisa jadi halaman situs', function (): void {
    expect(AturanSlugSitus::Periksa('mitra'))->not->toBeNull()
        ->and(route('publik.mitra', absolute: false))->toBe('/mitra');
});
