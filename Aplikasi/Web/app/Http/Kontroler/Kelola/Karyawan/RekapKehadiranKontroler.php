<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Karyawan\Kueri\RekapKehadiranKaryawan;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Rekap kehadiran per karyawan dibandingkan jadwal (F-18, EMP-03, `/kelola/karyawan/rekap-kehadiran`). Izin
 * `karyawan.lihat`, pengguna terbatas outlet hanya melihat karyawan outletnya. Rincian per absen ada di halaman Absensi.
 */
final class RekapKehadiranKontroler extends DasarKelolaKontroler
{
    /** Batas rentang supaya hitungannya tetap ringan. */
    private const MAKS_HARI = 93;

    public function Tampil(Request $permintaan, RekapKehadiranKaryawan $rekap, PetaUuidOutlet $outlet): Response
    {
        [$dari, $sampai, $uuidOutlet] = $this->BacaPeriode($permintaan);

        return Inertia::render('Kelola/Karyawan/RekapKehadiran', [
            'Dari' => $dari,
            'Sampai' => $sampai,
            'UuidOutlet' => $uuidOutlet,
            'Baris' => $this->AmbilBaris($rekap, $outlet, $dari, $sampai, $uuidOutlet),
            'OpsiOutlet' => array_map(fn (array $o): array => ['Uuid' => $o['Uuid'], 'Nama' => $o['Nama']], $outlet->AmbilRingkas($this->IdOutletBoleh())),
        ]);
    }

    public function Ekspor(Request $permintaan, RekapKehadiranKaryawan $rekap, PetaUuidOutlet $outlet): SymfonyResponse
    {
        [$dari, $sampai, $uuidOutlet] = $this->BacaPeriode($permintaan);
        $baris = $this->AmbilBaris($rekap, $outlet, $dari, $sampai, $uuidOutlet);
        $namaOutlet = $uuidOutlet === null ? '' : $this->CariOutlet($uuidOutlet)->Nama;
        $kolom = [
            new KolomLaporan('Karyawan', JenisKolom::Teks, 26), new KolomLaporan('Outlet', JenisKolom::Teks, 22),
            new KolomLaporan('Hari berjadwal', JenisKolom::Bilangan, jumlahkan: true), new KolomLaporan('Hari hadir', JenisKolom::Bilangan, jumlahkan: true),
            new KolomLaporan('Kali terlambat', JenisKolom::Bilangan, jumlahkan: true), new KolomLaporan('Menit terlambat', JenisKolom::Bilangan, jumlahkan: true),
            new KolomLaporan('Tidak masuk (hari)', JenisKolom::Bilangan, jumlahkan: true), new KolomLaporan('Cuti & izin (hari)', JenisKolom::Bilangan, jumlahkan: true),
            new KolomLaporan('Jam kerja (menit)', JenisKolom::Bilangan, jumlahkan: true), new KolomLaporan('Lembur (menit)', JenisKolom::Bilangan, jumlahkan: true),
            new KolomLaporan('Absen di luar jadwal', JenisKolom::Bilangan, jumlahkan: true), new KolomLaporan('Perlu dicek', JenisKolom::Bilangan, jumlahkan: true),
        ];
        $isi = array_map(fn (array $b): array => [
            $b['Nama'], $b['NamaOutlet'] ?? '', $b['HariBerjadwal'], $b['HariHadir'], $b['KaliTerlambat'], $b['TerlambatMenit'],
            $b['HariTidakMasuk'], $b['HariCuti'], $b['JamKerjaMenit'], $b['LemburMenit'], $b['DiluarJadwal'], $b['PerluDicek'],
        ], $baris);

        return $this->SajikanLaporan(
            $permintaan,
            'Rekap Kehadiran Karyawan',
            'rekap-kehadiran-karyawan',
            $kolom,
            $isi,
            [['Periode', $this->LabelPeriode(CarbonImmutable::parse($dari), CarbonImmutable::parse($sampai))], ['Outlet', $namaOutlet === '' ? 'Semua outlet' : $namaOutlet]],
            null,
            $this->LabelCakupan($namaOutlet),
        );
    }

    /**
     * @return array{string, string, ?string} dari, sampai, uuid outlet
     */
    private function BacaPeriode(Request $permintaan): array
    {
        $hariIni = $this->HariIni();
        $valid = $permintaan->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
            'outlet' => ['nullable', 'string', 'ulid'],
        ], [], ['dari' => 'tanggal mulai', 'sampai' => 'tanggal selesai']);
        $dari = $valid['dari'] ?? $hariIni->startOfMonth()->toDateString();
        $sampai = $valid['sampai'] ?? $hariIni->toDateString();

        if ($sampai < $dari) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        if (CarbonImmutable::parse($dari)->diffInDays(CarbonImmutable::parse($sampai)) >= self::MAKS_HARI) {
            $dari = CarbonImmutable::parse($sampai)->subDays(self::MAKS_HARI - 1)->toDateString();
        }

        $uuidOutlet = is_string($valid['outlet'] ?? null) && $valid['outlet'] !== '' ? $valid['outlet'] : null;

        if ($uuidOutlet !== null) {
            $this->CariOutlet($uuidOutlet);
        }

        return [$dari, $sampai, $uuidOutlet];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function AmbilBaris(RekapKehadiranKaryawan $rekap, PetaUuidOutlet $outlet, string $dari, string $sampai, ?string $uuidOutlet): array
    {
        $idPilih = $uuidOutlet === null ? null : array_values($outlet->AmbilIdDariUuid([$uuidOutlet]));

        return $rekap->Ambil($dari, $sampai, $this->HariIni(), $this->IdOutletBoleh(), $idPilih);
    }

    private function HariIni(): CarbonImmutable
    {
        return app(TanggalBisnisOutlet::class)->Hitung(null);
    }
}
