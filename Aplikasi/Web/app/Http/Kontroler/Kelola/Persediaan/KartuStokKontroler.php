<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Persediaan;

use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Katalog\Kueri\InfoProdukStok;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use App\Domain\Persediaan\Kueri\KartuStok;
use App\Http\Respons\ResponsTabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Halaman kartu stok, izin `persediaan.lihat` (DesainF05a D; tipe FE `PropsKartuStok`). Query: `produk` & `gudang`
 * (Uuid), `dari` & `sampai` (`YYYY-MM-DD`, bawaan awal bulan s.d. hari ini menurut tanggal bisnis outlet lokasi),
 * `halaman` & `perHalaman` (TabelData D-16). Produk tenant lain = 404; lokasi tenant lain atau di outlet di luar akses = 404. Tanpa produk atau
 * lokasi terpilih: `Mutasi`, `SaldoAwal`, `SaldoAkhir` null (FE menampilkan pemilih).
 */
final class KartuStokKontroler extends DasarPersediaanKontroler
{
    public function Tampilkan(Request $permintaan, KartuStok $kartu, InfoProdukStok $infoProduk, TanggalBisnisOutlet $tanggalBisnis): Response|JsonResponse
    {
        $uuidProduk = self::AmbilTeks($permintaan->query('produk'));
        $uuidGudang = self::AmbilTeks($permintaan->query('gudang'));

        $produk = null;

        if ($uuidProduk !== null) {
            $produk = $infoProduk->AmbilDariUuid([$uuidProduk])[$uuidProduk] ?? null;
            abort_if($produk === null, 404);
        }

        $gudang = $uuidGudang === null ? null : $this->CariGudangBoleh($uuidGudang);
        $hariIni = $tanggalBisnis->Hitung($gudang?->idOutlet);
        $dari = self::UraiTanggal($permintaan->query('dari')) ?? $hariIni->startOfMonth();
        $sampai = self::UraiTanggal($permintaan->query('sampai')) ?? $hariIni;

        if ($dari->greaterThan($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $tabel = DataPermintaanTabel::Dari($permintaan->query(), [], '');
        $isi = $produk !== null && $gudang !== null
            ? $kartu->Ambil($produk->id, $gudang->id, $dari, $sampai, $tabel->halaman, $tabel->perHalaman)
            : ['SaldoAwal' => null, 'SaldoAkhir' => null, 'Mutasi' => null];

        // TabelData (D-16): halaman mutasi berikutnya diminta ke URL yang sama sebagai JSON.
        if (ResponsTabel::MintaData($permintaan)) {
            return response()->json($isi['Mutasi'] ?? ['Data' => [], 'Meta' => ['Halaman' => 1, 'PerHalaman' => $tabel->perHalaman, 'Total' => 0, 'JumlahHalaman' => 1]]);
        }

        return Inertia::render('Kelola/Persediaan/KartuStok', [
            'Produk' => $produk === null ? null : [
                'Uuid' => $produk->uuid,
                'Nama' => $produk->nama,
                'Sku' => $produk->sku,
                'SimbolSatuan' => $produk->simbolSatuan,
                'Pelacakan' => $produk->pelacakan->value,
            ],
            'Gudang' => $gudang === null ? null : [
                'Uuid' => $gudang->uuid,
                'Kode' => $gudang->kode,
                'Nama' => $gudang->nama,
                'Jenis' => $gudang->jenis->value,
                'NamaOutlet' => $gudang->namaOutlet,
                'Aktif' => $gudang->aktif,
            ],
            'Saring' => [
                'UuidProduk' => $produk?->uuid,
                'UuidGudang' => $gudang?->uuid,
                'Dari' => $dari->toDateString(),
                'Sampai' => $sampai->toDateString(),
            ],
            ...$isi,
            'OpsiGudang' => $this->AmbilOpsiGudang(false),
        ]);
    }

    /**
     * D-396: ekspor kartu stok satu produk di satu lokasi untuk rentang tanggal yang sedang tampil. Tanpa produk atau
     * lokasi terpilih = 404 (tombol ekspor hanya ada setelah keduanya dipilih).
     */
    public function Ekspor(Request $permintaan, KartuStok $kartu, InfoProdukStok $infoProduk, TanggalBisnisOutlet $tanggalBisnis): SymfonyResponse
    {
        $uuidProduk = self::AmbilTeks($permintaan->query('produk'));
        $uuidGudang = self::AmbilTeks($permintaan->query('gudang'));
        abort_if($uuidProduk === null || $uuidGudang === null, 404);

        $produk = $infoProduk->AmbilDariUuid([$uuidProduk])[$uuidProduk] ?? null;
        abort_if($produk === null, 404);

        $gudang = $this->CariGudangBoleh($uuidGudang);
        $hariIni = $tanggalBisnis->Hitung($gudang->idOutlet);
        $dari = self::UraiTanggal($permintaan->query('dari')) ?? $hariIni->startOfMonth();
        $sampai = self::UraiTanggal($permintaan->query('sampai')) ?? $hariIni;

        if ($dari->greaterThan($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        $tabel = DataPermintaanTabel::Dari($permintaan->query(), [], '');

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $kartu->Ambil($produk->id, $gudang->id, $dari, $sampai, $t->halaman, $t->perHalaman)['Mutasi'],
            'Kartu Stok',
            'kartu-stok',
            [
                new KolomLaporan('Tanggal', JenisKolom::Tanggal), new KolomLaporan('Jenis', JenisKolom::Teks, 24),
                new KolomLaporan('Referensi', JenisKolom::Teks, 24), new KolomLaporan('Masuk', JenisKolom::Kuantitas, jumlahkan: true),
                new KolomLaporan('Keluar', JenisKolom::Kuantitas, jumlahkan: true), new KolomLaporan('HPP satuan', JenisKolom::Uang),
                new KolomLaporan('Total HPP', JenisKolom::Uang), new KolomLaporan('Saldo jumlah', JenisKolom::Kuantitas),
                new KolomLaporan('Saldo nilai', JenisKolom::Uang), new KolomLaporan('Batch', JenisKolom::Teks, 18),
                new KolomLaporan('Nomor seri', JenisKolom::Teks, 20), new KolomLaporan('Dicatat oleh', JenisKolom::Teks, 22),
            ],
            fn (array $b): array => [
                $b['TanggalBisnis'], $b['LabelJenisMutasi'], $b['NomorReferensi'] ?? '', $b['Masuk'], $b['Keluar'], $b['HppSatuan'],
                $b['TotalHpp'], $b['SaldoSetelah'], $b['NilaiSetelah'], $b['NomorBatch'] ?? '', $b['NomorSeri'] ?? '', $b['DicatatOleh'] ?? '',
            ],
            [
                ['Produk', $produk->nama.' ('.($produk->sku ?? 'tanpa SKU').')'],
                ['Lokasi stok', $gudang->nama.($gudang->namaOutlet === null ? '' : ' | '.$gudang->namaOutlet)],
                ['Periode', $this->LabelPeriode($dari, $sampai)],
            ],
        );
    }

    private static function AmbilTeks(mixed $nilai): ?string
    {
        return is_string($nilai) && $nilai !== '' ? $nilai : null;
    }

    private static function UraiTanggal(mixed $nilai): ?CarbonImmutable
    {
        if (! is_string($nilai) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $bagian) !== 1) {
            return null;
        }

        if (! checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $nilai) ?: null;
    }
}
