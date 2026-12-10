<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Akuntansi;

use App\Domain\Akuntansi\Aksi\HapusAkun;
use App\Domain\Akuntansi\Aksi\TambahAkun;
use App\Domain\Akuntansi\Aksi\UbahAkun;
use App\Domain\Akuntansi\Aksi\UbahStatusAkun;
use App\Domain\Akuntansi\Kueri\DaftarBaganAkun;
use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Http\Permintaan\Kelola\Akuntansi\SimpanAkunPermintaan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Bagan akun (F-13a, FIN-01): lihat `laporan.keuangan.lihat`, ubah `akuntansi.kelola`. Akun dicari lewat Uuid di
 * tenant aktif (akun tenant lain = 404).
 */
final class BaganAkunKontroler extends DasarAkuntansiKontroler
{
    public function Daftar(DaftarBaganAkun $daftar): Response
    {
        return Inertia::render('Kelola/Akuntansi/Akun/Daftar', [...$daftar->Ambil(), 'Izin' => ['Kelola' => $this->CekIzinKelola()]]);
    }

    /**
     * D-396: ekspor bagan akun sebagai daftar rata (urutan pohon, kolom Induk). Tabel layar bermode lokal, jadi cari,
     * saring Tipe, dan "hanya yang aktif" dari alamatnya diterapkan di sini.
     */
    public function Ekspor(Request $permintaan, DaftarBaganAkun $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), [], '', ['Jenis', 'Aktif']);
        $jenis = $tabel->AmbilDaftar('Jenis');
        $hanyaAktif = $tabel->AmbilBoolean('Aktif') === true;
        $kata = mb_strtolower($tabel->cari);

        $ambil = static function () use ($daftar, $jenis, $hanyaAktif, $kata): array {
            $baris = array_values(array_filter($daftar->Ambil()['Akun'], static fn (array $a): bool => ($jenis === [] || in_array($a['Jenis'], $jenis, true))
                && (! $hanyaAktif || $a['Aktif'])
                && ($kata === '' || str_contains(mb_strtolower($a['Kode'].' '.$a['Nama']), $kata))));

            return ['Data' => $baris, 'Meta' => ['JumlahHalaman' => 1]];
        };

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $ambil(),
            'Bagan Akun',
            'bagan-akun',
            [
                new KolomLaporan('Kode', JenisKolom::Teks, 14), new KolomLaporan('Nama akun', JenisKolom::Teks, 36),
                new KolomLaporan('Tipe', JenisKolom::Teks, 16), new KolomLaporan('Saldo normal', JenisKolom::Teks, 14),
                new KolomLaporan('Induk', JenisKolom::Teks, 14), new KolomLaporan('Kas/bank', JenisKolom::Teks, 10),
                new KolomLaporan('Kontra', JenisKolom::Teks, 10), new KolomLaporan('Dipakai untuk', JenisKolom::Teks, 36),
                new KolomLaporan('Status', JenisKolom::Teks, 12),
            ],
            fn (array $b): array => [
                $b['Kode'], $b['Nama'], $b['LabelJenis'], $b['SaldoNormal'], $b['KodeInduk'] ?? '', $b['KasBank'] ? 'Ya' : '',
                $b['Kontra'] ? 'Ya' : '', implode(', ', $b['PeranDipetakan']), $b['Aktif'] ? 'Aktif' : 'Nonaktif',
            ],
        );
    }

    public function Simpan(SimpanAkunPermintaan $permintaan, TambahAkun $tambah): RedirectResponse
    {
        $akun = $tambah->Jalankan($permintaan->AmbilData());

        return to_route('kelola.akuntansi.akun.daftar')->with('Kilat', "Akun {$akun->Kode} {$akun->Nama} ditambahkan.");
    }

    public function Perbarui(string $akun, SimpanAkunPermintaan $permintaan, UbahAkun $ubah): RedirectResponse
    {
        $hasil = $ubah->Jalankan($this->Cari($akun), $permintaan->AmbilData());

        return to_route('kelola.akuntansi.akun.daftar')->with('Kilat', "Akun {$hasil->Kode} {$hasil->Nama} disimpan.");
    }

    public function UbahStatus(string $akun, Request $permintaan, UbahStatusAkun $ubah): RedirectResponse
    {
        $permintaan->validate(['Aktif' => ['required', 'boolean']]);
        $hasil = $ubah->Jalankan($this->Cari($akun), $permintaan->boolean('Aktif'));

        return to_route('kelola.akuntansi.akun.daftar')->with('Kilat', $hasil->Aktif ? "Akun {$hasil->Kode} diaktifkan." : "Akun {$hasil->Kode} dinonaktifkan.");
    }

    public function Hapus(string $akun, HapusAkun $hapus): RedirectResponse
    {
        $satu = $this->Cari($akun);
        $hapus->Jalankan($satu);

        return to_route('kelola.akuntansi.akun.daftar')->with('Kilat', "Akun {$satu->Kode} {$satu->Nama} dihapus.");
    }

    private function Cari(string $uuid): Akun
    {
        return Akun::query()->where('Uuid', $uuid)->firstOrFail();
    }
}
