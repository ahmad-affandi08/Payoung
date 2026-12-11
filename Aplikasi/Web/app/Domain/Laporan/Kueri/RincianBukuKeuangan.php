<?php

declare(strict_types=1);

namespace App\Domain\Laporan\Kueri;

use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Karyawan\Kueri\LaporanKomisi;
use App\Domain\Karyawan\Kueri\PenggajianUntukBuku;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Pembelian\Kueri\BelanjaPerNotaUntukBuku;
use App\Domain\Penjualan\Kueri\DaftarVoidRetur;
use App\Domain\Persediaan\Kueri\DaftarBahanTerbuang;
use App\Domain\Tenant\Layanan\PemeriksaFiturTenant;
use Closure;

/**
 * Bahan lembar rincian buku Excel laporan keuangan (D-401): Penggajian, Komisi, Bahan terbuang, Void dan retur, dan
 * Belanja per nota. Setiap lembar memakai kueri domainnya sendiri (yang sama dengan halaman daftarnya, jadi angkanya
 * sama dengan layar) dan hanya disiapkan bila dipilih dan pengguna berizin. Lembar tanpa izin dilewati, bukan ditolak,
 * supaya lembar lain tetap bisa diunduh.
 */
final class RincianBukuKeuangan
{
    /** Baris paling banyak untuk lembar yang dibaca dari daftar bertabel. */
    public const BATAS_BARIS = 10000;

    public function __construct(
        private readonly PenggajianUntukBuku $penggajian,
        private readonly LaporanKomisi $komisi,
        private readonly DaftarBahanTerbuang $bahanTerbuang,
        private readonly DaftarVoidRetur $voidRetur,
        private readonly BelanjaPerNotaUntukBuku $belanja,
        private readonly PemeriksaFiturTenant $fitur,
    ) {}

    /**
     * @param  list<string>  $dipilih  kode lembar yang dipilih
     * @param  list<int>|null  $idOutlet  null = semua outlet
     * @param  Closure(IzinTenant): bool  $boleh  apakah pengguna memegang izin itu
     * @return array<string, mixed> kunci `Penggajian`, `Komisi`, `BahanTerbuang`, `Refund`, `BelanjaPerNota` bila disiapkan
     */
    public function Siapkan(array $dipilih, string $dari, string $sampai, ?array $idOutlet, int $idTenant, Closure $boleh): array
    {
        $hasil = [];
        $rentang = $dari.'..'.$sampai;

        if (in_array('Penggajian', $dipilih, true) && $boleh(IzinTenant::KaryawanGajiKelola)) {
            $hasil['Penggajian'] = $this->penggajian->Ambil($dari, $sampai, $idOutlet);
        }

        if (in_array('Komisi', $dipilih, true) && $boleh(IzinTenant::KaryawanLihat) && $this->fitur->CekAktif($idTenant, 'karyawan.komisi')) {
            $hasil['Komisi'] = $this->BacaSemua(
                fn (DataPermintaanTabel $t): array => $this->komisi->Ambil($t, $idOutlet),
                LaporanKomisi::KOLOM_URUT,
                'Nama',
                LaporanKomisi::KOLOM_SARING,
                ['TanggalBisnis' => $rentang],
            );
        }

        if (in_array('BahanTerbuang', $dipilih, true) && $boleh(IzinTenant::PersediaanLihat)) {
            $hasil['BahanTerbuang'] = $this->BacaSemua(
                fn (DataPermintaanTabel $t): array => $this->bahanTerbuang->AmbilTabel($t, $idOutlet),
                DaftarBahanTerbuang::KOLOM_URUT,
                'TanggalBisnis',
                DaftarBahanTerbuang::KOLOM_SARING,
                ['Tanggal' => $rentang],
            );
        }

        if (in_array('Refund', $dipilih, true) && $boleh(IzinTenant::LaporanPenjualanLihat)) {
            $hasil['Refund'] = $this->BacaSemua(
                fn (DataPermintaanTabel $t): array => $this->voidRetur->AmbilTabel($t, $idOutlet, $idTenant),
                DaftarVoidRetur::KOLOM_URUT,
                'Waktu',
                DaftarVoidRetur::KOLOM_SARING,
                ['TanggalBisnis' => $rentang],
            );
        }

        if (in_array('BelanjaPerNota', $dipilih, true) && $boleh(IzinTenant::PembelianKelola)) {
            $hasil['BelanjaPerNota'] = $this->belanja->Ambil($dari, $sampai, $idOutlet);
        }

        return $hasil;
    }

    /**
     * Membaca semua halaman kueri daftar (urut naik menurut tanggal) sampai batas baris.
     *
     * @param  Closure(DataPermintaanTabel): array{Data: list<array<string, mixed>>, Meta: array{JumlahHalaman: int}}  $ambil
     * @param  list<string>  $kolomUrut
     * @param  list<string>  $kolomSaring
     * @param  array<string, string>  $saring
     * @return list<array<string, mixed>>
     */
    private function BacaSemua(Closure $ambil, array $kolomUrut, string $urut, array $kolomSaring, array $saring): array
    {
        $hasil = [];

        for ($halaman = 1; ; $halaman++) {
            $tabel = DataPermintaanTabel::Dari(
                ['halaman' => $halaman, 'perHalaman' => max(DataPermintaanTabel::UKURAN_HALAMAN), 'urut' => $urut, 'saring' => $saring],
                $kolomUrut,
                $urut,
                $kolomSaring,
            );
            $isi = $ambil($tabel);
            array_push($hasil, ...$isi['Data']);

            if ($halaman >= $isi['Meta']['JumlahHalaman'] || count($hasil) >= self::BATAS_BARIS) {
                return array_slice($hasil, 0, self::BATAS_BARIS);
            }
        }
    }
}
