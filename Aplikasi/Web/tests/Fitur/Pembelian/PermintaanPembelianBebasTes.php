<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Akuntansi\Model\Jurnal;
use App\Domain\Akuntansi\Model\TransaksiKasBank;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Kasir\Aksi\SiapkanKategoriBiayaBawaan;
use App\Domain\Kasir\Model\KategoriKas;
use App\Domain\Organisasi\Aksi\BuatNotifikasiPengguna;
use App\Domain\Organisasi\Enum\JenisNotifikasiPengguna;
use App\Domain\Organisasi\Enum\PeranTenantBawaan;
use App\Domain\Organisasi\Kueri\PenerimaNotifikasi;
use App\Domain\Organisasi\Model\NotifikasiPengguna;
use App\Domain\Pembelian\Enum\StatusPermintaanPembelian;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PermintaanPembelian;
use App\Domain\Pembelian\Model\PesananPembelian;
use App\Domain\Pembelian\Tugas\BeritahuPermintaanPembelianTugas;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Pembelian\BantuanPembelian;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * F-04 PR (D-435): permintaan pembelian memuat kebutuhan non-stok (baris bebas) dengan kategori biaya, dicatat
 * pengeluarannya per baris (jurnal seimbang, nominal nota) lalu selesai. Pemohon dengan izin `pembelian.permintaan.buat`
 * hanya melihat permintaannya sendiri tanpa harga dan tidak membuka pembelian lain. Kabar perjalanan lewat notifikasi.
 */

beforeEach(fn () => BantuanPendaftaran::SiapkanPrasyarat());

/** @return array<string, mixed> */
function SiapkanBebasUji(): array
{
    $t = BantuanPembelian::SiapkanTenant();
    $beras = BantuanKatalog::BuatProduk(['Nama' => 'Beras Delanggu Premium Pulen 25 kg']);
    BantuanOrganisasi::AturKonteks($t['Tenant']->Id);
    app(SiapkanKategoriBiayaBawaan::class)->Jalankan();
    $perlengkapan = KategoriKas::query()->where('Nama', 'Perlengkapan toko')->sole();
    $kas = Akun::query()->where('KasBank', true)->where('Aktif', true)->orderBy('Kode')->firstOrFail();

    return $t + ['Beras' => $beras, 'Kategori' => $perlengkapan, 'Kas' => $kas, 'Pemasok' => BantuanPembelian::BuatPemasok('PT Beras Delanggu Sejahtera')];
}

/** @param array<string, mixed> $k */
function KirimanBebasUji(array $k, array $timpa = []): array
{
    return [
        'UuidGudang' => $k['Gudang']->Uuid,
        'Tanggal' => BantuanPembelian::Hari()->toDateString(),
        'Catatan' => 'Stok bar menipis',
        'Baris' => [['UuidProduk' => $k['Beras']->Uuid, 'Jumlah' => '1', 'Harga' => '320000']],
        'BarisBebas' => [
            ['Nama' => 'Sunlight 800 ml', 'Satuan' => 'botol', 'Jumlah' => '2', 'Harga' => '25000', 'UuidKategori' => $k['Kategori']->Uuid],
            ['Nama' => 'Tisu dapur', 'Satuan' => 'roll', 'Jumlah' => '4', 'Harga' => '12000', 'UuidKategori' => $k['Kategori']->Uuid],
        ],
        ...$timpa,
    ];
}

/** @param array<string, mixed> $k */
function BuatPermintaanBebasUji(object $tes, array $k, array $kiriman): PermintaanPembelian
{
    BantuanOrganisasi::Masuk($tes, $k['Pemilik'], $k['Tenant']->Id)->post('/kelola/pembelian/permintaan', $kiriman)->assertSessionHasNoErrors();
    BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

    return PermintaanPembelian::query()->latest('Id')->firstOrFail();
}

describe('baris bebas permintaan pembelian', function (): void {
    it('menyimpan barang stok dan kebutuhan non-stok dalam satu permintaan, jadikan PO hanya membawa barang stok', function (): void {
        $k = SiapkanBebasUji();
        $pr = BuatPermintaanBebasUji($this, $k, KirimanBebasUji($k));

        expect($pr->Detail)->toHaveCount(3)
            ->and($pr->Detail->where('IdProduk', null))->toHaveCount(2)
            ->and($pr->Detail->last()->only(['NamaProduk', 'SimbolSatuan', 'Jumlah', 'HargaPerkiraan']))->toBe(['NamaProduk' => 'Tisu dapur', 'SimbolSatuan' => 'roll', 'Jumlah' => '4.0000', 'HargaPerkiraan' => '12000.00'])
            ->and($pr->Detail->last()->IdKategoriKas)->toBe($k['Kategori']->Id);

        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/ajukan")->assertSessionHasNoErrors();
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/jadikan-po", ['UuidPemasok' => $k['Pemasok']->Uuid])->assertSessionHasNoErrors();

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $po = PesananPembelian::query()->with('Detail')->sole();
        expect($po->Detail)->toHaveCount(1)
            ->and($pr->refresh()->Status)->toBe(StatusPermintaanPembelian::DijadikanPo);
    });

    it('kategori yang tidak dikenal, nama kosong, dan permintaan tanpa baris sama sekali ditolak', function (): void {
        $k = SiapkanBebasUji();
        $masuk = BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

        $masuk->post('/kelola/pembelian/permintaan', KirimanBebasUji($k, ['BarisBebas' => [['Nama' => 'Gas', 'Jumlah' => '1', 'UuidKategori' => '01J00000000000000000000000']]]))->assertSessionHasErrors('BarisBebas.0.UuidKategori');
        $masuk->post('/kelola/pembelian/permintaan', KirimanBebasUji($k, ['BarisBebas' => [['Nama' => '  ', 'Jumlah' => '1', 'UuidKategori' => $k['Kategori']->Uuid]]]))->assertSessionHasErrors();
        $masuk->post('/kelola/pembelian/permintaan', KirimanBebasUji($k, ['Baris' => [], 'BarisBebas' => []]))->assertSessionHasErrors('Baris');

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PermintaanPembelian::query()->count())->toBe(0);
    });
});

describe('catat pengeluaran kebutuhan non-stok', function (): void {
    it('mencatat nominal nota sebagai kas keluar berjurnal, sekali per baris, dan menyelesaikan permintaan bila semuanya dibeli', function (): void {
        $k = SiapkanBebasUji();
        $pr = BuatPermintaanBebasUji($this, $k, KirimanBebasUji($k, ['Baris' => [], 'BarisBebas' => [KirimanBebasUji($k)['BarisBebas'][0]]]));
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/ajukan")->assertSessionHasNoErrors();
        $baris = $pr->Detail()->sole();
        $kirim = ['Jumlah' => '48500', 'UuidAkunSumber' => $k['Kas']->Uuid, 'Tanggal' => BantuanPembelian::Hari()->toDateString()];

        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/jadikan-po", ['UuidPemasok' => $k['Pemasok']->Uuid])->assertSessionHasErrors();
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/catat-pengeluaran/{$baris->Id}", [...$kirim, 'Jumlah' => '0'])->assertSessionHasErrors();
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/catat-pengeluaran/{$baris->Id}", $kirim)->assertSessionHasNoErrors();
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/catat-pengeluaran/{$baris->Id}", $kirim)->assertSessionHasErrors();

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $baris->refresh();
        $transaksi = TransaksiKasBank::query()->sole();
        $jurnal = Jurnal::query()->where('IdSumber', $transaksi->Id)->firstOrFail();
        expect($baris->Realisasi)->toBe('48500.00')
            ->and($baris->IdTransaksiKasBank)->toBe($transaksi->Id)
            ->and($transaksi->Jumlah)->toBe('48500.00')
            ->and($transaksi->Keterangan)->toContain($pr->Nomor)->toContain('Sunlight 800 ml')
            ->and($jurnal->Detail->sum('Debit'))->toEqual($jurnal->Detail->sum('Kredit'))
            ->and($pr->refresh()->Status)->toBe(StatusPermintaanPembelian::Selesai);

        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/batalkan", ['Alasan' => 'Salah ketik permintaan'])->assertSessionHasErrors();
    });

    it('permintaan campur tidak selesai sendiri: baris stok lewat PO, pembatalan ditolak setelah ada realisasi, ringkasan membandingkan perkiraan', function (): void {
        $k = SiapkanBebasUji();
        $pr = BuatPermintaanBebasUji($this, $k, KirimanBebasUji($k));
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/ajukan")->assertSessionHasNoErrors();
        $sunlight = $pr->Detail()->where('NamaProduk', 'Sunlight 800 ml')->sole();

        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/catat-pengeluaran/{$sunlight->Id}", ['Jumlah' => '56000', 'UuidAkunSumber' => $k['Kas']->Uuid, 'Tanggal' => BantuanPembelian::Hari()->toDateString()])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($pr->refresh()->Status)->toBe(StatusPermintaanPembelian::Disetujui);

        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/batalkan", ['Alasan' => 'Tidak jadi dibeli'])->assertSessionHasErrors();
        $this->get("/kelola/pembelian/permintaan/{$pr->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('Ringkasan.JumlahBebas', 2)
            ->where('Ringkasan.JumlahDibeli', 1)
            ->where('Ringkasan.PerkiraanDibeli', '50000.00')
            ->where('Ringkasan.Realisasi', '56000.00')
            ->where('Ringkasan.Selisih', '6000.00')
            ->where('Tindakan.CatatPengeluaran', true)
            ->where('Tindakan.JadikanPo', true));
    });
    it('D-437: belanja langsung tanpa pemasok mengisi form dari permintaan, menandai Dibelanjakan, dan tidak bisa dua kali', function (): void {
        $k = SiapkanBebasUji();
        $pr = BuatPermintaanBebasUji($this, $k, KirimanBebasUji($k));
        $this->post("/kelola/pembelian/permintaan/{$pr->Uuid}/ajukan")->assertSessionHasNoErrors();

        $this->get("/kelola/pembelian/permintaan/{$pr->Uuid}")->assertInertia(fn (AssertableInertia $p) => $p->where('Tindakan.BelanjaLangsung', true));
        $this->get("/kelola/pembelian/belanja-stok?permintaan={$pr->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('DariPermintaan.Nomor', $pr->Nomor)->has('DariPermintaan.Baris', 1)->has('DariPermintaan.BarisBebas', 2)->where('PesananTerbuka', []));

        $kiriman = ['UuidPermintaan' => $pr->Uuid, 'UuidGudang' => $k['Gudang']->Uuid, 'UuidAkun' => $k['Kas']->Uuid, 'Tanggal' => BantuanPembelian::Hari()->toDateString(),
            'Baris' => [['UuidProduk' => $k['Beras']->Uuid, 'Jumlah' => '1', 'Harga' => '318000']]];
        $sunlight = $pr->Detail()->where('NamaProduk', 'Sunlight 800 ml')->sole();

        $this->post('/kelola/pembelian/belanja-stok', [...$kiriman, 'BayarNanti' => true, 'UuidPemasok' => $k['Pemasok']->Uuid, 'Pengeluaran' => [['IdBaris' => $sunlight->Id, 'Jumlah' => '56000']]])->assertSessionHasErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(0);

        $this->post('/kelola/pembelian/belanja-stok', [...$kiriman, 'Pengeluaran' => [['IdBaris' => $sunlight->Id, 'Jumlah' => '56000']]])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        $pr->refresh();
        expect($pr->Status)->toBe(StatusPermintaanPembelian::Dibelanjakan)->and($pr->IdPenerimaanBarang)->not->toBeNull()
            ->and(PenerimaanBarang::query()->count())->toBe(1);

        expect($sunlight->refresh()->IdTransaksiKasBank)->not->toBeNull()->and($sunlight->Realisasi)->toBe('56000.00')
            ->and($pr->Detail()->where('NamaProduk', 'Tisu dapur')->sole()->IdTransaksiKasBank)->toBeNull();

        $this->post('/kelola/pembelian/belanja-stok', $kiriman)->assertSessionHasErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(1);

        $this->get("/kelola/pembelian/permintaan/{$pr->Uuid}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('Tindakan.BelanjaLangsung', false)->where('Tindakan.JadikanPo', false)->where('Tindakan.CatatPengeluaran', true));
    });
});

describe('pemohon dengan izin mengajukan permintaan', function (): void {
    it('Kasir mengajukan permintaannya sendiri tanpa harga, hanya melihat miliknya, dan tidak membuka pembelian lain', function (): void {
        $k = SiapkanBebasUji();
        $kasir = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Kasir);
        $lain = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Kasir);
        $milikLain = BuatPermintaanBebasUji($this, $k, KirimanBebasUji($k));

        BantuanOrganisasi::Masuk($this, $kasir, $k['Tenant']->Id)->post('/kelola/pembelian/permintaan', KirimanBebasUji($k))->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $milik = PermintaanPembelian::query()->where('DibuatOleh', $kasir->Id)->sole();

        // Harga perkiraan diabaikan karena pemohon tidak melihat angka pembelian.
        expect($milik->Detail->every(fn ($d): bool => $d->HargaPerkiraan === '0.00'))->toBeTrue();

        $this->get('/kelola/pembelian/permintaan', ['Accept' => 'application/json'])->assertOk()
            ->assertJsonCount(1, 'Data')->assertJsonPath('Data.0.Uuid', $milik->Uuid);
        $this->get("/kelola/pembelian/permintaan/{$milik->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('TampilHarga', false)->where('Baris.0.HargaPerkiraan', null)->where('Ringkasan', null)->where('Tindakan.Ajukan', true)->where('Tindakan.CatatPengeluaran', false));
        $this->get("/kelola/pembelian/permintaan/{$milikLain->Uuid}")->assertNotFound();
        $this->post("/kelola/pembelian/permintaan/{$milikLain->Uuid}/ajukan")->assertNotFound();
        $this->get('/kelola/pembelian/pesanan')->assertForbidden();
        $this->get('/kelola/pembelian/pemasok')->assertForbidden();

        $this->post("/kelola/pembelian/permintaan/{$milik->Uuid}/ajukan")->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect($milik->refresh()->Status)->toBe(StatusPermintaanPembelian::Diajukan);

        // Pemohon tidak bisa mencatat pengeluaran atau menjadikan PO, dan kasir lain tidak melihat permintaannya.
        $this->post("/kelola/pembelian/permintaan/{$milik->Uuid}/jadikan-po", ['UuidPemasok' => $k['Pemasok']->Uuid])->assertForbidden();
        BantuanOrganisasi::Masuk($this, $lain, $k['Tenant']->Id)->get("/kelola/pembelian/permintaan/{$milik->Uuid}")->assertNotFound();
    });
});

describe('kabar permintaan pembelian', function (): void {
    it('pengajuan dikabarkan ke penyetuju, persetujuan ke pembuat dan pembeli, penolakan ke pembuat, tanpa menggandakan', function (): void {
        $k = SiapkanBebasUji();
        $kasir = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::Kasir);
        $pembeli = BantuanOrganisasi::TambahAnggota($k['Tenant']->Id, PeranTenantBawaan::StafPembelian);
        Queue::fake();

        BantuanOrganisasi::Masuk($this, $kasir, $k['Tenant']->Id)->post('/kelola/pembelian/permintaan', [...KirimanBebasUji($k), 'Lanjutkan' => true])->assertSessionHasNoErrors();
        Queue::assertPushed(BeritahuPermintaanPembelianTugas::class, fn ($t): bool => $t->kejadian === 'Diajukan');

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $pr = PermintaanPembelian::query()->sole();
        $jalankan = function (string $kejadian, int $pelaku) use ($k, $pr): void {
            $tugas = new BeritahuPermintaanPembelianTugas($k['Tenant']->Id, $pr->Id, $kejadian, $pelaku);
            $tugas->handle(app(KonteksTenant::class), app(PenerimaNotifikasi::class), app(BuatNotifikasiPengguna::class));
            BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        };
        $penerima = fn (): array => NotifikasiPengguna::query()->where('Jenis', JenisNotifikasiPengguna::PermintaanPembelian->value)->pluck('IdPengguna')->map(fn ($i): int => (int) $i)->sort()->values()->all();

        $jalankan('Diajukan', $kasir->Id);
        expect($penerima())->toContain($k['Pemilik']->Id)->not->toContain($kasir->Id)->not->toContain($pembeli->Id);

        // Disetujui: pembuat dan pemegang izin kelola dikabari, penyetuju (pelaku) tidak. Status diatur seolah sudah disetujui.
        PermintaanPembelian::query()->whereKey($pr->Id)->update(['Status' => StatusPermintaanPembelian::Disetujui->value]);
        $jalankan('Disetujui', $k['Pemilik']->Id);
        $jalankan('Disetujui', $k['Pemilik']->Id);
        $semua = NotifikasiPengguna::query()->where('Kunci', 'like', 'PermintaanPembelian:%:Disetujui')->pluck('IdPengguna')->map(fn ($i): int => (int) $i)->all();
        expect($semua)->toContain($kasir->Id)->toContain($pembeli->Id)->not->toContain($k['Pemilik']->Id)
            ->and(count($semua))->toBe(count(array_unique($semua)));
    });
});

describe('barang bukan stok di belanja stok tanpa permintaan', function (): void {
    it('mencatat pengeluaran biaya bersama belanja stok, dan batal bersama bila ditolak', function (): void {
        $k = SiapkanBebasUji();
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);
        $dasar = ['UuidGudang' => $k['Gudang']->Uuid, 'UuidAkun' => $k['Kas']->Uuid, 'Tanggal' => BantuanPembelian::Hari()->toDateString(),
            'Baris' => [['UuidProduk' => $k['Beras']->Uuid, 'Jumlah' => '1', 'Harga' => '318000']]];
        $tusukan = ['Nama' => 'Tusukan buah', 'UuidKategori' => $k['Kategori']->Uuid, 'Jumlah' => '45000'];

        // Bayar nanti atau uang laci: tidak ada akun kas/bank yang dipakai, jadi ditolak dan belanja ikut batal.
        $this->post('/kelola/pembelian/belanja-stok', [...$dasar, 'BayarNanti' => true, 'UuidPemasok' => $k['Pemasok']->Uuid, 'BarangBukanStok' => [$tusukan]])->assertSessionHasErrors('BarangBukanStok');
        // Jumlah Rp 0 ditolak dan seluruh belanja batal (satu transaksi).
        $this->post('/kelola/pembelian/belanja-stok', [...$dasar, 'BarangBukanStok' => [[...$tusukan, 'Jumlah' => '0']]])->assertSessionHasErrors('BarangBukanStok');
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(PenerimaanBarang::query()->count())->toBe(0)->and(TransaksiKasBank::query()->count())->toBe(0);

        $this->post('/kelola/pembelian/belanja-stok', [...$dasar, 'BarangBukanStok' => [$tusukan]])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);

        $kas = TransaksiKasBank::query()->sole();
        expect(PenerimaanBarang::query()->count())->toBe(1)->and($kas->Jumlah)->toBe('45000.00')->and($kas->Keterangan)->toContain('Tusukan buah')
            ->and($kas->IdAkunSumber)->toBe($k['Kas']->Id)->and($kas->IdAkunTujuan)->toBe($k['Kategori']->IdAkun);

        // D-445: tampil di detail belanja dengan jumlahnya.
        $grn = PenerimaanBarang::query()->sole();
        $this->get("/kelola/pembelian/penerimaan/{$grn->Uuid}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->has('BukanStok', 1)->where('BukanStok.0.Nama', 'Tusukan buah')->where('BukanStok.0.Jumlah', '45000.00')->where('BukanStok.0.Dibalik', false));

        // Membatalkan belanja ikut membalik pengeluarannya (dokumen pembalik, bukan hapus).
        $this->post("/kelola/pembelian/penerimaan/{$grn->Uuid}/batalkan", ['Alasan' => 'Salah input nota'])->assertSessionHasNoErrors();
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(TransaksiKasBank::query()->count())->toBe(2)->and(TransaksiKasBank::query()->where('IdTransaksiDibalik', $kas->Id)->exists())->toBeTrue();
        $this->get("/kelola/pembelian/penerimaan/{$grn->Uuid}")->assertInertia(fn (AssertableInertia $p) => $p->where('BukanStok.0.Dibalik', true));
    });

    it('form belanja stok membawa pilihan kategori biaya', function (): void {
        $k = SiapkanBebasUji();
        BantuanOrganisasi::Masuk($this, $k['Pemilik'], $k['Tenant']->Id);

        $this->get('/kelola/pembelian/belanja-stok')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('Mode', 'BelanjaStok')->has('OpsiKategori'));
    });
});
