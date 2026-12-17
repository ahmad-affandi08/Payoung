<?php

declare(strict_types=1);

namespace App\Domain\Situs\Layanan;

/**
 * Slug halaman situs pemasaran (D-21): huruf kecil, angka, tanda hubung, paling banyak dua segmen (`fitur`,
 * `solusi/kafe-resto`). Segmen pertama tidak boleh memakai jalur sistem agar tidak menaungi rute aplikasi.
 */
final class AturanSlugSitus
{
    public const POLA = '[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)?';

    public const TERLARANG = [
        'masuk', 'daftar', 'kelola', 'legal', 's', 'api', 'webhook', 'sehat', 'undangan', 'verifikasi-email', 'ganti-email',
        'lupa-kata-sandi', 'atur-ulang-kata-sandi', 'keluar', 'pilih-tenant', 'kompatibilitas-perangkat', 'gambar-situs',
        'pratinjau-situs', 'peta-situs', 'ganti-kata-sandi', 'build', 'storage', 'meja', 'up', 'unduh-berkas', 'berhenti-langganan',
        'prospek', 'berhenti-prospek', 'blog', 'laporan-csp', 'pengembang', 'dukungan', 'status', 'pusat-bantuan', 'i', 'p', 'mitra',
    ];

    /** Pesan galat, atau null bila slug boleh dipakai. */
    public static function Periksa(string $slug): ?string
    {
        if (preg_match('#^'.self::POLA.'$#', $slug) !== 1 || strlen($slug) > 100) {
            return 'Slug hanya huruf kecil, angka, dan tanda hubung, paling banyak dua bagian (misal "fitur" atau "solusi/kafe").';
        }

        if (in_array(explode('/', $slug)[0], self::TERLARANG, true)) {
            return 'Slug ini dipakai sistem. Pilih slug lain.';
        }

        // F-07 mode service: `/{slugToko}/reservasi` adalah halaman reservasi online toko; bengkel (§9.10):
        // `/{slugToko}/servis/{token}` adalah halaman persetujuan estimasi servis; F-18 bagian 4: `absen` (tautan absen pribadi, D-198) dan `layar-absen`
        // bekas jalur tautan absensi (dihapus D-180) tetap dipesan supaya tautan lama tidak jatuh ke halaman situs; F-17 bagian 4: `/{slugToko}/kios/{token}` kios pesan sendiri.
        if (in_array(explode('/', $slug)[1] ?? null, ['reservasi', 'servis', 'absen', 'layar-absen', 'kios'], true)) {
            return 'Slug ini dipakai sistem. Pilih slug lain.';
        }

        return null;
    }
}
