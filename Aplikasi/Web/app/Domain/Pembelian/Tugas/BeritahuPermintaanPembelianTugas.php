<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Tugas;

use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Organisasi\Aksi\BuatNotifikasiPengguna;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Enum\JenisNotifikasiPengguna;
use App\Domain\Organisasi\Kueri\PenerimaNotifikasi;
use App\Domain\Pembelian\Enum\StatusPermintaanPembelian;
use App\Domain\Pembelian\Model\PermintaanPembelian;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * D-436 / PLT-08: kabar perjalanan permintaan pembelian, supaya permintaan tidak menunggu sampai ada yang membuka menu.
 * - `Diajukan`: ke pemegang `pembelian.po.setujui` di outlet permintaan (yang akan memutuskan);
 * - `Disetujui`: ke pembuatnya dan ke pemegang `pembelian.kelola` di outlet itu (yang akan membelikan);
 * - `Ditolak`: ke pembuatnya, supaya bisa memperbaiki.
 * Pelakunya sendiri tidak diberi kabar. Satu kabar per permintaan, kejadian, dan penerima (kunci unik), jadi tugas yang
 * diulang tidak menggandakannya. Kabar hanya dikirim bila permintaan masih di status yang bersangkutan.
 */
final class BeritahuPermintaanPembelianTugas implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $idTenant,
        public readonly int $idPermintaan,
        public readonly string $kejadian,
        public readonly int $idPelaku,
    ) {}

    public function handle(KonteksTenant $konteks, PenerimaNotifikasi $penerima, BuatNotifikasiPengguna $buat): void
    {
        $sebelumnya = $konteks->Ambil();
        $konteks->Atur($this->idTenant);

        try {
            $permintaan = PermintaanPembelian::query()->whereKey($this->idPermintaan)->first();

            if ($permintaan === null || ! $this->MasihBerlaku($permintaan)) {
                return;
            }

            [$judul, $isi, $idPenerima] = match ($this->kejadian) {
                'Diajukan' => [
                    "Permintaan {$permintaan->Nomor} menunggu persetujuan",
                    'Ada permintaan pembelian baru. Periksa lalu setujui atau tolak.',
                    $penerima->AmbilIdPengguna($this->idTenant, IzinTenant::PembelianPoSetujui, $permintaan->IdOutlet),
                ],
                'Disetujui' => [
                    "Permintaan {$permintaan->Nomor} disetujui",
                    'Permintaan sudah disetujui dan siap dibelikan.',
                    [...$penerima->AmbilIdPengguna($this->idTenant, IzinTenant::PembelianKelola, $permintaan->IdOutlet), ...($permintaan->DibuatOleh === null ? [] : [$permintaan->DibuatOleh])],
                ],
                default => [
                    "Permintaan {$permintaan->Nomor} ditolak",
                    ($permintaan->AlasanDitolak ?? 'Perbaiki permintaan lalu ajukan lagi.'),
                    $permintaan->DibuatOleh === null ? [] : [$permintaan->DibuatOleh],
                ],
            };

            foreach (array_values(array_unique($idPenerima)) as $idPengguna) {
                if ($idPengguna === $this->idPelaku) {
                    continue;
                }

                $buat->Jalankan(
                    $idPengguna,
                    JenisNotifikasiPengguna::PermintaanPembelian,
                    "PermintaanPembelian:{$permintaan->Uuid}:{$this->kejadian}",
                    $judul,
                    $isi,
                    ['Tautan' => 'notifikasi', 'Href' => "/kelola/pembelian/permintaan/{$permintaan->Uuid}"],
                );
            }
        } finally {
            $sebelumnya === null ? $konteks->Kosongkan() : $konteks->Atur($sebelumnya);
        }
    }

    private function MasihBerlaku(PermintaanPembelian $permintaan): bool
    {
        return match ($this->kejadian) {
            'Diajukan' => $permintaan->Status === StatusPermintaanPembelian::Diajukan,
            'Disetujui' => in_array($permintaan->Status, [StatusPermintaanPembelian::Disetujui, StatusPermintaanPembelian::DijadikanPo, StatusPermintaanPembelian::Dibelanjakan, StatusPermintaanPembelian::Selesai], true),
            default => $permintaan->Status === StatusPermintaanPembelian::Draf && $permintaan->AlasanDitolak !== null,
        };
    }
}
