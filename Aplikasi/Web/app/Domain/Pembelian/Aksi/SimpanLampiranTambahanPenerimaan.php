<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Pembelian\Layanan\PenyimpanLampiranPembelian;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PenerimaanBarangLampiran;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * D-446: foto nota ke-2 dst. pada belanja/penerimaan (lampiran pertama ikut dokumennya sendiri). Setiap gambar
 * dikecilkan oleh `PenyimpanLampiranPembelian`. Berkas yang sudah tersimpan dihapus bila baris gagal dibuat.
 */
final class SimpanLampiranTambahanPenerimaan
{
    public function __construct(
        private readonly PenyimpanLampiranPembelian $penyimpan,
        private readonly KonteksTenant $konteks,
    ) {}

    /**
     * @param  list<UploadedFile>  $berkas
     */
    public function Jalankan(PenerimaanBarang $dokumen, array $berkas): void
    {
        $tersimpan = [];

        try {
            foreach (array_values($berkas) as $urutan => $file) {
                $hasil = $this->penyimpan->Simpan($this->konteks->Wajib(), 'penerimaan', $file);
                $tersimpan[] = $hasil['PathLampiran'];
                PenerimaanBarangLampiran::query()->create([...$hasil, 'IdPenerimaanBarang' => $dokumen->Id, 'Urutan' => $urutan + 1]);
            }
        } catch (Throwable $galat) {
            foreach ($tersimpan as $path) {
                $this->penyimpan->Hapus($path);
            }

            throw $galat;
        }
    }
}
