<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola;

use App\Domain\Akuntansi\Kueri\RingkasanUangBulanIni;
use App\Domain\Karyawan\Kueri\AbsenSaya;
use App\Domain\Laporan\Kueri\DasborPemilik;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Kueri\SektorOutletTenant;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use App\Domain\Organisasi\Kueri\TurProdukPengguna;
use App\Domain\Penjualan\Kueri\RingkasanInvoice;
use App\Domain\Tenant\Layanan\PemeriksaFiturTenant;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda back-office. F-14a:
 * kartu "Uang bulan ini" (`UangBulanIni`, izin `laporan.keuangan.lihat`, D-394), dasbor pemilik (`Dasbor`, rentang lewat query `dari` & `sampai`, bawaan hari ini) hanya untuk pemegang izin `laporan.penjualan.lihat`, dibatasi outlet akses; pengguna tanpa
 * izin melihat beranda tanpa angka (`Dasbor` = null). Wizard panduan awal ada di `PanduanAwalKontroler`. Hal yang perlu
 * ditindaklanjuti tidak diulang di Beranda: semuanya ada di Kotak Tindakan (`TindakanKontroler`, D-247).
 */
final class BerandaKelolaKontroler extends DasarKelolaKontroler
{
    public function Beranda(Request $permintaan, AksesPengguna $akses, DasborPemilik $dasbor, TanggalBisnisOutlet $tanggal, TurProdukPengguna $tur, RingkasanInvoice $penagihan, SektorOutletTenant $sektor, AbsenSaya $absen, PemeriksaFiturTenant $fitur, RingkasanUangBulanIni $uangBulanIni): Response|RedirectResponse
    {
        $idTenant = $this->IdTenant();
        $idPengguna = $this->Pelaku()->Id;
        $hakAkses = $akses->Ambil($idTenant, $idPengguna);

        // D-180: staf yang akunnya hanya untuk absen (tanpa izin back-office apa pun) langsung ke halaman Absen.
        if ($hakAkses !== null && ! $hakAkses['Pemilik'] && $hakAkses['Izin'] === [] && $absen->CekTersedia($idPengguna)) {
            return redirect()->route('kelola.absen');
        }

        return Inertia::render('Kelola/Beranda', [
            // PLT-12: tur yang sudah dilihat pengguna ini (Beranda menawarkan tur keliling dashboard sekali).
            'TurDilihat' => $tur->KodeSudahDilihat($idPengguna),
            // F-21: usaha yang menagih lewat invoice melihat ringkasan penagihannya di Beranda (null bila belum pernah ada invoice).
            'Penagihan' => $akses->CekIzin($idTenant, $idPengguna, IzinTenant::InvoiceKelola)
                ? $penagihan->Ambil($tanggal->Hitung(null), $this->IdOutletBoleh())
                : null,
            // D-394: uang masuk, keluar, dan selisih bulan ini dari laporan Pemasukan & Pengeluaran (null bila tanpa izin,
            // tanpa paket Laporan lengkap, atau belum punya akun kas & bank).
            'UangBulanIni' => $akses->CekIzin($idTenant, $idPengguna, IzinTenant::LaporanKeuanganLihat) && $fitur->CekAktif($idTenant, 'laporan.lengkap')
                ? $uangBulanIni->Ambil($tanggal->Hitung(null), $this->IdOutletBoleh())
                : null,
            // D-167: usaha Perusahaan tidak punya penjualan kasir; Beranda-nya menampilkan penagihan, bukan omzet kasir kosong.
            'Dasbor' => $akses->CekIzin($idTenant, $idPengguna, IzinTenant::LaporanPenjualanLihat) && ! $sektor->CekHanyaPerusahaan()
                ? $dasbor->Ambil(
                    $tanggal->Hitung(null),
                    $this->IdOutletBoleh(),
                    $akses->CekIzin($idTenant, $idPengguna, IzinTenant::PersediaanLihat),
                    $this->UraiTanggal($permintaan->query('dari')),
                    $this->UraiTanggal($permintaan->query('sampai')),
                    $akses->CekIzin($idTenant, $idPengguna, IzinTenant::KaryawanLihat) && $fitur->CekAktif($idTenant, 'karyawan.komisi'),
                    $fitur->CekAktif($idTenant, 'keamanan.anti-fraud'),
                )
                : null,
        ]);
    }

    /** Tanggal `TTTT-BB-HH` dari query; apa pun yang bukan tanggal sah dianggap tidak diisi (bawaan: hari ini). */
    private function UraiTanggal(mixed $nilai): ?CarbonImmutable
    {
        if (! is_string($nilai) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
            return null;
        }

        try {
            $tanggal = CarbonImmutable::parse($nilai)->startOfDay();
        } catch (InvalidFormatException) {
            return null; // tanggal mustahil, misal 2026-13-45
        }

        // Tanggal yang "meluber" (2026-02-31) tidak sama dengan masukan.
        return $tanggal->toDateString() === $nilai ? $tanggal : null;
    }
}
