<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Persediaan;

use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Persediaan\Kueri\DaftarSaldoStok;
use App\Domain\Tenant\Kueri\PengaturanPersediaanTenant;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Halaman saldo stok, izin `persediaan.lihat` (DesainF05a D; tipe FE `PropsSaldoStok`). Query: `kata`, `gudang`
 * (Uuid lokasi stok), `keadaan` (Semua/Ada/Nol/Minus), `urut` (Nama/-Nilai/Jumlah), `halaman`. Hanya lokasi stok di
 * outlet yang boleh diakses pelaku; lokasi yang diarsipkan ikut (berlabel di FE).
 */
final class SaldoStokKontroler extends DasarPersediaanKontroler
{
    public function Daftar(Request $permintaan, DaftarSaldoStok $daftar, PengaturanPersediaanTenant $pengaturan): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarSaldoStok::KOLOM_URUT, 'Nama', DaftarSaldoStok::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Persediaan/Saldo', 'Saldo', fn (): array => $daftar->AmbilTabel($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiGudang' => $this->AmbilOpsiGudang(false),
            'MetodeHpp' => $pengaturan->Ambil()->metodeHpp->value,
        ]);
    }

    /** D-396: ekspor saldo stok sesuai cari, lokasi, dan keadaan stok yang aktif di layar. */
    public function Ekspor(Request $permintaan, DaftarSaldoStok $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarSaldoStok::KOLOM_URUT, 'Nama', DaftarSaldoStok::KOLOM_SARING);
        $namaGudang = 'Semua lokasi';

        foreach ($this->AmbilOpsiGudang(false) as $opsi) {
            if ($opsi['Uuid'] === ($tabel->saring['Gudang'] ?? null)) {
                $namaGudang = $opsi['Nama'];
            }
        }

        $keadaan = ['Ada' => 'Ada stok', 'Nol' => 'Stok nol', 'Minus' => 'Stok minus'][$tabel->saring['Keadaan'] ?? ''] ?? 'Semua';

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->AmbilTabel($t, $this->IdOutletBoleh()),
            'Posisi Stok',
            'posisi-stok',
            [
                new KolomLaporan('Produk', JenisKolom::Teks, 34), new KolomLaporan('SKU', JenisKolom::Teks, 18),
                new KolomLaporan('Satuan', JenisKolom::Teks, 10), new KolomLaporan('Lokasi stok', JenisKolom::Teks, 24),
                new KolomLaporan('Outlet', JenisKolom::Teks, 24), new KolomLaporan('Jumlah tersedia', JenisKolom::Kuantitas),
                new KolomLaporan('HPP rata-rata', JenisKolom::Uang), new KolomLaporan('Nilai persediaan', JenisKolom::Uang, jumlahkan: true),
            ],
            fn (array $b): array => [$b['NamaProduk'], $b['Sku'] ?? '', $b['SimbolSatuan'], $b['NamaGudang'], $b['NamaOutlet'] ?? '', $b['JumlahTersedia'], $b['HppRataRata'], $b['NilaiPersediaan']],
            [['Lokasi stok', $namaGudang], ['Keadaan stok', $keadaan]],
        );
    }
}
