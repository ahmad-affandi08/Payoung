<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PenerimaanBarangLampiran;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Pembelian\BantuanPembelian;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

beforeEach(fn () => BantuanPendaftaran::SiapkanPrasyarat());

/** Foto "ponsel" berderau (JPEG besar) supaya kompresinya terukur. */
function BuatBerkasNota(string $nama): UploadedFile
{
    $g = imagecreatetruecolor(2400, 1600);
    for ($i = 0; $i < 3000; $i++) {
        imagefilledrectangle($g, random_int(0, 2300), random_int(0, 1500), random_int(0, 2399), random_int(0, 1599), random_int(0, 0xFFFFFF));
    }
    ob_start();
    imagejpeg($g, null, 95);

    return UploadedFile::fake()->createWithContent($nama, (string) ob_get_clean());
}

function SiapkanNotaUji(): array
{
    $t = BantuanPembelian::SiapkanTenant();
    $beras = BantuanKatalog::BuatProduk(['Nama' => 'Beras Delanggu Premium Pulen 25 kg']);
    BantuanOrganisasi::AturKonteks($t['Tenant']->Id);
    $kas = Akun::query()->where('KasBank', true)->where('Aktif', true)->orderBy('Kode')->firstOrFail();
    Storage::fake((string) config('akuntansi.DiskLampiran'));

    return $t + ['Beras' => $beras, 'Kas' => $kas];
}

function IsianBelanjaNota(array $k, array $tambahan = []): array
{
    return ['UuidGudang' => $k['Gudang']->Uuid, 'UuidAkun' => $k['Kas']->Uuid, 'Tanggal' => BantuanPembelian::Hari()->toDateString(),
        'Baris' => [['UuidProduk' => $k['Beras']->Uuid, 'Jumlah' => '1', 'Harga' => '318000']], ...$tambahan];
}

describe('foto nota banyak di belanja stok (D-446)', function (): void {
    it('menyimpan sampai 5 foto nota, semuanya dikecilkan, dan bisa dilihat di detail', function (): void {
        $k = SiapkanNotaUji();
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $f1 = BuatBerkasNota('nota-naemjaya.jpg');
        $f2 = BuatBerkasNota('nota-rajasayur.jpg');
        $asli = $f1->getSize();

        $this->post('/kelola/pembelian/belanja-stok', IsianBelanjaNota($k, ['Lampiran' => [$f1, $f2]]))->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        $grn = PenerimaanBarang::query()->sole();
        $tambahan = PenerimaanBarangLampiran::query()->sole();
        expect($grn->UkuranLampiran)->toBeLessThan($asli / 2)->and($grn->MimeLampiran)->toBe('image/jpeg')->and($grn->NamaLampiran)->toBe('nota-naemjaya.jpg')
            ->and($tambahan->UkuranLampiran)->toBeLessThan($asli / 2)->and($tambahan->NamaLampiran)->toBe('nota-rajasayur.jpg');

        $this->get("/kelola/pembelian/penerimaan/{$grn->Uuid}")->assertInertia(fn (AssertableInertia $p) => $p->has('LampiranTambahan', 1)->where('LampiranTambahan.0.Nama', 'nota-rajasayur.jpg'));
        $this->get("/kelola/pembelian/penerimaan/{$grn->Uuid}/lampiran/{$tambahan->Id}")->assertOk();
        $this->get("/kelola/pembelian/penerimaan/{$grn->Uuid}/lampiran")->assertOk();
    });

    it('menolak lebih dari 5 foto, tetap menerima satu berkas gaya lama, dan membatalkan belanja bila gagal', function (): void {
        $k = SiapkanNotaUji();
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

        $enam = array_map(fn (int $i) => BuatBerkasNota("n{$i}.jpg"), range(1, 6));
        $this->post('/kelola/pembelian/belanja-stok', IsianBelanjaNota($k, ['Lampiran' => $enam]))->assertSessionHasErrors('Lampiran');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(0);

        $this->post('/kelola/pembelian/belanja-stok', IsianBelanjaNota($k, ['Lampiran' => BuatBerkasNota('satu.jpg')]))->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(1)->and(PenerimaanBarangLampiran::query()->count())->toBe(0);
    });
});

it('form belanja yang dibuka sebelum jam tutup buku outlet mengisi hari bisnis, bukan tanggal kalender, dan bisa disimpan (D-448)', function (): void {
    $k = SiapkanNotaUji();
    $k['Outlet']->update(['ZonaWaktu' => 'Asia/Jakarta', 'JamTutupBuku' => '04:00']);
    BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
    // 02.30 WIB tanggal 24 masih hari bisnis tanggal 23.
    $this->travelTo(CarbonImmutable::parse('2026-12-24 02:30', 'Asia/Jakarta'));

    $this->get('/kelola/pembelian/belanja-stok')->assertInertia(fn (AssertableInertia $h) => $h->where('HariIni', '2026-12-23'));
    $this->post('/kelola/pembelian/belanja-stok', IsianBelanjaNota($k, ['Tanggal' => '2026-12-23']))->assertSessionHasNoErrors();
});
