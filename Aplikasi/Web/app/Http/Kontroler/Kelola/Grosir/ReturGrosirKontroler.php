<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Grosir;

use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Bersama\Dokumen\Enum\StatusDokumenTerposting;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Penjualan\Aksi\BatalkanReturGrosir;
use App\Domain\Penjualan\Aksi\BuatReturGrosir;
use App\Domain\Penjualan\Enum\KondisiBarangRetur;
use App\Domain\Penjualan\Kueri\DaftarDokumenGrosir;
use App\Domain\Penjualan\Kueri\DetailGrosir;
use App\Domain\Penjualan\Kueri\DokumenCetakGrosir;
use App\Domain\Penjualan\Kueri\DokumenHuluGrosir;
use App\Domain\Penjualan\Model\ReturGrosir;
use App\Domain\Penjualan\Model\SuratJalan;
use App\Domain\Tenant\Kueri\ProfilTenant;
use App\Http\Permintaan\Kelola\Grosir\AlasanGrosirPermintaan;
use App\Http\Permintaan\Kelola\Grosir\BuatReturGrosirPermintaan;
use App\Http\Respons\HalamanPilihDokumen;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Retur grosir & nota kredit (F-12, §9.7, BR-12.7, `/kelola/grosir/retur`): daftar, form retur atas satu surat jalan,
 * detail, dan pembatalan. Returnya dibuat dari surat jalannya, karena yang dikembalikan selalu barang dari satu
 * penyerahan tertentu — itulah dokumen yang punya harga, HPP, dan tarif pajak untuk dibalik.
 */
final class ReturGrosirKontroler extends DasarGrosirKontroler
{
    public function Daftar(Request $permintaan, DaftarDokumenGrosir $daftar): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarDokumenGrosir::KOLOM_URUT, DaftarDokumenGrosir::URUT_BAWAAN, DaftarDokumenGrosir::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Grosir/Retur/Daftar', 'Retur', fn (): array => $daftar->Retur($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiStatus' => self::Opsi(StatusDokumenTerposting::class),
            'Izin' => $this->AmbilIzinGrosir(),
        ]);
    }

    /** D-396: ekspor daftar retur grosir sesuai saringan & cari yang aktif (maks. batas ekspor laporan). */
    public function Ekspor(Request $permintaan, DaftarDokumenGrosir $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarDokumenGrosir::KOLOM_URUT, DaftarDokumenGrosir::URUT_BAWAAN, DaftarDokumenGrosir::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->Retur($t, $this->IdOutletBoleh()),
            'Daftar Retur Grosir',
            'retur-grosir',
            [
                new KolomLaporan('Nomor retur', JenisKolom::Teks, 22), new KolomLaporan('Tanggal retur', JenisKolom::Tanggal),
                new KolomLaporan('Pelanggan', JenisKolom::Teks, 28), new KolomLaporan('Nomor surat jalan', JenisKolom::Teks, 22),
                new KolomLaporan('Nota kredit', JenisKolom::Teks, 22), new KolomLaporan('Nomor faktur', JenisKolom::Teks, 22),
                new KolomLaporan('Outlet', JenisKolom::Teks, 12), new KolomLaporan('Status', JenisKolom::Teks, 16),
                new KolomLaporan('Perlu ditinjau', JenisKolom::Teks, 14), new KolomLaporan('Alasan', JenisKolom::Teks, 36),
                new KolomLaporan('Total', JenisKolom::Uang, jumlahkan: true),
            ],
            fn (array $b): array => [$b['Nomor'], $b['Tanggal'], $b['NamaPelanggan'], $b['NomorSuratJalan'] ?? '', $b['MengurangiPiutang'] ? 'Mengurangi piutang' : 'Belum difakturkan', $b['NomorFaktur'] ?? '', $b['KodeOutlet'], $b['LabelStatus'], $b['PerluTinjauan'] ? 'Ya' : 'Tidak', $b['Alasan'] ?? '', $b['Total']],
        );
    }

    /** D-288: dibuka dari menu tanpa surat jalan asal, pilih dari surat jalan yang masih punya barang untuk diretur. */
    public function Pilih(DokumenHuluGrosir $hulu): Response
    {
        return HalamanPilihDokumen::Kirim([
            'Judul' => 'Retur grosir',
            'Petunjuk' => 'Pilih surat jalan yang barangnya dikembalikan pembeli. Barisnya terisi dari barang yang masih bisa diretur.',
            'JudulDaftar' => 'Surat jalan yang bisa diretur',
            'LabelCari' => 'Cari surat jalan',
            'LabelAksi' => 'Buat retur',
            'Kosong' => 'Belum ada surat jalan yang barangnya bisa diretur.',
        ], $hulu->SuratJalanUntukRetur($this->IdOutletBoleh()), 'kelola.grosir.retur.buat', 'suratJalan');
    }

    /** Form retur atas satu surat jalan; sisa yang masih bisa diretur per baris datang dari server. */
    public function Buat(string $suratJalan, DetailGrosir $detail, DaftarAkunPilihan $akun): Response|RedirectResponse
    {
        $dokumen = $this->CariDokumen(SuratJalan::class, $suratJalan);

        if ($dokumen->Status !== StatusDokumenTerposting::Diposting) {
            return to_route('kelola.grosir.surat-jalan.detail', ['suratJalan' => $dokumen->Uuid])
                ->withErrors(['Umum' => 'Surat jalan yang sudah dibatalkan tidak punya penyerahan untuk diretur.']);
        }

        return Inertia::render('Kelola/Grosir/Retur/Buat', [
            ...$detail->SuratJalan($dokumen),
            'OpsiKondisi' => self::Opsi(KondisiBarangRetur::class),
            'OpsiAkunRefund' => array_map(fn (array $a): array => ['Uuid' => $a['Uuid'], 'Kode' => $a['Kode'], 'Nama' => $a['Nama']], $akun->AmbilKasBank()),
            'HariIni' => $this->HariIni(),
            'Izin' => $this->AmbilIzinGrosir(),
        ]);
    }

    public function Simpan(BuatReturGrosirPermintaan $permintaan, BuatReturGrosir $buat): RedirectResponse
    {
        // Batas outlet tetap ditegakkan: surat jalan di luar akses pelaku = 404 sebelum aksinya jalan.
        $this->CariDokumen(SuratJalan::class, (string) $permintaan->validated('UuidSuratJalan'));
        $retur = $buat->Jalankan($permintaan->AmbilData(), $this->Pelaku()->Id);

        return to_route('kelola.grosir.retur.detail', ['retur' => $retur->Uuid])
            ->with('Kilat', "Retur {$retur->Nomor} dicatat: stok kembali dan pengakuan penjualannya dibalik.");
    }

    public function Detail(string $retur, DetailGrosir $detail): Response
    {
        $dokumen = $this->CariDokumen(ReturGrosir::class, $retur);
        $izin = $this->AmbilIzinGrosir();

        return Inertia::render('Kelola/Grosir/Retur/Detail', [
            ...$detail->Retur($dokumen),
            'Izin' => $izin,
            'Tindakan' => ['Batalkan' => $izin['Kelola'] && $dokumen->Status === StatusDokumenTerposting::Diposting],
        ]);
    }

    /** Cetak A4 nota kredit untuk pembeli. */
    public function Cetak(string $retur, DokumenCetakGrosir $cetak, ProfilTenant $profil): Response
    {
        return Inertia::render('Kelola/Grosir/Retur/Cetak', [
            ...$cetak->Retur($this->CariDokumen(ReturGrosir::class, $retur)),
            'Usaha' => $this->Usaha($profil),
        ]);
    }

    public function Batalkan(AlasanGrosirPermintaan $permintaan, string $retur, BatalkanReturGrosir $batalkan): RedirectResponse
    {
        $dokumen = $this->CariDokumen(ReturGrosir::class, $retur);
        $hasil = $batalkan->Jalankan($dokumen->Uuid, $permintaan->AmbilAlasan(), $this->Pelaku()->Id);

        return to_route('kelola.grosir.retur.detail', ['retur' => $hasil->Uuid])
            ->with('Kilat', "{$hasil->Nomor} dibatalkan: barang keluar kembali dan nota kreditnya dicabut.");
    }
}
