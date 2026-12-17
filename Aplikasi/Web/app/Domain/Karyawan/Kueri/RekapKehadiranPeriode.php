<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Layanan\PemilihShiftAbsensi;
use App\Domain\Karyawan\Layanan\PenilaiKehadiran;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\ZonaWaktuOutlet;
use Carbon\CarbonImmutable;

/**
 * Rekap kehadiran per karyawan untuk satu rentang tanggal bisnis, dasar lembur dan potongan di rekap gaji (F-18 bagian 5,
 * D-44). Hanya jadwal yang dihitung (absen tanpa jadwal tidak menghasilkan lembur/terlambat):
 *
 * - `TerlambatMenit`: jumlah menit terlambat (melewati toleransi) pada hari berjadwal.
 * - `KaliTerlambat`: berapa kali terlambat (satu per shift yang dinilai).
 * - `LemburMenit`: jumlah menit lembur (keluar melewati ambang lembur) pada hari yang sudah absen keluar.
 * - `HariTidakMasuk`: hari berjadwal **sebelum hari ini** tanpa satu pun absensi. Hari ini tidak dihitung (shift belum
 *   tentu selesai). Hari yang tercakup cuti/izin berbayar yang berlaku tidak dihitung; cuti tidak berbayar tetap dihitung
 *   (dipotong sesuai tarif). Absensi yang tercatat pada hari cuti dinilai seperti biasa.
 */
final class RekapKehadiranPeriode
{
    public function __construct(
        private readonly AturanKehadiranTenant $aturan,
        private readonly PenilaiKehadiran $penilai,
        private readonly ZonaWaktuOutlet $zona,
        private readonly CutiAktifKaryawan $cuti,
    ) {}

    /**
     * `Rincian`: tanggal tiap hari tidak masuk, terlambat, dan lembur (`Jenis` `TidakMasuk`/`Terlambat`/`Lembur`), urut tanggal.
     *
     * @return array<int, array{TerlambatMenit: int, LemburMenit: int, HariTidakMasuk: int, HariBerjadwal: int, KaliTerlambat: int, Rincian: list<array{Tanggal: string, Jenis: string, Menit: int, Keterangan: string}>}> Id karyawan → rekap
     */
    public function Hitung(string $dari, string $sampai, CarbonImmutable $hariIni): array
    {
        $aturan = $this->aturan->Ambil();
        // D-180: karyawan yang tidak ikut absensi (manajer, supervisor, pemilik) tidak pernah dianggap terlambat atau alpa.
        $peserta = Karyawan::query()->where('IkutAbsensi', true)->get(['Id', 'TanggalMulaiKerja', 'TanggalBerhentiKerja'])->keyBy('Id');
        // D-376: jadwal yang tertinggal di luar masa kerja (sebelum mulai, sesudah berhenti) bukan hari tidak masuk.
        $jadwal = JadwalKerja::query()->terbit()->whereBetween('Tanggal', [$dari, $sampai])
            ->whereIn('IdKaryawan', $peserta->keys()->all())
            ->get()
            ->filter(fn (JadwalKerja $j): bool => $peserta->get($j->IdKaryawan)?->CekMasaKerja($j->Tanggal) === true);
        $absensi = Absensi::query()->whereBetween('TanggalBisnis', [$dari, $sampai])->orderBy('MasukPada')->get();
        $pertama = [];

        foreach ($absensi as $a) {
            $pertama[$a->IdKaryawan.'|'.$a->TanggalBisnis->toDateString()] ??= $a;
        }

        $cuti = $this->cuti->AmbilPerTanggal($dari, $sampai);
        $selisih = $this->zona->AmbilSelisihDetik(array_values(array_unique(array_map('intval', $absensi->pluck('IdOutlet')->all()))));
        /** @var array<int, array{TerlambatMenit: int, LemburMenit: int, HariTidakMasuk: int, HariBerjadwal: int, KaliTerlambat: int, Rincian: list<array{Tanggal: string, Jenis: string, Menit: int, Keterangan: string}>}> $hasil */
        $hasil = [];
        // D-251: satu karyawan boleh punya beberapa shift sehari. Hari tidak masuk dihitung sekali per hari berjadwal, dan
        // tiap absen dinilai terhadap shift yang dimaksud jam masuknya (absen pertama per shift saja).
        $perHari = [];

        foreach ($jadwal as $j) {
            $hasil[$j->IdKaryawan] ??= self::Kosong();
            $perHari[$j->IdKaryawan][$j->Tanggal->toDateString()][] = $j;
        }

        foreach ($perHari as $idKaryawan => $hari) {
            // D-358: dasar upah sehari untuk potongan tidak masuk berbentuk persen.
            $hasil[$idKaryawan] ??= self::Kosong();
            $hasil[$idKaryawan]['HariBerjadwal'] = count($hari);

            foreach (array_keys($hari) as $tanggal) {
                if (! isset($pertama[$idKaryawan.'|'.$tanggal]) && $tanggal < $hariIni->toDateString() && ($cuti[$idKaryawan][$tanggal]['Berbayar'] ?? false) !== true) {
                    $hasil[$idKaryawan] ??= self::Kosong();
                    $hasil[$idKaryawan]['HariTidakMasuk']++;
                    $hasil[$idKaryawan]['Rincian'][] = ['Tanggal' => $tanggal, 'Jenis' => 'TidakMasuk', 'Menit' => 0, 'Keterangan' => self::LabelShift($hari[$tanggal])];
                }
            }
        }

        $dinilai = [];

        foreach ($absensi as $a) {
            $tanggal = $a->TanggalBisnis->toDateString();
            $shiftHari = collect($perHari[$a->IdKaryawan][$tanggal] ?? []);

            if ($shiftHari->isEmpty()) {
                continue;
            }

            $detik = $selisih[$a->IdOutlet] ?? 25200;
            $masuk = CarbonImmutable::instance($a->MasukPada)->utc()->addSeconds($detik);
            $j = PemilihShiftAbsensi::Pilih($shiftHari->values(), $masuk);

            if ($j === null || isset($dinilai[$a->IdKaryawan.'|'.$tanggal.'|'.$j->JamMulai])) {
                continue;
            }

            $dinilai[$a->IdKaryawan.'|'.$tanggal.'|'.$j->JamMulai] = true;
            $nilai = $this->penilai->Nilai(
                $tanggal,
                $j->JamMulai,
                $j->JamSelesai,
                $masuk,
                $a->KeluarPada === null ? null : CarbonImmutable::instance($a->KeluarPada)->utc()->addSeconds($detik),
                $aturan['ToleransiTerlambatMenit'],
                $aturan['ToleransiPulangCepatMenit'],
                $aturan['LemburSetelahMenit'],
            );
            $hasil[$a->IdKaryawan] ??= self::Kosong();
            $hasil[$a->IdKaryawan]['TerlambatMenit'] += $nilai['TerlambatMenit'];
            $hasil[$a->IdKaryawan]['KaliTerlambat'] += $nilai['TerlambatMenit'] > 0 ? 1 : 0;
            $hasil[$a->IdKaryawan]['LemburMenit'] += $nilai['LemburMenit'];

            if ($nilai['TerlambatMenit'] > 0) {
                $hasil[$a->IdKaryawan]['Rincian'][] = ['Tanggal' => $tanggal, 'Jenis' => 'Terlambat', 'Menit' => $nilai['TerlambatMenit'], 'Keterangan' => 'Masuk '.$masuk->format('H.i').', '.self::LabelShift([$j])];
            }

            if ($nilai['LemburMenit'] > 0) {
                $hasil[$a->IdKaryawan]['Rincian'][] = ['Tanggal' => $tanggal, 'Jenis' => 'Lembur', 'Menit' => $nilai['LemburMenit'], 'Keterangan' => self::LabelShift([$j])];
            }
        }

        foreach (array_keys($hasil) as $id) {
            usort($hasil[$id]['Rincian'], fn (array $a, array $b): int => [$a['Tanggal'], $a['Jenis']] <=> [$b['Tanggal'], $b['Jenis']]);
        }

        return $hasil;
    }

    /**
     * @return array{TerlambatMenit: int, LemburMenit: int, HariTidakMasuk: int, HariBerjadwal: int, KaliTerlambat: int, Rincian: list<array{Tanggal: string, Jenis: string, Menit: int, Keterangan: string}>}
     */
    private static function Kosong(): array
    {
        return ['TerlambatMenit' => 0, 'LemburMenit' => 0, 'HariTidakMasuk' => 0, 'HariBerjadwal' => 0, 'KaliTerlambat' => 0, 'Rincian' => []];
    }

    /**
     * @param  iterable<JadwalKerja>  $shift
     */
    private static function LabelShift(iterable $shift): string
    {
        $teks = [];

        foreach ($shift as $j) {
            $teks[] = str_replace(':', '.', $j->JamMulai).'–'.str_replace(':', '.', $j->JamSelesai);
        }

        return 'Shift '.implode(', ', $teks);
    }

    /**
     * Hari masuk per karyawan dalam rentang, dasar upah per hari masuk (D-219): jumlah tanggal bisnis berbeda yang punya
     * absensi, ditambah hari cuti/izin berbayar yang berjadwal dan belum terhitung. Tidak bergantung pada
     * `IkutAbsensi`: karyawan tanpa absensi mendapat 0 dan pengelola mengisinya sendiri selama draf.
     *
     * @return array<int, int> Id karyawan → hari masuk
     */
    public function HitungHariMasuk(string $dari, string $sampai): array
    {
        /** @var array<int, array<string, true>> $tanggal */
        $tanggal = [];

        foreach (Absensi::query()->whereBetween('TanggalBisnis', [$dari, $sampai])->get(['IdKaryawan', 'TanggalBisnis']) as $a) {
            $tanggal[$a->IdKaryawan][$a->TanggalBisnis->toDateString()] = true;
        }

        $jadwal = [];
        $masaKerja = Karyawan::query()->get(['Id', 'TanggalMulaiKerja', 'TanggalBerhentiKerja'])->keyBy('Id');

        foreach (JadwalKerja::query()->terbit()->whereBetween('Tanggal', [$dari, $sampai])->get(['IdKaryawan', 'Tanggal']) as $j) {
            if ($masaKerja->get($j->IdKaryawan)?->CekMasaKerja($j->Tanggal) === true) {
                $jadwal[$j->IdKaryawan][$j->Tanggal->toDateString()] = true;
            }
        }

        foreach ($this->cuti->AmbilPerTanggal($dari, $sampai) as $idKaryawan => $hari) {
            foreach ($hari as $tgl => $c) {
                if ($c['Berbayar'] && isset($jadwal[$idKaryawan][$tgl])) {
                    $tanggal[$idKaryawan][$tgl] = true;
                }
            }
        }

        return array_map(static fn (array $hari): int => count($hari), $tanggal);
    }
}
