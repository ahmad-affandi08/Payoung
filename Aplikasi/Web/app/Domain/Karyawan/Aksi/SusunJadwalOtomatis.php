<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Data\DataJadwalMingguan;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Kueri\AturanKehadiranTenant;
use App\Domain\Karyawan\Kueri\CutiAktifKaryawan;
use App\Domain\Karyawan\Layanan\PenyusunJadwalOtomatis;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KebutuhanStaf;
use App\Domain\Karyawan\Model\KetersediaanKaryawan;
use App\Domain\Karyawan\Model\ShiftKerja;
use Carbon\CarbonImmutable;

/**
 * Susun jadwal otomatis satu outlet satu minggu sebagai draf (F-18, D-361, izin `karyawan.kelola`). Kebutuhan = kebutuhan
 * staf outlet bila sudah diatur, selain itu saran dari penjualan yang dikirim pemanggil. Hanya karyawan aktif
 * berpangkalan di outlet ini, hanya hari ini dan sesudahnya, dan hanya hari yang masih kosong bagi karyawan itu. Hasilnya
 * selalu draf: pengelola memeriksa lalu menerbitkan. Hari libur tetap karyawan dan libur minimal per minggu dipatuhi
 * (D-369). Penulisan lewat `SimpanJadwalMingguan::JalankanLonggar`, jadi semua
 * aturan bentrok tetap berlaku. Audit `jadwal-kerja.susun-otomatis`.
 */
final class SusunJadwalOtomatis
{
    public function __construct(
        private readonly SimpanJadwalMingguan $simpan,
        private readonly AturanKehadiranTenant $aturan,
        private readonly CutiAktifKaryawan $cuti,
        private readonly PencatatAudit $audit,
    ) {}

    /**
     * @param  list<array{HariKe: int, JamMulai: string, JamSelesai: string, Minimal: int}>  $kebutuhanSaran
     * @return array{Terisi: int, Dilewati: int, TidakTerpenuhi: int}
     */
    public function Jalankan(int $idOutlet, CarbonImmutable $senin, CarbonImmutable $hariIni, array $kebutuhanSaran, int $idPengguna): array
    {
        $kebutuhan = array_values(KebutuhanStaf::query()->where('IdOutlet', $idOutlet)->get()
            ->map(fn (KebutuhanStaf $b): array => ['HariKe' => $b->HariKe, 'JamMulai' => $b->JamMulai, 'JamSelesai' => $b->JamSelesai, 'Minimal' => $b->Minimal])
            ->all());
        $kebutuhan = $kebutuhan === [] ? $kebutuhanSaran : $kebutuhan;

        if ($kebutuhan === []) {
            throw new PelanggaranAturanBisnis('TanpaKebutuhan', 'Atur kebutuhan staf dulu, atau isi transaksi per staf per jam di Aturan kehadiran supaya saran dari penjualan bisa dipakai.', 'Umum');
        }

        $hari = [];

        for ($i = 0; $i < 7; $i++) {
            $hari[] = $senin->addDays($i)->toDateString();
        }

        $boleh = array_values(array_filter($hari, fn (string $t): bool => $t >= $hariIni->toDateString()));
        $karyawan = Karyawan::query()->where('IdOutlet', $idOutlet)->where('Status', StatusKaryawan::Aktif->value)->orderBy('Nama')->get();

        if ($karyawan->isEmpty() || $boleh === []) {
            return ['Terisi' => 0, 'Dilewati' => 0, 'TidakTerpenuhi' => 0];
        }

        $id = array_values(array_map('intval', $karyawan->pluck('Id')->all()));
        // Draf ikut dihitung: susun ulang tidak menimpa draf yang belum diterbitkan.
        $jadwal = JadwalKerja::query()->whereIn('IdKaryawan', $id)->whereBetween('Tanggal', [$hari[0], $hari[6]])->get()->groupBy('IdKaryawan');
        $cuti = $this->cuti->AmbilPerTanggal($hari[0], $hari[6], $id);
        $tidakBisa = KetersediaanKaryawan::query()->whereIn('IdKaryawan', $id)->get()->groupBy('IdKaryawan');
        $aturan = $this->aturan->Ambil();
        $masukan = [];

        foreach ($karyawan as $k) {
            $shift = [];

            foreach ($jadwal->get($k->Id) ?? [] as $j) {
                $shift[$j->Tanggal->toDateString()][] = ['JamMulai' => $j->JamMulai, 'JamSelesai' => $j->JamSelesai, 'DiOutlet' => $j->IdOutlet === $idOutlet];
            }

            $perHari = [];

            foreach ($tidakBisa->get($k->Id) ?? [] as $t) {
                $perHari[$t->HariKe][] = ['JamMulai' => $t->JamMulai, 'JamSelesai' => $t->JamSelesai];
            }

            $masukan[] = ['Uuid' => $k->Uuid, 'Nama' => $k->Nama, 'Shift' => $shift, 'Cuti' => array_keys($cuti[$k->Id] ?? []), 'TidakBisa' => $perHari, 'Libur' => $k->HariLibur ?? []];
        }

        $shiftKerja = array_values(ShiftKerja::query()->where('Aktif', true)->get()
            ->map(fn (ShiftKerja $s): array => ['Uuid' => $s->Uuid, 'JamMulai' => $s->JamMulai, 'JamSelesai' => $s->JamSelesai])
            ->all());
        $hasil = PenyusunJadwalOtomatis::Susun(
            $hari,
            $boleh,
            $kebutuhan,
            $shiftKerja,
            $masukan,
            $aturan['BatasJamMingguan'] === null ? null : $aturan['BatasJamMingguan'] * 60,
            $aturan['JedaIstirahatMinimalJam'] === null ? null : $aturan['JedaIstirahatMinimalJam'] * 60,
            $aturan['LiburMinimalPerMinggu'],
        );
        $simpan = $this->simpan->JalankanLonggar(new DataJadwalMingguan($idOutlet, $senin, $hasil['Sel'], $idPengguna, true));
        $this->audit->Catat('jadwal-kerja.susun-otomatis', null, nilaiBaru: ['IdOutlet' => $idOutlet, 'Senin' => $hari[0], 'Terisi' => $simpan['Berubah'], 'TidakTerpenuhi' => $hasil['TidakTerpenuhi']], idPengguna: $idPengguna);

        return ['Terisi' => $simpan['Berubah'], 'Dilewati' => $simpan['Dilewati'], 'TidakTerpenuhi' => $hasil['TidakTerpenuhi']];
    }
}
