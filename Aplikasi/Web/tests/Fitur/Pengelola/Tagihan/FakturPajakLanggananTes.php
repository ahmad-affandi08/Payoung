<?php

declare(strict_types=1);

use App\Domain\Organisasi\Model\Outlet;
use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Pengelola\TimInternal\Enum\PeranPengelolaBawaan;
use App\Domain\Pengelola\TimInternal\Model\LogAuditPengelola;
use App\Domain\Pengelola\TimInternal\Model\PenggunaPengelola;
use App\Domain\Tenant\Enum\StatusTagihanLangganan;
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
 * PGL-14 (D-433, P-08 langkah 6): Faktur Pajak Coretax atas tagihan langganan, pencatatan nomor Faktur Pajak, dan
 * rekap nota kredit atas refund. Angka dibaca dari tagihan, tidak dihitung ulang.
 */

function MasukFaktur(TestCase $tes, PenggunaPengelola $pengguna): TestCase
{
    $tes->flushSession();

    return $tes->actingAs($pengguna, 'pengelola')->withSession(BantuanPengelola::SesiTerverifikasi());
}

function LunasiTagihanFaktur(TestCase $tes, PenggunaPengelola $keuangan, Pengguna $pemilik, Tenant $tenant): TagihanLangganan
{
    BantuanTagihan::Masuk($tes, $pemilik, $tenant)
        ->post(BantuanTagihan::Url('/kelola/langganan/tagihan'), ['KodePaket' => 'PRO', 'Siklus' => 'Bulanan'])
        ->assertSessionHasNoErrors();
    $tagihan = TagihanLangganan::query()->withoutGlobalScopes()->where('IdTenant', $tenant->Id)->latest('Id')->firstOrFail();
    $pembayaran = BantuanTagihan::UnggahBuktiLangsung($tenant, $pemilik, $tagihan);
    MasukFaktur($tes, $keuangan)
        ->post(BantuanPengelola::Url("/tagihan/pembayaran/{$pembayaran->Uuid}/terima"), ['JumlahDiterima' => $tagihan->Total])
        ->assertSessionHasNoErrors();

    return $tagihan->refresh();
}

/** @return array<string, string> */
function IdentitasPenjualUji(array $timpa = []): array
{
    return ['Nama' => 'PT Payoung Teknologi Indonesia', 'Npwp' => '0123456789012345', 'Alamat' => 'Jl. Merdeka No. 1, Jakarta', 'Alasan' => 'Data pajak resmi perusahaan', ...$timpa];
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-09-23 10:00:00', 'Asia/Jakarta'));
    BantuanTagihan::SiapkanPrasyarat();
    Storage::fake('local');
    Mail::fake();
    ['Tenant' => $this->tenant, 'Pengguna' => $this->pemilik] = BantuanTagihan::DaftarTenant();
    $this->tenant->update(['Npwp' => '01.234.567.8-901.000']);
    $this->keuangan = BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Keuangan);
    $this->superAdmin = BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::SuperAdmin);
    $this->periode = '?dari=2026-09-01&sampai=2026-09-30';
});

describe('Identitas penjual', function (): void {
    it('hanya Super Admin mengisinya, NPWP disimpan 16 digit, dan tercatat di audit', function (): void {
        MasukFaktur($this, $this->keuangan)->put(BantuanPengelola::Url('/tagihan/pengaturan/identitas-pajak'), IdentitasPenjualUji())->assertForbidden();

        MasukFaktur($this, $this->superAdmin)
            ->put(BantuanPengelola::Url('/tagihan/pengaturan/identitas-pajak'), IdentitasPenjualUji(['Npwp' => '12.345']))
            ->assertSessionHasErrors('Npwp');
        MasukFaktur($this, $this->superAdmin)
            ->put(BantuanPengelola::Url('/tagihan/pengaturan/identitas-pajak'), IdentitasPenjualUji(['Npwp' => '01.234.567.8-901.234']))
            ->assertSessionHasNoErrors();

        $this->get(BantuanPengelola::Url('/faktur-pajak-langganan'.$this->periode))->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Identitas.Npwp', '0012345678901234')
            ->where('BolehUbahIdentitas', true));
        expect(LogAuditPengelola::query()->where('Aksi', 'tagihan.identitas-pajak.ubah')->count())->toBe(1);
    });
});

describe('Faktur Pajak (XML Coretax)', function (): void {
    it('memuat tagihan yang dibayar pada periode dengan angka persis tagihan, dan menolak ekspor selama identitas penjual kosong', function (): void {
        $tagihan = LunasiTagihanFaktur($this, $this->keuangan, $this->pemilik, $this->tenant);
        Outlet::query()->withoutGlobalScopes()->where('IdTenant', $this->tenant->Id)->update(['Alamat' => 'Jl. Kopi No. 5, Bandung']);

        MasukFaktur($this, $this->keuangan)->get(BantuanPengelola::Url('/faktur-pajak-langganan/xml'.$this->periode))->assertStatus(422);

        MasukFaktur($this, $this->superAdmin)->put(BantuanPengelola::Url('/tagihan/pengaturan/identitas-pajak'), IdentitasPenjualUji())->assertSessionHasNoErrors();
        $respons = MasukFaktur($this, $this->keuangan)->get(BantuanPengelola::Url('/faktur-pajak-langganan/xml'.$this->periode))->assertOk();
        $xml = $respons->getContent();

        expect($respons->headers->get('Content-Type'))->toContain('application/xml')
            ->and($xml)->toContain('<TIN>0123456789012345</TIN>')
            ->and($xml)->toContain('<BuyerTin>0012345678901000</BuyerTin>')
            ->and($xml)->toContain('<BuyerName>'.$this->tenant->Nama.'</BuyerName>')
            ->and($xml)->toContain('<BuyerAdress>Jl. Kopi No. 5, Bandung</BuyerAdress>')
            ->and($xml)->toContain('<RefDesc>'.$tagihan->Nomor.'</RefDesc>')
            ->and($xml)->toContain('<TaxInvoiceDate>2026-09-23</TaxInvoiceDate>')
            ->and($xml)->toContain('<VAT>'.rtrim(rtrim($tagihan->JumlahPpn, '0'), '.').'</VAT>')
            ->and($xml)->toContain('<Opt>B</Opt>');

        // Di luar periode: tidak ada yang siap.
        MasukFaktur($this, $this->keuangan)->get(BantuanPengelola::Url('/faktur-pajak-langganan/xml?dari=2026-08-01&sampai=2026-08-31'))->assertStatus(422);
    });

    it('tenant tanpa NPWP atau alamat dilewati dan dijelaskan, bukan menahan seluruh berkas', function (): void {
        $tagihan = LunasiTagihanFaktur($this, $this->keuangan, $this->pemilik, $this->tenant);
        $this->tenant->update(['Npwp' => null]);
        MasukFaktur($this, $this->superAdmin)->put(BantuanPengelola::Url('/tagihan/pengaturan/identitas-pajak'), IdentitasPenjualUji())->assertSessionHasNoErrors();

        $this->get(BantuanPengelola::Url('/faktur-pajak-langganan'.$this->periode))->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Ringkasan.JumlahDiperiksa', 1)
            ->where('Ringkasan.JumlahSiap', 0)
            ->where('Tagihan.0.Nomor', $tagihan->Nomor)
            ->where('Tagihan.0.Siap', false)
            ->where('Tagihan.0.Masalah', fn ($masalah) => str_contains(implode(' ', $masalah->all()), 'NPWP') && str_contains(implode(' ', $masalah->all()), 'Alamat tenant')));
        MasukFaktur($this, $this->keuangan)->get(BantuanPengelola::Url('/faktur-pajak-langganan/xml'.$this->periode))->assertStatus(422);
    });

    it('platform non-PKP tidak punya Faktur Pajak, dan peran tanpa izin tagihan tidak bisa membuka halamannya', function (): void {
        config()->set('tagihan.PlatformPkp', false);
        MasukFaktur($this, $this->superAdmin)->put(BantuanPengelola::Url('/tagihan/pengaturan/identitas-pajak'), IdentitasPenjualUji())->assertSessionHasNoErrors();
        $this->get(BantuanPengelola::Url('/faktur-pajak-langganan'.$this->periode))->assertInertia(fn (AssertableInertia $h) => $h
            ->where('Ringkasan.MasalahUmum.0', fn ($teks) => str_contains($teks, 'belum ditandai PKP')));

        MasukFaktur($this, BantuanPengelola::BuatAnggota(PeranPengelolaBawaan::Dukungan))->get(BantuanPengelola::Url('/faktur-pajak-langganan'))->assertForbidden();
    });
});

describe('Nomor Faktur Pajak dan nota kredit', function (): void {
    it('refund tanpa nomor Faktur Pajak asal jadi masalah, setelah dicatat masuk CSV nota kredit dengan PPN yang dibalik', function (): void {
        $tagihan = LunasiTagihanFaktur($this, $this->keuangan, $this->pemilik, $this->tenant);
        MasukFaktur($this, $this->keuangan)
            ->post(BantuanPengelola::Url("/tagihan/{$tagihan->Uuid}/refund"), ['Alasan' => 'Salah paket, minta dikembalikan'])
            ->assertSessionHasNoErrors();
        expect($tagihan->refresh()->Status)->toBe(StatusTagihanLangganan::Dikembalikan);

        $this->get(BantuanPengelola::Url('/faktur-pajak-langganan'.$this->periode))->assertOk()->assertInertia(fn (AssertableInertia $h) => $h
            ->where('NotaKredit.Jumlah', 0)
            ->where('NotaKredit.Masalah.0.Nomor', $tagihan->Nomor));
        $this->get(BantuanPengelola::Url('/faktur-pajak-langganan/nota-kredit'.$this->periode))->assertStatus(422);

        MasukFaktur($this, $this->keuangan)
            ->put(BantuanPengelola::Url("/tagihan/{$tagihan->Uuid}/nomor-faktur-pajak"), ['NomorFakturPajak' => '0400260000000123'])
            ->assertSessionHasNoErrors();
        expect($tagihan->refresh()->NomorFakturPajak)->toBe('0400260000000123')
            ->and(LogAuditPengelola::query()->where('Aksi', 'tagihan.faktur-pajak.catat')->sole()->IdTenant)->toBe($this->tenant->Id);

        $respons = $this->get(BantuanPengelola::Url('/faktur-pajak-langganan/nota-kredit'.$this->periode))->assertOk();
        $isi = $respons->streamedContent();
        expect($isi)->toContain('0400260000000123')->toContain($tagihan->Nomor)->toContain($tagihan->JumlahPpn)->toContain('Salah paket, minta dikembalikan');
        $this->get(BantuanPengelola::Url('/faktur-pajak-langganan'.$this->periode))->assertInertia(fn (AssertableInertia $h) => $h
            ->where('NotaKredit.Jumlah', 1)
            ->where('NotaKredit.TotalPpn', $tagihan->JumlahPpn));
    });

    it('satu nomor hanya untuk satu tagihan, bisa dikosongkan, dan hanya untuk tagihan berPPN yang sudah lunas', function (): void {
        $pertama = LunasiTagihanFaktur($this, $this->keuangan, $this->pemilik, $this->tenant);
        $dasar = fn (string $nomor, StatusTagihanLangganan $status) => TagihanLangganan::query()->withoutGlobalScopes()->create([...$pertama->only(['IdTenant', 'IdPaket', 'Jenis', 'Siklus', 'JumlahBulan', 'Subtotal', 'Diskon', 'TarifPpn', 'PengaliDppPembilang', 'PengaliDppPenyebut', 'DasarPengenaanPajak', 'JumlahPpn', 'Total', 'TerbitPada', 'JatuhTempoPada']), 'Nomor' => $nomor, 'Status' => $status]);
        MasukFaktur($this, $this->keuangan)->put(BantuanPengelola::Url("/tagihan/{$pertama->Uuid}/nomor-faktur-pajak"), ['NomorFakturPajak' => '0400260000000777'])->assertSessionHasNoErrors();

        $lain = $dasar('INV/2026/09/999999', StatusTagihanLangganan::Lunas);
        MasukFaktur($this, $this->keuangan)->put(BantuanPengelola::Url("/tagihan/{$lain->Uuid}/nomor-faktur-pajak"), ['NomorFakturPajak' => '0400260000000777'])->assertSessionHasErrors('NomorFakturPajak');

        $belumLunas = $dasar('INV/2026/09/999998', StatusTagihanLangganan::Terbit);
        MasukFaktur($this, $this->keuangan)->put(BantuanPengelola::Url("/tagihan/{$belumLunas->Uuid}/nomor-faktur-pajak"), ['NomorFakturPajak' => '0400260000000888'])->assertSessionHasErrors('Umum');

        MasukFaktur($this, $this->keuangan)->put(BantuanPengelola::Url("/tagihan/{$pertama->Uuid}/nomor-faktur-pajak"), ['NomorFakturPajak' => ''])->assertSessionHasNoErrors();
        expect($pertama->refresh()->NomorFakturPajak)->toBeNull();
    });
});
