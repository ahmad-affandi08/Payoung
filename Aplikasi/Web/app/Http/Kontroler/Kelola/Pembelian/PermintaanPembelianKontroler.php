<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Pembelian;

use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Kasir\Kueri\OpsiPengeluaranPemilik;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Pembelian\Aksi\AjukanPermintaanPembelian;
use App\Domain\Pembelian\Aksi\BatalkanPermintaanPembelian;
use App\Domain\Pembelian\Aksi\CatatPengeluaranPermintaan;
use App\Domain\Pembelian\Aksi\JadikanPesananPembelian;
use App\Domain\Pembelian\Aksi\PutuskanPermintaanPembelian;
use App\Domain\Pembelian\Aksi\SimpanPermintaanPembelian;
use App\Domain\Pembelian\Aksi\SimpanPesananPembelian;
use App\Domain\Pembelian\Enum\StatusPermintaanPembelian;
use App\Domain\Pembelian\Kueri\DaftarPemasok;
use App\Domain\Pembelian\Kueri\TampilanPermintaanPembelian;
use App\Domain\Pembelian\Model\PermintaanPembelian;
use App\Http\Permintaan\Kelola\Pembelian\AlasanPembelianPermintaan;
use App\Http\Permintaan\Kelola\Pembelian\AturanPembelian;
use App\Http\Permintaan\Kelola\Pembelian\CatatPengeluaranPermintaanPermintaan;
use App\Http\Permintaan\Kelola\Pembelian\JadikanPesananPembelianPermintaan;
use App\Http\Permintaan\Kelola\Pembelian\SimpanPermintaanPembelianPermintaan;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Permintaan pembelian (F-04 PR, `/kelola/pembelian/permintaan`): outlet meminta barang dibelikan; diajukan, disetujui
 * pemegang `pembelian.po.setujui` (bukan pembuatnya), lalu dijadikan draf PO oleh pemegang `pembelian.kelola`.
 * Permintaan di outlet di luar akses pelaku = 404. Pemohon yang hanya punya `pembelian.permintaan.buat` (D-436) melihat dan
 * mengubah permintaan buatannya sendiri saja dan tidak melihat harga. Kebutuhan non-stok dicatat pengeluarannya per
 * baris oleh pemegang `pembelian.kelola`.
 */
final class PermintaanPembelianKontroler extends DasarPembelianKontroler
{
    public function Daftar(Request $permintaan, TampilanPermintaanPembelian $tampilan): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), TampilanPermintaanPembelian::KOLOM_URUT, TampilanPermintaanPembelian::URUT_BAWAAN, TampilanPermintaanPembelian::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Pembelian/Permintaan/Daftar', 'Permintaan', fn (): array => $tampilan->Daftar($tabel, $this->IdOutletBoleh(), $this->LihatSemua() ? null : $this->Pelaku()->Id), fn (): array => [
            'OpsiStatus' => self::Opsi(StatusPermintaanPembelian::class),
            'Izin' => $this->AmbilIzinPembelian(),
            'TampilHarga' => $this->LihatSemua(),
        ]);
    }

    public function Buat(): Response
    {
        return $this->RenderForm('Buat', null);
    }

    public function Simpan(SimpanPermintaanPembelianPermintaan $permintaan, SimpanPermintaanPembelian $simpan): RedirectResponse
    {
        $gudang = $this->CariGudangBoleh((string) $permintaan->validated('UuidGudang'));
        $baru = $simpan->Jalankan($permintaan->AmbilData($gudang->id, $this->Pelaku()->Id, $this->LihatSemua()));
        $hasil = to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $baru->Uuid])->with('Kilat', "Draf {$baru->Nomor} disimpan. Ajukan bila sudah benar.");

        return $this->LanjutkanSetelahSimpan($permintaan, $hasil, fn () => $this->Ajukan($baru->Uuid, app(AjukanPermintaanPembelian::class)), 'kelola.pembelian.permintaan.detail', ['permintaan' => $baru->Uuid]);
    }

    public function Detail(string $permintaan, TampilanPermintaanPembelian $tampilan): Response
    {
        $dokumen = $this->CariDokumenLihat($permintaan);
        $izin = $this->AmbilIzinPembelian();
        $idPelaku = $this->Pelaku()->Id;
        $status = $dokumen->Status;
        $bolehUbah = $this->BolehUbah($dokumen);
        $adaBarangStok = $dokumen->Detail()->whereNotNull('IdProduk')->exists();
        $bisaCatat = $izin['Kelola'] && in_array($status, [StatusPermintaanPembelian::Disetujui, StatusPermintaanPembelian::DijadikanPo, StatusPermintaanPembelian::Dibelanjakan], true)
            && $dokumen->Detail()->whereNull('IdProduk')->whereNull('IdTransaksiKasBank')->exists();
        $opsiBiaya = $bisaCatat ? app(OpsiPengeluaranPemilik::class)->Ambil() : ['Kategori' => [], 'Sumber' => []];

        return Inertia::render('Kelola/Pembelian/Permintaan/Detail', [
            ...$tampilan->Detail($dokumen, $this->LihatSemua()),
            'Izin' => $izin,
            'TampilHarga' => $this->LihatSemua(),
            'OpsiPemasok' => $izin['Kelola'] && $status === StatusPermintaanPembelian::Disetujui && $adaBarangStok ? app(DaftarPemasok::class)->AmbilPilihan() : [],
            'OpsiAkunSumber' => $opsiBiaya['Sumber'],
            'Lampiran' => ['Ekstensi' => (array) config('akuntansi.EkstensiLampiran'), 'UkuranMaksimalKb' => (int) config('akuntansi.UkuranMaksimalLampiranKb')],
            'HariIni' => $this->HariIni(),
            'Tindakan' => [
                'Ubah' => $bolehUbah && $status === StatusPermintaanPembelian::Draf,
                'Ajukan' => $bolehUbah && $status === StatusPermintaanPembelian::Draf,
                'Putuskan' => $izin['Setujui'] && $status === StatusPermintaanPembelian::Diajukan && $dokumen->DibuatOleh !== $idPelaku && $dokumen->DiajukanOleh !== $idPelaku,
                'JadikanPo' => $izin['Kelola'] && $status === StatusPermintaanPembelian::Disetujui && $adaBarangStok,
                'BelanjaLangsung' => $izin['Kelola'] && $status === StatusPermintaanPembelian::Disetujui && $adaBarangStok,
                'CatatPengeluaran' => $bisaCatat,
                'Batalkan' => $bolehUbah && $status->BisaBerubahKe(StatusPermintaanPembelian::Dibatalkan) && ($izin['Kelola'] || in_array($status, [StatusPermintaanPembelian::Draf, StatusPermintaanPembelian::Diajukan], true)),
            ],
        ]);
    }

    public function Ubah(string $permintaan, TampilanPermintaanPembelian $tampilan): Response|RedirectResponse
    {
        $dokumen = $this->CariDokumenPemohon($permintaan);

        if ($dokumen->Status !== StatusPermintaanPembelian::Draf) {
            return to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->withErrors(['Umum' => "Permintaan berstatus {$dokumen->Status->AmbilLabel()} tidak bisa diubah."]);
        }

        return $this->RenderForm('Ubah', $tampilan->Isian($dokumen, $this->LihatSemua()));
    }

    public function Perbarui(SimpanPermintaanPembelianPermintaan $permintaan, string $permintaanUuid, SimpanPermintaanPembelian $simpan): RedirectResponse
    {
        $dokumen = $this->CariDokumenPemohon($permintaanUuid);
        $gudang = $this->CariGudangBoleh((string) $permintaan->validated('UuidGudang'));
        $dokumen = $simpan->Jalankan($permintaan->AmbilData($gudang->id, $this->Pelaku()->Id, $this->LihatSemua()), $dokumen);
        $hasil = to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->with('Kilat', "Draf {$dokumen->Nomor} disimpan.");

        return $this->LanjutkanSetelahSimpan($permintaan, $hasil, fn () => $this->Ajukan($dokumen->Uuid, app(AjukanPermintaanPembelian::class)), 'kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid]);
    }

    public function Ajukan(string $permintaan, AjukanPermintaanPembelian $ajukan): RedirectResponse
    {
        $dokumen = $ajukan->Jalankan($this->CariDokumenPemohon($permintaan), $this->Pelaku()->Id);
        $pesan = $dokumen->Status === StatusPermintaanPembelian::Disetujui
            ? "{$dokumen->Nomor} disetujui. Jadikan pesanan pembelian bila sudah siap."
            : "{$dokumen->Nomor} menunggu persetujuan pemegang izin persetujuan pembelian.";

        return to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->with('Kilat', $pesan);
    }

    public function Setujui(string $permintaan, PutuskanPermintaanPembelian $putuskan): RedirectResponse
    {
        $dokumen = $putuskan->Jalankan($this->CariDokumen(PermintaanPembelian::class, $permintaan), $this->Pelaku()->Id);

        return to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->with('Kilat', "{$dokumen->Nomor} disetujui.");
    }

    public function Tolak(AlasanPembelianPermintaan $permintaan, string $permintaanUuid, PutuskanPermintaanPembelian $putuskan): RedirectResponse
    {
        $dokumen = $putuskan->Jalankan($this->CariDokumen(PermintaanPembelian::class, $permintaanUuid), $this->Pelaku()->Id, false, $permintaan->AmbilAlasan());

        return to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->with('Kilat', "{$dokumen->Nomor} ditolak dan kembali ke draf.");
    }

    public function Batalkan(AlasanPembelianPermintaan $permintaan, string $permintaanUuid, BatalkanPermintaanPembelian $batalkan): RedirectResponse
    {
        $dokumen = $batalkan->Jalankan($this->CariDokumenPemohon($permintaanUuid, true), $this->Pelaku()->Id, $permintaan->AmbilAlasan());

        return to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->with('Kilat', "{$dokumen->Nomor} dibatalkan.");
    }

    public function JadikanPo(JadikanPesananPembelianPermintaan $permintaan, string $permintaanUuid, JadikanPesananPembelian $jadikan): RedirectResponse
    {
        $dokumen = $this->CariDokumen(PermintaanPembelian::class, $permintaanUuid);
        $po = $jadikan->Jalankan($dokumen, $this->Pelaku()->Id, $permintaan->AmbilUuidPemasok());

        return to_route('kelola.pembelian.pesanan.detail', ['pesanan' => $po->Uuid])->with('Kilat', "Draf {$po->Nomor} dibuat dari {$dokumen->Nomor}. Periksa harga lalu ajukan.");
    }

    public function CatatPengeluaran(CatatPengeluaranPermintaanPermintaan $permintaan, string $permintaanUuid, int $baris, CatatPengeluaranPermintaan $catat): RedirectResponse
    {
        $dokumen = $this->CariDokumen(PermintaanPembelian::class, $permintaanUuid);
        $hasil = $catat->Jalankan($dokumen, $baris, AturanPembelian::Uang($permintaan->validated('Jumlah')), (string) $permintaan->validated('UuidAkunSumber'), $permintaan->AmbilTanggal(), $permintaan->AmbilFoto(), $this->Pelaku()->Id);
        $selesai = $dokumen->refresh()->Status === StatusPermintaanPembelian::Selesai;

        return to_route('kelola.pembelian.permintaan.detail', ['permintaan' => $dokumen->Uuid])->with('Kilat', "Pengeluaran {$hasil->NamaProduk} dicatat.".($selesai ? " {$dokumen->Nomor} selesai." : ''));
    }

    /** Pemegang izin kelola atau persetujuan melihat semua permintaan beserta harganya, pemohon murni hanya miliknya. */
    private function LihatSemua(): bool
    {
        return $this->CekIzin(IzinTenant::PembelianKelola) || $this->CekIzin(IzinTenant::PembelianPoSetujui);
    }

    /** Pemohon boleh mengubah permintaan buatannya sendiri, pemegang izin kelola semuanya. */
    private function BolehUbah(PermintaanPembelian $dokumen): bool
    {
        return $this->CekIzin(IzinTenant::PembelianKelola)
            || ($this->CekIzin(IzinTenant::PembelianPermintaanBuat) && $dokumen->DibuatOleh === $this->Pelaku()->Id);
    }

    private function CariDokumenLihat(string $uuid): PermintaanPembelian
    {
        /** @var PermintaanPembelian $dokumen */
        $dokumen = $this->CariDokumen(PermintaanPembelian::class, $uuid);
        abort_if(! $this->LihatSemua() && $dokumen->DibuatOleh !== $this->Pelaku()->Id, 404);

        return $dokumen;
    }

    /** Dokumen yang boleh diubah/diajukan/dibatalkan pelaku, selain itu 404 (tidak membocorkan keberadaannya). */
    private function CariDokumenPemohon(string $uuid, bool $pembatalan = false): PermintaanPembelian
    {
        /** @var PermintaanPembelian $dokumen */
        $dokumen = $this->CariDokumen(PermintaanPembelian::class, $uuid);
        abort_if(! $this->BolehUbah($dokumen), 404);
        // Pemohon murni hanya membatalkan permintaan yang belum diputuskan.
        abort_if($pembatalan && ! $this->CekIzin(IzinTenant::PembelianKelola) && ! in_array($dokumen->Status, [StatusPermintaanPembelian::Draf, StatusPermintaanPembelian::Diajukan], true), 403);

        return $dokumen;
    }

    /**
     * @param  array<string, mixed>|null  $permintaan
     */
    private function RenderForm(string $mode, ?array $permintaan): Response
    {
        return Inertia::render('Kelola/Pembelian/Permintaan/Form', [
            'Mode' => $mode,
            'Permintaan' => $permintaan,
            'OpsiPemasok' => app(DaftarPemasok::class)->AmbilPilihan(),
            'OpsiGudang' => $this->AmbilOpsiGudang(),
            'OpsiKategori' => app(OpsiPengeluaranPemilik::class)->Ambil()['Kategori'],
            'TampilHarga' => $this->LihatSemua(),
            'HariIni' => $this->HariIni(),
            'MaksimalBaris' => SimpanPesananPembelian::MAKS_BARIS,
        ]);
    }
}
