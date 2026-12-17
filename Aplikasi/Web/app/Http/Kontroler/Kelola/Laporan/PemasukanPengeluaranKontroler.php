<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Laporan;

use App\Domain\Akuntansi\Kueri\LabaRugi;
use App\Domain\Akuntansi\Kueri\PemasukanPengeluaran;
use App\Domain\Akuntansi\Layanan\PenyusunBukuPemasukanPengeluaran;
use App\Domain\Bersama\Laporan\ItemRingkasan;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Laporan\NamaBerkasUnduhan;
use App\Domain\Bersama\Laporan\PenulisXlsxLaporan;
use App\Domain\Laporan\Kueri\LaporanPenjualan;
use App\Domain\Laporan\Kueri\LaporanStok;
use App\Domain\Laporan\Kueri\RincianBukuKeuangan;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use App\Domain\Penjualan\Data\DataSaringLaporanPenjualan;
use App\Http\Kontroler\Kelola\Akuntansi\DasarAkuntansiKontroler;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Laporan Pemasukan & Pengeluaran (D-255; `/kelola/laporan/pemasukan-pengeluaran`, izin `laporan.keuangan.lihat`, fitur
 * `laporan.lengkap`, outlet akses pelaku): uang yang benar-benar masuk dan keluar kas & bank pada satu periode, dengan
 * pembanding periode sebelumnya. Ekspor mengikuti templat seragam D-43 (Excel, CSV, cetak).
 */
final class PemasukanPengeluaranKontroler extends DasarAkuntansiKontroler
{
    public function Halaman(Request $permintaan, PemasukanPengeluaran $kueri): Response
    {
        $saring = $this->AmbilSaringLaporan($permintaan);

        return Inertia::render('Kelola/Laporan/PemasukanPengeluaran', [
            'Saring' => self::PetakanSaring($saring, $permintaan),
            'Laporan' => $kueri->Ambil($saring),
            'OpsiOutlet' => $this->AmbilOpsiOutlet(),
        ]);
    }

    /**
     * Transaksi pembentuk satu baris laporan (JSON untuk dialog rincian): `arah` (`Masuk`, `Keluar`, `DiLuar`), `kelompok`
     * dan `label` persis seperti di baris laporan, dengan saringan periode dan outlet yang sama.
     */
    public function Rincian(Request $permintaan, PemasukanPengeluaran $kueri): JsonResponse
    {
        $hasil = $kueri->Rincian(
            $this->AmbilSaringLaporan($permintaan),
            (string) $permintaan->query('arah', ''),
            (string) $permintaan->query('kelompok', ''),
            (string) $permintaan->query('label', ''),
        );
        abort_if($hasil === null, 404);

        return response()->json($hasil);
    }

    public function Ekspor(Request $permintaan, PemasukanPengeluaran $kueri): SymfonyResponse
    {
        $saring = $this->AmbilSaringLaporan($permintaan);
        $laporan = $kueri->Ambil($saring);
        /** @var array{Dari: string, Sampai: string, DariSebelumnya: string, SampaiSebelumnya: string, Hari: int} $periode */
        $periode = $laporan['Periode'];
        /** @var array<string, string|null> $ringkasan */
        $ringkasan = $laporan['Ringkasan'];
        $namaOutlet = '';

        foreach ($this->AmbilOpsiOutlet() as $o) {
            if ($saring->idOutlet !== null && $o['Uuid'] === $permintaan->query('outlet')) {
                $namaOutlet = $o['Nama'];
            }
        }

        $baris = static function () use ($laporan): iterable {
            foreach (['Masuk' => 'Uang masuk', 'Keluar' => 'Uang keluar'] as $kunci => $arah) {
                /** @var list<array<string, string|null>> $isi */
                $isi = $laporan[$kunci];

                foreach ($isi as $b) {
                    yield [$arah, (string) $b['Kelompok'], (string) $b['Label'], (string) $b['Nilai'], $b['Porsi'], (string) $b['NilaiSebelumnya']];
                }
            }
        };

        return $this->SajikanLaporan(
            $permintaan,
            'Pemasukan & Pengeluaran',
            'pemasukan-pengeluaran-'.$saring->dari.'-'.$saring->sampai,
            [
                new KolomLaporan('Arah', JenisKolom::Teks, 14),
                new KolomLaporan('Kelompok', JenisKolom::Teks, 32),
                new KolomLaporan('Kategori', JenisKolom::Teks, 40),
                new KolomLaporan('Periode ini', JenisKolom::Uang, 22),
                new KolomLaporan('Porsi (%)', JenisKolom::Persen, 12),
                new KolomLaporan('Periode sebelumnya', JenisKolom::Uang, 22),
            ],
            $baris,
            [
                ['Periode', $this->LabelPeriode(CarbonImmutable::parse($periode['Dari']), CarbonImmutable::parse($periode['Sampai']))],
                ['Pembanding', $this->LabelPeriode(CarbonImmutable::parse($periode['DariSebelumnya']), CarbonImmutable::parse($periode['SampaiSebelumnya']))],
                ['Dasar hitung', 'Uang masuk dan keluar kas atau bank'],
            ],
            [
                new ItemRingkasan('Uang masuk', (string) $ringkasan['Masuk'], JenisKolom::Uang),
                new ItemRingkasan('Uang keluar', (string) $ringkasan['Keluar'], JenisKolom::Uang),
                new ItemRingkasan('Selisih', (string) $ringkasan['Selisih'], JenisKolom::Uang),
                new ItemRingkasan('Di luar hitungan usaha', (string) $ringkasan['DiLuarUsaha'], JenisKolom::Uang),
            ],
            $this->LabelCakupan($namaOutlet),
        );
    }

    /**
     * Buku kerja Excel banyak lembar dengan rumus (D-255 tahap 2). `lembar[]` memilih lembar (lihat
     * `PenyusunBukuPemasukanPengeluaran::KODE_LEMBAR`), Ringkasan selalu ikut. Lembar yang dibutuhkan rumus tetapi tidak
     * dipilih disembunyikan. Rute memasang `EksporDiLatarBelakang`, jadi berkas disiapkan lewat Pusat Unduhan.
     */
    public function Buku(Request $permintaan, PemasukanPengeluaran $kueri, PenyusunBukuPemasukanPengeluaran $penyusun, PetaUuidOutlet $petaOutlet, LabaRugi $labaRugi, LaporanStok $laporanStok, LaporanPenjualan $laporanPenjualan, RincianBukuKeuangan $rincian): SymfonyResponse
    {
        $saring = $this->AmbilSaringLaporan($permintaan);
        $diminta = $permintaan->query('lembar', []);
        $dipilih = PenyusunBukuPemasukanPengeluaran::NormalkanPilihan(is_array($diminta) ? array_values(array_map('strval', $diminta)) : []);
        $hitungan = $kueri->Siapkan($saring);
        $tambahan = [];

        // Laba rugi memakai HPP dan Stok memakai data persediaan, jadi hanya disiapkan bila dipilih. Stok butuh izin lihat
        // persediaan: tanpa izin itu lembarnya dilewati, bukan ditolak, supaya buku lain tetap bisa diunduh.
        if (in_array(PenyusunBukuPemasukanPengeluaran::KODE_LABA_RUGI, $dipilih, true)) {
            $tambahan['LabaRugi'] = $labaRugi->Ambil($hitungan->saring);
        }

        if (in_array(PenyusunBukuPemasukanPengeluaran::KODE_STOK, $dipilih, true) && app(AksesPengguna::class)->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::PersediaanLihat)) {
            $idOutlet = $saring->idOutlet === null ? $this->IdOutletBoleh() : [$saring->idOutlet];
            $tambahan['Stok'] = $laporanStok->NilaiPersediaan(CarbonImmutable::parse($hitungan->saring->sampai), $idOutlet);
        }

        // Penjualan per produk memakai HPP dan butuh izin laporan penjualan: tanpa izin itu lembarnya dilewati.
        if (in_array(PenyusunBukuPemasukanPengeluaran::KODE_PENJUALAN_PRODUK, $dipilih, true) && app(AksesPengguna::class)->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::LaporanPenjualanLihat)) {
            $idOutletProduk = $saring->idOutlet === null ? $this->IdOutletBoleh() : [$saring->idOutlet];
            $tambahan['PenjualanProduk'] = $laporanPenjualan->PerProdukUntukBuku(new DataSaringLaporanPenjualan(
                CarbonImmutable::parse($hitungan->saring->dari),
                CarbonImmutable::parse($hitungan->saring->sampai),
                $idOutletProduk,
            ));
        }

        // D-401: lembar rincian (Penggajian, Komisi, Bahan terbuang, Void dan retur, Belanja per nota). Tiap lembar hanya
        // disiapkan bila pengguna berizin untuk domainnya, sama seperti Stok dan Penjualan per produk di atas.
        $akses = app(AksesPengguna::class);
        $tambahan += $rincian->Siapkan(
            $dipilih,
            $hitungan->saring->dari,
            $hitungan->saring->sampai,
            $saring->idOutlet === null ? $this->IdOutletBoleh() : [$saring->idOutlet],
            $this->IdTenant(),
            fn (IzinTenant $izin): bool => $akses->CekIzin($this->IdTenant(), $this->Pelaku()->Id, $izin),
        );

        $namaOutlet = [];
        $namaDipilih = '';

        foreach ($petaOutlet->AmbilRingkas($this->IdOutletBoleh()) as $o) {
            $namaOutlet[$o['Id']] = $o['Nama'];

            if ($saring->idOutlet === $o['Id']) {
                $namaDipilih = $o['Nama'];
            }
        }

        $lembar = $penyusun->Susun($this->IdTenant(), $hitungan, $namaOutlet, $dipilih, $this->LabelCakupan($namaDipilih), $tambahan);

        $tempat = $namaDipilih !== '' ? $namaDipilih : ($lembar[0]->definisi->namaUsaha ?? '');

        return PenulisXlsxLaporan::AlirkanBuku($lembar, NamaBerkasUnduhan::Susun('Laporan Pemasukan dan Pengeluaran', $tempat, NamaBerkasUnduhan::Ringkas($hitungan->saring->dari.' - '.$hitungan->saring->sampai)));
    }
}
