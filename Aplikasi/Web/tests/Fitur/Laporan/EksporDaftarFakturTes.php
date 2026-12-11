<?php

declare(strict_types=1);

use Tests\Pendukung\Katalog\BantuanKatalog;
use Tests\Pendukung\Pembelian\BantuanPembelian;
use Tests\Pendukung\Persediaan\BantuanPersediaan;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

/*
 * D-396: ekspor daftar faktur pembelian memuat baris sungguhan (nomor, pemasok, total, sisa hutang), mengikuti cari
 * yang aktif di tabel, dan tidak membocorkan faktur tenant lain.
 */

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

it('ekspor faktur: baris faktur dengan pemasok, total, dan sisa hutang; cari menyaring; tenant lain tidak terlihat', function (): void {
    $t = BantuanPembelian::SiapkanTenant();
    $pemasok = BantuanPembelian::BuatPemasok('CV Sumber Rejeki Karanganyar', idPengguna: $t['Pemilik']->Id);
    $beras = BantuanKatalog::BuatProduk(['Nama' => 'Beras Premium Rojolele 5 kg'], '85000.00', $t['Pcs']);
    $grn = BantuanPembelian::TerimaTanpaPo($pemasok, $t['Gudang'], [[$beras, '10', '60000']], $t['Pemilik']->Id);
    $faktur = BantuanPembelian::Fakturkan($pemasok, [$grn], $t['Pemilik']->Id);

    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id);
    $csv = $this->get('/kelola/pembelian/faktur/ekspor?format=csv')->assertOk()->streamedContent();

    expect($csv)->toContain('Nomor faktur')
        ->and($csv)->toContain($faktur->Nomor)
        ->and($csv)->toContain('CV Sumber Rejeki Karanganyar')
        ->and($csv)->toContain('600000');

    // Cari yang tidak cocok menghasilkan berkas tanpa baris faktur itu.
    $kosong = $this->get('/kelola/pembelian/faktur/ekspor?format=csv&cari=tidak-ada-nomor-ini')->assertOk()->streamedContent();
    expect($kosong)->not->toContain($faktur->Nomor);

    // Tenant lain tidak melihat faktur tenant ini.
    $lain = BantuanPembelian::SiapkanTenant(namaUsaha: 'Toko Sebelah Pasar Gede');
    BantuanPersediaan::MasukSebagai($this, $lain['Tenant']->Id);
    expect($this->get('/kelola/pembelian/faktur/ekspor?format=csv')->assertOk()->streamedContent())->not->toContain($faktur->Nomor);
});

it('ekspor pesanan, penerimaan, dan pemasok memuat baris sungguhan dengan kolom yang benar', function (): void {
    $t = BantuanPembelian::SiapkanTenant();
    $pemasok = BantuanPembelian::BuatPemasok('CV Mitra Tani Wonogiri', idPengguna: $t['Pemilik']->Id);
    $minyak = BantuanKatalog::BuatProduk(['Nama' => 'Minyak Goreng Curah 1 L'], '18000.00', $t['Pcs']);
    $po = BantuanPembelian::BuatPoDisetujui($pemasok, $t['Gudang'], [[$minyak, '20', '15000']], $t['Pemilik']->Id);
    $grn = BantuanPembelian::TerimaDariPo($po, ['20'], $t['Pemilik']->Id);

    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id);
    $ambil = fn (string $alamat): string => $this->get("{$alamat}?format=csv")->assertOk()->streamedContent();

    $pesanan = $ambil('/kelola/pembelian/pesanan/ekspor');
    expect($pesanan)->toContain($po->Nomor)->and($pesanan)->toContain('CV Mitra Tani Wonogiri')->and($pesanan)->toContain('300000');

    $penerimaan = $ambil('/kelola/pembelian/penerimaan/ekspor');
    expect($penerimaan)->toContain($grn->Nomor)->and($penerimaan)->toContain('CV Mitra Tani Wonogiri');

    $daftarPemasok = $ambil('/kelola/pembelian/pemasok/ekspor');
    expect($daftarPemasok)->toContain('CV Mitra Tani Wonogiri')->and($daftarPemasok)->toContain('Kode');
});

it('D-401 buku Excel: lembar Belanja per nota memuat nota, pemasok, dan barang per baris', function (): void {
    $t = BantuanPembelian::SiapkanTenant();
    $pemasok = BantuanPembelian::BuatPemasok('UD Gula Manis Sukoharjo', idPengguna: $t['Pemilik']->Id);
    $gula = BantuanKatalog::BuatProduk(['Nama' => 'Gula Pasir Curah 1 kg'], '16000.00', $t['Pcs']);
    $grn = BantuanPembelian::TerimaTanpaPo($pemasok, $t['Gudang'], [[$gula, '25', '13000']], $t['Pemilik']->Id);
    $hari = $grn->Tanggal->toDateString();

    BantuanPersediaan::MasukSebagai($this, $t['Tenant']->Id);
    $isi = $this->get("/kelola/laporan/pemasukan-pengeluaran/buku?dari={$hari}&sampai={$hari}&lembar[]=BelanjaPerNota")->assertOk()->streamedContent();

    $path = tempnam(sys_get_temp_dir(), 'bukubelanja');
    file_put_contents((string) $path, $isi);
    $zip = new ZipArchive;
    expect($zip->open((string) $path))->toBeTrue();
    $buku = (string) $zip->getFromName('xl/workbook.xml');
    $semua = '';

    for ($i = 1; $i <= $zip->numFiles; $i++) {
        $nama = (string) $zip->getNameIndex($i - 1);

        if (str_starts_with($nama, 'xl/worksheets/sheet')) {
            $semua .= (string) $zip->getFromName($nama);
        }
    }

    $zip->close();
    @unlink((string) $path);

    expect($buku)->toContain('name="Belanja per nota"')
        ->and($semua)->toContain($grn->Nomor)
        ->and($semua)->toContain('UD Gula Manis Sukoharjo')
        ->and($semua)->toContain('Gula Pasir Curah 1 kg')
        ->and($semua)->toContain('325000');
});
