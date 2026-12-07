<?php

declare(strict_types=1);

namespace App\Domain\Kasir\Penangan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Peristiwa\PeristiwaIntegrasi;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Kasir\Model\Shift;
use App\Domain\Organisasi\Aksi\BuatNotifikasiPengguna;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Enum\JenisNotifikasiPengguna;
use App\Domain\Organisasi\Kueri\PenerimaNotifikasi;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use App\Domain\Tenant\Kueri\PengaturanKasirTenant;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * D-366 (OWN-03): kabar seketika ke pengguna berizin `laporan.penjualan.lihat` (outlet shift dalam cakupannya) saat shift
 * ditutup, termasuk tutup paksa, dengan selisih kas di luar `ToleransiSelisihKas` pengaturan kasir. Sebelumnya selisih
 * hanya muncul di ringkasan operasional harian. Penangan non-kritis: antrean, setelah commit. Idempoten per (shift, buka
 * ulang ke-n) lewat kunci peristiwa, sehingga tutup ulang setelah buka ulang dikabarkan lagi tetapi antrean yang
 * diulang tidak menggandakannya.
 */
final class BeritahuSelisihKasShift implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 3;

    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly PengaturanKasirTenant $pengaturan,
        private readonly PenerimaNotifikasi $penerima,
        private readonly BuatNotifikasiPengguna $buat,
        private readonly PetaUuidOutlet $outlet,
    ) {}

    public function handle(PeristiwaIntegrasi $peristiwa): void
    {
        if ($peristiwa->jenis !== 'shift.ditutup' || ! is_string($peristiwa->data['Selisih'] ?? null)) {
            return;
        }

        $sebelumnya = $this->konteks->Ambil();
        $this->konteks->Atur($peristiwa->idTenant);

        try {
            $selisih = Uang::Dari($peristiwa->data['Selisih']);
            $mutlak = $selisih->BernilaiNegatif() ? $selisih->Kali(-1) : $selisih;

            if ($mutlak->Bandingkan($this->pengaturan->Ambil()->toleransiSelisihKas) <= 0) {
                return;
            }

            $shift = Shift::query()->whereKey($peristiwa->idDokumen)->first();

            if ($shift === null) {
                return;
            }

            $namaOutlet = $this->outlet->AmbilRingkas([$shift->IdOutlet])[0]['Nama'] ?? 'Outlet';
            $judul = ($selisih->BernilaiNegatif() ? 'Kas shift kurang ' : 'Kas shift lebih ').$mutlak->FormatRupiah();
            $isi = "{$namaOutlet} | {$shift->TanggalBisnis->format('d/m/Y')}. Kas seharusnya "
                .Uang::Dari((string) $peristiwa->data['KasSeharusnya'])->FormatRupiah().', dihitung '
                .Uang::Dari((string) $peristiwa->data['KasAktual'])->FormatRupiah().'.';

            foreach ($this->penerima->AmbilIdPengguna($peristiwa->idTenant, IzinTenant::LaporanPenjualanLihat, $shift->IdOutlet) as $idPengguna) {
                $this->buat->Jalankan(
                    $idPengguna,
                    JenisNotifikasiPengguna::SelisihKas,
                    "SelisihKas:Shift:{$shift->Uuid}:{$peristiwa->kunci}",
                    $judul,
                    $isi,
                    ['Tautan' => 'shift', 'Href' => "/kelola/kasir/shift/{$shift->Uuid}"],
                );
            }
        } finally {
            $sebelumnya === null ? $this->konteks->Kosongkan() : $this->konteks->Atur($sebelumnya);
        }
    }
}
