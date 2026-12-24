<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Pemilik\V1;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Dukungan\Aksi\BalasTiketDukungan;
use App\Domain\Dukungan\Aksi\BuatTiketDukungan;
use App\Domain\Dukungan\Data\DataTiketBaru;
use App\Domain\Dukungan\Enum\KanalTiketDukungan;
use App\Domain\Dukungan\Kueri\TiketDukunganAplikasi;
use App\Domain\Dukungan\Layanan\PenyusunKonteksTiketAplikasi;
use App\Http\Permintaan\Aplikasi\BalasTiketAplikasiPermintaan;
use App\Http\Permintaan\Aplikasi\BuatTiketAplikasiPermintaan;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Tombol Bantuan di Aplikasi Owner (P-09): buat tiket dengan konteks otomatis (aplikasi, platform, versi, layar asal,
 * log singkat), lihat tiket tenant, dan balas. Tiket tenant yang sama dengan back-office, jadi Owner melihat semua
 * tiket tenantnya. Tanpa izin khusus: setiap pengguna Owner boleh meminta bantuan.
 */
final class BantuanKontroler extends DasarPemilikKontroler
{
    private const MENIT_KUNCI_IDEMPOTEN = 10;

    public function Daftar(TiketDukunganAplikasi $kueri): JsonResponse
    {
        return response()->json(['Tiket' => $kueri->Daftar(null)]);
    }

    public function Buat(BuatTiketAplikasiPermintaan $permintaan, BuatTiketDukungan $buat, PenyusunKonteksTiketAplikasi $penyusun, TiketDukunganAplikasi $kueri): JsonResponse
    {
        $pengguna = $this->Pengguna($permintaan);
        $konteks = $penyusun->Susun([
            'Aplikasi' => 'Aplikasi Owner',
            'Platform' => $this->Header($permintaan, 'X-Platform-Aplikasi'),
            'Versi aplikasi' => $this->Header($permintaan, 'X-Versi-Aplikasi'),
        ], $permintaan->AmbilLayarAsal(), $permintaan->AmbilLog());
        $uuid = $this->SekaliPerKunci($permintaan, fn (): string => $buat->Jalankan($pengguna->Id, $pengguna->Nama, new DataTiketBaru(
            kategori: $permintaan->AmbilKategori(),
            prioritas: $permintaan->AmbilPrioritas(),
            judul: $permintaan->AmbilJudul(),
            isi: $permintaan->AmbilIsi(),
            konteks: $konteks,
            kanal: KanalTiketDukungan::AplikasiPemilik,
        ))->Uuid);

        return response()->json(['Tiket' => $kueri->Ringkas($kueri->Cari($uuid, null))], 201);
    }

    public function Tampilkan(string $tiket, TiketDukunganAplikasi $kueri): JsonResponse
    {
        return response()->json(['Tiket' => $kueri->Detail($kueri->Cari($tiket, null))]);
    }

    public function Balas(string $tiket, BalasTiketAplikasiPermintaan $permintaan, TiketDukunganAplikasi $kueri, BalasTiketDukungan $balas): JsonResponse
    {
        $pengguna = $this->Pengguna($permintaan);
        $uuid = $this->SekaliPerKunci($permintaan, fn (): string => $balas->Jalankan($pengguna->Id, $pengguna->Nama, $kueri->Cari($tiket, null), $permintaan->AmbilIsi())->Uuid);

        return response()->json(['Tiket' => $kueri->Detail($kueri->Cari($uuid, null))]);
    }

    /**
     * Kirim ulang karena sinyal putus dengan `Idempotency-Key` yang sama tidak membuat tiket atau balasan kedua. Tanpa
     * header itu (aplikasi lama) selalu dikerjakan.
     *
     * @param  Closure(): string  $kerja  mengembalikan Uuid tiket
     */
    private function SekaliPerKunci(Request $permintaan, Closure $kerja): string
    {
        $kunci = $this->Header($permintaan, 'Idempotency-Key');

        if ($kunci === null) {
            return $kerja();
        }

        $kunciCache = 'pemilik.bantuan:'.$this->IdTenant().':'.$this->Pengguna($permintaan)->Id.':'.hash('sha256', $permintaan->path().'|'.$kunci);

        if (! Cache::add($kunciCache.':proses', true, 60)) {
            throw new PelanggaranAturanBisnis('SedangDiproses', 'Kiriman ini sedang diproses. Tunggu sebentar lalu muat ulang.', 'Umum', 409);
        }

        try {
            $tersimpan = Cache::get($kunciCache);

            if (is_string($tersimpan)) {
                return $tersimpan;
            }

            $uuid = $kerja();
            Cache::put($kunciCache, $uuid, now()->addMinutes(self::MENIT_KUNCI_IDEMPOTEN));

            return $uuid;
        } finally {
            Cache::forget($kunciCache.':proses');
        }
    }

    private function Header(Request $permintaan, string $nama): ?string
    {
        $nilai = $permintaan->header($nama);

        return is_string($nilai) && trim($nilai) !== '' ? trim($nilai) : null;
    }
}
