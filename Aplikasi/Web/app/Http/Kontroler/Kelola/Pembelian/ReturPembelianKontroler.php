<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Pembelian;

use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Bersama\Dokumen\Enum\StatusDokumenTerposting;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Pembelian\Aksi\BatalkanReturPembelian;
use App\Domain\Pembelian\Aksi\SimpanReturPembelian;
use App\Domain\Pembelian\Kueri\DaftarDokumenPembelian;
use App\Domain\Pembelian\Kueri\DaftarPemasok;
use App\Domain\Pembelian\Kueri\DetailPembelian;
use App\Domain\Pembelian\Kueri\DokumenHuluPembelian;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\ReturPembelian;
use App\Http\Permintaan\Kelola\Pembelian\AlasanPembelianPermintaan;
use App\Http\Permintaan\Kelola\Pembelian\SimpanReturPembelianPermintaan;
use App\Http\Respons\HalamanPilihDokumen;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Retur pembelian (F-04 fase 1, `/kelola/pembelian/retur`): daftar, form dari GRN (`?penerimaan=`), detail, pembatalan. */
final class ReturPembelianKontroler extends DasarPembelianKontroler
{
    public function Daftar(Request $permintaan, DaftarDokumenPembelian $daftar, DaftarPemasok $pemasok): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarDokumenPembelian::KOLOM_URUT, DaftarDokumenPembelian::URUT_BAWAAN, DaftarDokumenPembelian::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Pembelian/Retur/Daftar', 'Retur', fn (): array => $daftar->Retur($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiStatus' => self::Opsi(StatusDokumenTerposting::class),
            'OpsiPemasok' => $pemasok->AmbilPilihan(),
            'Izin' => $this->AmbilIzinPembelian(),
        ]);
    }

    /** D-396: ekspor daftar retur pembelian sesuai filter & cari yang aktif (maks. batas ekspor laporan). */
    public function Ekspor(Request $permintaan, DaftarDokumenPembelian $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarDokumenPembelian::KOLOM_URUT, DaftarDokumenPembelian::URUT_BAWAAN, DaftarDokumenPembelian::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->Retur($t, $this->IdOutletBoleh()),
            'Daftar Retur Pembelian',
            'retur-pembelian',
            [
                new KolomLaporan('Nomor retur', JenisKolom::Teks, 24), new KolomLaporan('Tanggal', JenisKolom::Tanggal), new KolomLaporan('Pemasok', JenisKolom::Teks, 28),
                new KolomLaporan('Dari penerimaan', JenisKolom::Teks, 24), new KolomLaporan('Alasan', JenisKolom::Teks, 32),
                new KolomLaporan('Status', JenisKolom::Teks, 18), new KolomLaporan('Nilai retur', JenisKolom::Uang, jumlahkan: true),
            ],
            fn (array $b): array => [$b['Nomor'], $b['Tanggal'], $b['NamaPemasok'] ?? '', $b['NomorPenerimaan'] ?? '', $b['Alasan'] ?? '', $b['LabelStatus'], $b['Total']],
        );
    }

    public function Buat(Request $permintaan, DetailPembelian $detail, DaftarAkunPilihan $akun, DokumenHuluPembelian $hulu): Response
    {
        $uuid = $permintaan->query('penerimaan');

        // D-287: dibuka dari menu tanpa penerimaan asal, pilih dari penerimaan yang masih punya barang untuk diretur.
        if (! is_string($uuid) || $uuid === '') {
            return HalamanPilihDokumen::Kirim([
                'Judul' => 'Retur barang ke pemasok',
                'Petunjuk' => 'Pilih penerimaan barang yang akan diretur. Barisnya terisi dari barang yang masih ada.',
                'JudulDaftar' => 'Penerimaan yang bisa diretur',
                'LabelCari' => 'Cari penerimaan',
                'LabelAksi' => 'Retur barang',
                'Kosong' => 'Belum ada penerimaan barang yang bisa diretur.',
            ], $hulu->PenerimaanUntukRetur($this->IdOutletBoleh()), 'kelola.pembelian.retur.buat', 'penerimaan');
        }

        $grn = $this->CariDokumen(PenerimaanBarang::class, $uuid);

        return Inertia::render('Kelola/Pembelian/Retur/Form', [
            ...$detail->Penerimaan($grn),
            'HariIni' => $this->HariIni(),
            'OpsiAkunRefund' => array_map(fn (array $a): array => ['Uuid' => $a['Uuid'], 'Kode' => $a['Kode'], 'Nama' => $a['Nama']], $akun->AmbilKasBank()),
        ]);
    }

    public function Simpan(SimpanReturPembelianPermintaan $permintaan, SimpanReturPembelian $simpan): RedirectResponse
    {
        $this->CariDokumen(PenerimaanBarang::class, (string) $permintaan->validated('UuidPenerimaan'));
        $retur = $simpan->Jalankan($permintaan->AmbilData($this->Pelaku()->Id));

        return to_route('kelola.pembelian.retur.detail', ['retur' => $retur->Uuid])->with('Kilat', "{$retur->Nomor} dicatat. Stok berkurang, hutang pemasok dikurangi, dan uang yang dikembalikan pemasok dicatat ke akun kas/bank.");
    }

    public function Detail(string $retur, DetailPembelian $detail): Response
    {
        $r = $this->CariDokumen(ReturPembelian::class, $retur);
        $izin = $this->AmbilIzinPembelian();

        return Inertia::render('Kelola/Pembelian/Retur/Detail', [
            ...$detail->Retur($r),
            'Izin' => $izin,
            'Tindakan' => ['Batalkan' => $izin['Kelola'] && $r->Status === StatusDokumenTerposting::Diposting],
        ]);
    }

    public function Batalkan(AlasanPembelianPermintaan $permintaan, string $retur, BatalkanReturPembelian $batalkan): RedirectResponse
    {
        $r = $batalkan->Jalankan($this->CariDokumen(ReturPembelian::class, $retur), $permintaan->AmbilAlasan(), $this->Pelaku()->Id);

        return to_route('kelola.pembelian.retur.detail', ['retur' => $r->Uuid])->with('Kilat', "{$r->Nomor} dibatalkan. Stok dan hutang dikembalikan.");
    }
}
