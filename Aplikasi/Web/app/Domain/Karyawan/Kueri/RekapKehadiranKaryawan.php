<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use Carbon\CarbonImmutable;

/**
 * Rekap kehadiran per karyawan untuk satu rentang tanggal bisnis, dibandingkan dengan jadwal terbit (F-18, EMP-03).
 * Angka jadwal, terlambat, lembur, dan tidak masuk memakai `RekapKehadiranPeriode` yang sama dengan rekap gaji, jadi
 * tidak pernah berbeda dari yang dipotong di gaji. Hari ini tidak dihitung sebagai tidak masuk karena shift belum selesai.
 * Hanya karyawan yang ikut absensi dan punya jadwal, absensi, atau cuti pada rentang itu yang ditampilkan.
 */
final class RekapKehadiranKaryawan
{
    public function __construct(
        private readonly RekapKehadiranPeriode $rekap,
        private readonly CutiAktifKaryawan $cuti,
        private readonly PetaUuidOutlet $outlet,
    ) {}

    /**
     * @param  list<int>|null  $idOutletBoleh  null = semua outlet
     * @param  list<int>|null  $idOutletPilih  null = tanpa saringan outlet
     * @return list<array{Uuid: string, Nama: string, Jabatan: ?string, NamaOutlet: ?string, HariBerjadwal: int, HariHadir: int, KaliTerlambat: int, TerlambatMenit: int, HariTidakMasuk: int, HariCuti: int, JamKerjaMenit: int, LemburMenit: int, DiluarJadwal: int, PerluDicek: int}>
     */
    public function Ambil(string $dari, string $sampai, CarbonImmutable $hariIni, ?array $idOutletBoleh, ?array $idOutletPilih = null): array
    {
        $karyawan = Karyawan::query()->where('IkutAbsensi', true)
            ->when($idOutletBoleh !== null, fn ($k) => $k->whereIn('IdOutlet', $idOutletBoleh ?? []))
            ->when($idOutletPilih !== null, fn ($k) => $k->whereIn('IdOutlet', $idOutletPilih ?? []))
            ->orderBy('Nama')->get();

        if ($karyawan->isEmpty()) {
            return [];
        }

        $ids = array_values($karyawan->pluck('Id')->map(fn ($i): int => (int) $i)->all());
        $nilai = $this->rekap->Hitung($dari, $sampai, $hariIni);
        $cuti = $this->cuti->AmbilPerTanggal($dari, $sampai, $ids);
        $hari = [];
        $menit = $diluarJadwal = $perluDicek = array_fill_keys($ids, 0);

        foreach (Absensi::query()->whereBetween('TanggalBisnis', [$dari, $sampai])->whereIn('IdKaryawan', $ids)->get() as $a) {
            $hari[$a->IdKaryawan][$a->TanggalBisnis->toDateString()] = true;
            $diluarJadwal[$a->IdKaryawan] += $a->DiluarJadwal ? 1 : 0;
            $perluDicek[$a->IdKaryawan] += $a->PerluDicek ? 1 : 0;

            if ($a->KeluarPada !== null && $a->KeluarPada > $a->MasukPada) {
                $menit[$a->IdKaryawan] += intdiv($a->KeluarPada->getTimestamp() - $a->MasukPada->getTimestamp(), 60);
            }
        }

        $namaOutlet = [];

        foreach ($this->outlet->AmbilRingkas($idOutletBoleh) as $o) {
            $namaOutlet[$o['Id']] = $o['Nama'];
        }

        $hasil = [];

        foreach ($karyawan as $k) {
            $n = $nilai[$k->Id] ?? ['TerlambatMenit' => 0, 'LemburMenit' => 0, 'HariTidakMasuk' => 0, 'HariBerjadwal' => 0, 'KaliTerlambat' => 0];
            $hariHadir = count($hari[$k->Id] ?? []);
            $hariCuti = count($cuti[$k->Id] ?? []);

            if ($n['HariBerjadwal'] === 0 && $hariHadir === 0 && $hariCuti === 0) {
                continue;
            }

            $hasil[] = [
                'Uuid' => $k->Uuid,
                'Nama' => $k->Nama,
                'Jabatan' => $k->Jabatan,
                'NamaOutlet' => $namaOutlet[$k->IdOutlet] ?? null,
                'HariBerjadwal' => $n['HariBerjadwal'],
                'HariHadir' => $hariHadir,
                'KaliTerlambat' => $n['KaliTerlambat'],
                'TerlambatMenit' => $n['TerlambatMenit'],
                'HariTidakMasuk' => $n['HariTidakMasuk'],
                'HariCuti' => $hariCuti,
                'JamKerjaMenit' => $menit[$k->Id],
                'LemburMenit' => $n['LemburMenit'],
                'DiluarJadwal' => $diluarJadwal[$k->Id],
                'PerluDicek' => $perluDicek[$k->Id],
            ];
        }

        return $hasil;
    }
}
