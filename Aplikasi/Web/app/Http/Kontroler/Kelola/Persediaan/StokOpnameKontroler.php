<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Persediaan;

use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Katalog\Kueri\PohonKategori;
use App\Domain\Persediaan\Aksi\AjukanTinjauanStokOpname;
use App\Domain\Persediaan\Aksi\BatalkanStokOpname;
use App\Domain\Persediaan\Aksi\KembalikanStokOpname;
use App\Domain\Persediaan\Aksi\MulaiStokOpname;
use App\Domain\Persediaan\Aksi\SetujuiStokOpname;
use App\Domain\Persediaan\Aksi\SimpanHitungStokOpname;
use App\Domain\Persediaan\Enum\StatusStokOpname;
use App\Domain\Persediaan\Kueri\DaftarRakGudang;
use App\Domain\Persediaan\Kueri\DaftarStokOpname;
use App\Domain\Persediaan\Kueri\DetailStokOpname;
use App\Domain\Persediaan\Model\StokOpname;
use App\Http\Permintaan\Kelola\Persediaan\AlasanDokumenPersediaanPermintaan;
use App\Http\Permintaan\Kelola\Persediaan\MulaiStokOpnamePermintaan;
use App\Http\Permintaan\Kelola\Persediaan\SimpanHitungStokOpnamePermintaan;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Halaman & aksi stok opname F-05b (routes/PersediaanDokumen.php): daftar + mulai, detail/lembar hitung (simpan
 * berkali-kali, pindai barcode lewat isian), ajukan tinjauan, kembalikan ke hitung ulang, setujui, batal. Opname di
 * lokasi di luar outlet pelaku = 404. Hitung buta: jumlah sistem tidak dikirim selama opname berlangsung
 * (`DetailStokOpname`). Izin: lihat `persediaan.lihat`; mulai/hitung/ajukan/batal `persediaan.kelola`;
 * kembalikan/setujui `persediaan.penyesuaian.setujui`.
 */
final class StokOpnameKontroler extends DasarDokumenPersediaanKontroler
{
    private const ALAMAT = 'kelola.persediaan.opname.detail';

    public function Daftar(Request $permintaan, DaftarStokOpname $daftar, PohonKategori $kategori, DaftarRakGudang $rak): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarStokOpname::KOLOM_URUT, DaftarStokOpname::URUT_BAWAAN, DaftarStokOpname::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Persediaan/Opname/Daftar', 'Opname', fn (): array => $daftar->AmbilTabel($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiGudang' => $this->AmbilOpsiGudangDokumen(hanyaAktif: false),
            'OpsiKategori' => array_map(fn (array $k): array => ['Uuid' => $k['Uuid'], 'Nama' => $k['Nama'], 'Jalur' => $k['Jalur']], $kategori->AmbilOpsi()),
            'OpsiRak' => $rak->AmbilOpsiAktif($this->IdOutletBoleh()),
            'OpsiStatus' => array_map(fn (StatusStokOpname $s): array => ['Nilai' => $s->value, 'Label' => $s->AmbilLabel()], StatusStokOpname::cases()),
            'Izin' => $this->AmbilIzinDokumen(),
        ]);
    }

    /** D-396: ekspor daftar stok opname sesuai cari, saringan, dan urutan yang aktif di layar. */
    public function Ekspor(Request $permintaan, DaftarStokOpname $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarStokOpname::KOLOM_URUT, DaftarStokOpname::URUT_BAWAAN, DaftarStokOpname::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->AmbilTabel($t, $this->IdOutletBoleh()),
            'Daftar Stok Opname',
            'stok-opname',
            [
                new KolomLaporan('Nomor', JenisKolom::Teks, 22),
                new KolomLaporan('Tanggal mulai', JenisKolom::Tanggal),
                new KolomLaporan('Lokasi stok', JenisKolom::Teks, 24),
                new KolomLaporan('Outlet', JenisKolom::Teks, 22),
                new KolomLaporan('Cakupan', JenisKolom::Teks, 24),
                new KolomLaporan('Hitung buta', JenisKolom::Teks, 12),
                new KolomLaporan('Status', JenisKolom::Teks, 16),
                new KolomLaporan('Jumlah baris', JenisKolom::Bilangan),
                new KolomLaporan('Sudah dihitung', JenisKolom::Bilangan),
                new KolomLaporan('Nilai lebih', JenisKolom::Uang),
                new KolomLaporan('Nilai kurang', JenisKolom::Uang),
            ],
            fn (array $b): array => [$b['Nomor'], $b['TanggalSnapshot'], $b['NamaGudang'], $b['NamaOutlet'] ?? '', $b['NamaRak'] !== null ? 'Rak '.$b['NamaRak'] : ($b['NamaKategori'] !== null ? 'Kategori '.$b['NamaKategori'] : 'Seluruh produk'), $b['HitungButa'] ? 'Ya' : 'Tidak', $b['LabelStatus'], $b['JumlahBaris'], $b['JumlahDihitung'], $b['TotalNilaiLebih'], $b['TotalNilaiKurang']],
        );
    }

    public function Mulai(MulaiStokOpnamePermintaan $permintaan, MulaiStokOpname $mulai): RedirectResponse
    {
        $gudang = $this->CariGudangBoleh((string) $permintaan->validated('UuidGudang'));
        $kategori = $permintaan->validated('UuidKategori');
        $opname = $mulai->Jalankan(
            $gudang->id,
            is_string($kategori) ? $kategori : null,
            $permintaan->boolean('HitungButa'),
            is_string($permintaan->validated('Catatan')) ? (string) $permintaan->validated('Catatan') : null,
            $this->Pelaku()->Id,
            is_string($permintaan->validated('Uuid')) ? (string) $permintaan->validated('Uuid') : null,
            is_string($permintaan->validated('UuidRak')) ? (string) $permintaan->validated('UuidRak') : null,
        );

        return redirect()->route(self::ALAMAT, ['stokOpname' => $opname->Uuid])
            ->with('Kilat', "Stok opname {$opname->Nomor} dimulai. Transaksi tetap berjalan. Selisih dihitung dari saldo saat ini.");
    }

    public function Detail(string $stokOpname, DetailStokOpname $detail): Response
    {
        $o = $this->CariOpname($stokOpname);
        $izin = $this->AmbilIzinDokumen();

        return Inertia::render('Kelola/Persediaan/Opname/Detail', [
            ...$detail->Ambil($o),
            'Tindakan' => [
                'Hitung' => $izin['Kelola'] && $o->Status === StatusStokOpname::Berlangsung,
                'Ajukan' => $izin['Kelola'] && $o->Status === StatusStokOpname::Berlangsung,
                'Kembalikan' => $izin['Setujui'] && $o->Status === StatusStokOpname::Ditinjau,
                'Setujui' => $izin['Setujui'] && $o->Status === StatusStokOpname::Ditinjau,
                'Batalkan' => $izin['Kelola'] && $o->Status->CekAktif(),
            ],
            'Izin' => $izin,
        ]);
    }

    public function SimpanHitung(SimpanHitungStokOpnamePermintaan $permintaan, string $stokOpname, SimpanHitungStokOpname $simpan): RedirectResponse
    {
        $o = $simpan->Jalankan($this->CariOpname($stokOpname), $permintaan->AmbilHitung(), $this->Pelaku()->Id);

        return redirect()->route(self::ALAMAT, ['stokOpname' => $o->Uuid])->with('Kilat', "Lembar hitung disimpan ({$o->JumlahDihitung} dari {$o->JumlahBaris} baris sudah dihitung).");
    }

    public function Ajukan(string $stokOpname, AjukanTinjauanStokOpname $ajukan): RedirectResponse
    {
        $o = $ajukan->Jalankan($this->CariOpname($stokOpname), $this->Pelaku()->Id);

        return redirect()->route(self::ALAMAT, ['stokOpname' => $o->Uuid])->with('Kilat', 'Hitung selesai. Opname menunggu tinjauan dan persetujuan.');
    }

    public function Kembalikan(AlasanDokumenPersediaanPermintaan $permintaan, string $stokOpname, KembalikanStokOpname $kembalikan): RedirectResponse
    {
        $o = $kembalikan->Jalankan($this->CariOpname($stokOpname), $permintaan->AmbilAlasan(), $this->Pelaku()->Id);

        return redirect()->route(self::ALAMAT, ['stokOpname' => $o->Uuid])->with('Kilat', 'Opname dikembalikan untuk dihitung ulang.');
    }

    public function Setujui(string $stokOpname, SetujuiStokOpname $setujui): RedirectResponse
    {
        $o = $setujui->Jalankan($this->CariOpname($stokOpname), $this->Pelaku()->Id);

        return redirect()->route(self::ALAMAT, ['stokOpname' => $o->Uuid])->with('Kilat', "Stok opname {$o->Nomor} disetujui. Stok dan jurnal selisih sudah dicatat.");
    }

    public function Batalkan(AlasanDokumenPersediaanPermintaan $permintaan, string $stokOpname, BatalkanStokOpname $batalkan): RedirectResponse
    {
        $o = $batalkan->Jalankan($this->CariOpname($stokOpname), $permintaan->AmbilAlasan(), $this->Pelaku()->Id);

        return redirect()->route(self::ALAMAT, ['stokOpname' => $o->Uuid])->with('Kilat', 'Stok opname dibatalkan. Stok tidak berubah.');
    }

    private function CariOpname(string $uuid): StokOpname
    {
        $o = StokOpname::query()->where('Uuid', $uuid)->firstOrFail();
        abort_unless($this->CekBolehOutlet($o->IdOutlet), 404);

        return $o;
    }
}
