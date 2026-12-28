<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Layanan\PenyimpanSwafoto;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\Karyawan;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Swafoto absen milik karyawan itu sendiri di Riwayat halaman Absen (F-18, D-459). Milik orang lain atau tanpa foto = 404. */
final class FotoAbsenSaya
{
    public function __construct(private readonly PenyimpanSwafoto $penyimpan) {}

    public function Unduh(Karyawan $karyawan, string $absensi, string $jenis): StreamedResponse
    {
        $baris = Absensi::query()->where('Uuid', $absensi)->where('IdKaryawan', $karyawan->Id)->first();

        return $this->penyimpan->Unduh($jenis === 'masuk' ? $baris?->PathSwafotoMasuk : $baris?->PathSwafotoKeluar);
    }
}
