<?php

declare(strict_types=1);

namespace App\Domain\Kasir\Tugas;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Kasir\Model\Shift;
use App\Domain\Organisasi\Aksi\BuatNotifikasiPengguna;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Enum\JenisNotifikasiPengguna;
use App\Domain\Organisasi\Kueri\PenerimaNotifikasi;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use App\Domain\Tenant\Kueri\PengaturanKasirTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * D-366 (OWN-03): kabar seketika ke pengguna berizin `laporan.penjualan.lihat` (outlet shift dalam cakupannya) saat shift
 * ditutup, termasuk tutup paksa, dengan selisih kas di luar `ToleransiSelisihKas` pengaturan kasir. Diantrekan oleh
 * `BeritahuSelisihKasShift` hanya untuk peristiwa `shift.ditutup` (D-374). Idempoten per (shift, buka ulang ke-n) lewat
 * kunci peristiwa, sehingga tutup ulang setelah buka ulang dikabarkan lagi tetapi antrean yang diulang tidak
 * menggandakannya.
 */
final class BeritahuSelisihKasShiftTugas implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  array<string, mixed>  $data  isi peristiwa `shift.ditutup` (Selisih, KasSeharusnya, KasAktual) */
    public function __construct(
        public readonly int $idTenant,
        public readonly int $idShift,
        public readonly string $kunci,
        public readonly array $data,
    ) {}

    public function handle(
        KonteksTenant $konteks,
        PengaturanKasirTenant $pengaturan,
        PenerimaNotifikasi $penerima,
        BuatNotifikasiPengguna $buat,
        PetaUuidOutlet $outlet,
    ): void {
        $sebelumnya = $konteks->Ambil();
        $konteks->Atur($this->idTenant);

        try {
            $selisih = Uang::Dari($this->data['Selisih']);
            $mutlak = $selisih->BernilaiNegatif() ? $selisih->Kali(-1) : $selisih;

            if ($mutlak->Bandingkan($pengaturan->Ambil()->toleransiSelisihKas) <= 0) {
                return;
            }

            $shift = Shift::query()->whereKey($this->idShift)->first();

            if ($shift === null) {
                return;
            }

            $namaOutlet = $outlet->AmbilRingkas([$shift->IdOutlet])[0]['Nama'] ?? 'Outlet';
            $judul = ($selisih->BernilaiNegatif() ? 'Kas shift kurang ' : 'Kas shift lebih ').$mutlak->FormatRupiah();
            $isi = "{$namaOutlet} | {$shift->TanggalBisnis->format('d/m/Y')}. Kas seharusnya "
                .Uang::Dari((string) $this->data['KasSeharusnya'])->FormatRupiah().', dihitung '
                .Uang::Dari((string) $this->data['KasAktual'])->FormatRupiah().'.';

            foreach ($penerima->AmbilIdPengguna($this->idTenant, IzinTenant::LaporanPenjualanLihat, $shift->IdOutlet) as $idPengguna) {
                $buat->Jalankan(
                    $idPengguna,
                    JenisNotifikasiPengguna::SelisihKas,
                    "SelisihKas:Shift:{$shift->Uuid}:{$this->kunci}",
                    $judul,
                    $isi,
                    ['Tautan' => 'shift', 'Href' => "/kelola/kasir/shift/{$shift->Uuid}"],
                );
            }
        } finally {
            $sebelumnya === null ? $konteks->Kosongkan() : $konteks->Atur($sebelumnya);
        }
    }
}
