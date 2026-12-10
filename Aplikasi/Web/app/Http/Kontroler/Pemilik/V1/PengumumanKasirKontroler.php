<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Pemilik\V1;

use App\Domain\Tenant\Aksi\KirimPengumumanPemilik;
use App\Domain\Tenant\Kueri\PengumumanPemilikAktif;
use App\Domain\Tenant\Model\PengumumanPemilik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pengumuman pemilik ke layar kasir semua outlet (D-391): `GET|POST /api/pemilik/v1/pengumuman-kasir` dan
 * `DELETE .../{pengumuman}` (cabut). Izin `outlet.kelola`. Sampai ke kasir lewat `konfigurasi-aplikasi` (dibaca ulang
 * berkala oleh aplikasi kasir).
 */
final class PengumumanKasirKontroler extends DasarPemilikKontroler
{
    public function Daftar(PengumumanPemilikAktif $aktif): JsonResponse
    {
        return response()->json(['Pengumuman' => $aktif->Kueri()->get()->map(fn (PengumumanPemilik $p): array => $p->KeLarik())->all()]);
    }

    public function Kirim(Request $permintaan, KirimPengumumanPemilik $kirim): JsonResponse
    {
        $data = $permintaan->validate([
            'Judul' => ['required', 'string', 'max:80'],
            'Isi' => ['required', 'string', 'max:500'],
            'LamaHari' => ['sometimes', 'integer', 'min:1', 'max:30'],
        ]);
        $baris = $kirim->Kirim($this->Pengguna($permintaan)->Id, trim($data['Judul']), trim($data['Isi']), (int) ($data['LamaHari'] ?? 1));

        return response()->json(['Pengumuman' => $baris->KeLarik()], 201);
    }

    public function Cabut(string $pengumuman, KirimPengumumanPemilik $kirim): JsonResponse
    {
        $kirim->Cabut($pengumuman);

        return response()->json(['Dicabut' => true]);
    }
}
