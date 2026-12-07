<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Layanan;

/**
 * Menyusun draf jadwal satu outlet satu minggu dari kebutuhan staf (F-18, D-361). Murni. Untuk tiap tanggal dan tiap
 * kebutuhan (urut jam), staf yang sudah menutupi seluruh rentang dihitung dulu. Kekurangannya diisi satu per satu dengan
 * shift bernama terpendek yang menutupi rentang itu (tanpa shift yang cocok: jam kebutuhan itu sendiri) kepada karyawan
 * yang hari itu belum berjadwal di mana pun, tidak cuti, tidak sedang "tidak bisa" (ketersediaan), tidak melewati batas
 * jam seminggu, dan jedanya dengan shift hari sebelum/sesudahnya cukup. Sejak D-369 juga bukan hari libur tetapnya, dan
 * jumlah hari kerjanya minggu itu masih menyisakan libur minimal per minggu. Di antara calon dipilih yang jam minggunya paling
 * sedikit (adil), lalu nama. Kebutuhan yang melewati tengah malam dilewati, sama dengan hitungan kekurangan staf.
 */
final class PenyusunJadwalOtomatis
{
    /**
     * @param  list<string>  $hari  tujuh tanggal Senin–Minggu
     * @param  list<string>  $tanggalBoleh  tanggal yang boleh diisi (bukan yang sudah lewat)
     * @param  list<array{HariKe: int, JamMulai: string, JamSelesai: string, Minimal: int}>  $kebutuhan
     * @param  list<array{Uuid: string, JamMulai: string, JamSelesai: string}>  $shiftKerja  shift bernama aktif
     * @param  list<array{Uuid: string, Nama: string, Shift: array<string, list<array{JamMulai: string, JamSelesai: string, DiOutlet: bool}>>, Cuti: list<string>, TidakBisa: array<int, list<array{JamMulai: string|null, JamSelesai: string|null}>>, Libur?: list<int>}>  $karyawan
     * @param  int|null  $liburMinimal  D-369: hari libur paling sedikit seminggu (null = tidak dipakai)
     * @return array{Sel: list<array{UuidKaryawan: string, Tanggal: string, Shift: list<array{JamMulai: string, JamSelesai: string, UuidShift: string|null}>}>, TidakTerpenuhi: int}
     */
    public static function Susun(array $hari, array $tanggalBoleh, array $kebutuhan, array $shiftKerja, array $karyawan, ?int $batasMenitSeminggu, ?int $jedaMenitMinimal, ?int $liburMinimal = null): array
    {
        $menit = [];
        // Shift berjalan per karyawan (indeks sama dengan $karyawan), bertambah setiap kali satu shift diberikan.
        $shift = [];

        foreach ($karyawan as $i => $k) {
            $menit[$i] = 0;
            $shift[$i] = $k['Shift'];

            foreach ($k['Shift'] as $daftar) {
                foreach ($daftar as $s) {
                    $menit[$i] += self::Durasi($s['JamMulai'], $s['JamSelesai']);
                }
            }
        }

        $sel = [];
        $tidakTerpenuhi = 0;

        foreach ($hari as $indeksHari => $tanggal) {
            if (! in_array($tanggal, $tanggalBoleh, true)) {
                continue;
            }

            $hariKe = $indeksHari + 1;
            $kebutuhanHari = array_values(array_filter($kebutuhan, fn (array $b): bool => $b['HariKe'] === $hariKe && $b['Minimal'] > 0 && self::Menit($b['JamSelesai']) > self::Menit($b['JamMulai'])));
            usort($kebutuhanHari, fn (array $a, array $b): int => $a['JamMulai'] <=> $b['JamMulai']);

            foreach ($kebutuhanHari as $b) {
                $awal = self::Menit($b['JamMulai']);
                $akhir = self::Menit($b['JamSelesai']);
                $tertutup = 0;

                foreach ($karyawan as $i => $k) {
                    if (in_array($tanggal, $k['Cuti'], true)) {
                        continue;
                    }

                    foreach ($shift[$i][$tanggal] ?? [] as $s) {
                        [$m, $sl] = self::Rentang($s['JamMulai'], $s['JamSelesai']);

                        if ($s['DiOutlet'] && $m <= $awal && $sl >= $akhir) {
                            $tertutup++;

                            break;
                        }
                    }
                }

                $templat = self::PilihTemplat($b['JamMulai'], $b['JamSelesai'], $shiftKerja);
                [$mulaiT, $selesaiT] = self::Rentang($templat['JamMulai'], $templat['JamSelesai']);
                $durasi = $selesaiT - $mulaiT;

                for ($n = $tertutup; $n < $b['Minimal']; $n++) {
                    $pilih = null;

                    foreach ($karyawan as $i => $k) {
                        if (($shift[$i][$tanggal] ?? []) !== [] || in_array($tanggal, $k['Cuti'], true)
                            || in_array($hariKe, $k['Libur'] ?? [], true)
                            || ($liburMinimal !== null && self::HitungHariKerja($shift[$i], $hari) + 1 > 7 - $liburMinimal)
                            || ($batasMenitSeminggu !== null && $batasMenitSeminggu < $menit[$i] + $durasi)
                            || self::BentrokKetersediaan($k['TidakBisa'][$hariKe] ?? [], $mulaiT, $selesaiT)
                            || ! self::JedaCukup($shift[$i], $hari, $indeksHari, $mulaiT, $selesaiT, $jedaMenitMinimal)) {
                            continue;
                        }

                        if ($pilih === null || [$menit[$i], $k['Nama']] < [$menit[$pilih], $karyawan[$pilih]['Nama']]) {
                            $pilih = $i;
                        }
                    }

                    if ($pilih === null) {
                        $tidakTerpenuhi += $b['Minimal'] - $n;

                        break;
                    }

                    $shift[$pilih][$tanggal] = [['JamMulai' => $templat['JamMulai'], 'JamSelesai' => $templat['JamSelesai'], 'DiOutlet' => true]];
                    $menit[$pilih] += $durasi;
                    $sel[] = ['UuidKaryawan' => $karyawan[$pilih]['Uuid'], 'Tanggal' => $tanggal, 'Shift' => [$templat]];
                }
            }
        }

        return ['Sel' => $sel, 'TidakTerpenuhi' => $tidakTerpenuhi];
    }

    /**
     * Banyaknya tanggal minggu itu yang sudah berisi shift (di outlet mana pun).
     *
     * @param  array<string, list<array{JamMulai: string, JamSelesai: string, DiOutlet: bool}>>  $shift
     * @param  list<string>  $hari
     */
    private static function HitungHariKerja(array $shift, array $hari): int
    {
        return count(array_filter($hari, fn (string $t): bool => ($shift[$t] ?? []) !== []));
    }

    /**
     * @param  list<array{Uuid: string, JamMulai: string, JamSelesai: string}>  $shiftKerja
     * @return array{JamMulai: string, JamSelesai: string, UuidShift: string|null}
     */
    private static function PilihTemplat(string $jamMulai, string $jamSelesai, array $shiftKerja): array
    {
        $awal = self::Menit($jamMulai);
        $akhir = self::Menit($jamSelesai);
        $terbaik = null;

        foreach ($shiftKerja as $s) {
            [$m, $sl] = self::Rentang($s['JamMulai'], $s['JamSelesai']);

            if ($m <= $awal && $sl >= $akhir && ($terbaik === null || $sl - $m < $terbaik[0])) {
                $terbaik = [$sl - $m, $s];
            }
        }

        return $terbaik === null
            ? ['JamMulai' => $jamMulai, 'JamSelesai' => $jamSelesai, 'UuidShift' => null]
            : ['JamMulai' => $terbaik[1]['JamMulai'], 'JamSelesai' => $terbaik[1]['JamSelesai'], 'UuidShift' => $terbaik[1]['Uuid']];
    }

    /** @param  list<array{JamMulai: string|null, JamSelesai: string|null}>  $tidakBisa */
    private static function BentrokKetersediaan(array $tidakBisa, int $mulai, int $selesai): bool
    {
        foreach ($tidakBisa as $t) {
            if ($t['JamMulai'] === null || $t['JamSelesai'] === null) {
                return true;
            }

            if (self::Menit($t['JamMulai']) < $selesai && self::Menit($t['JamSelesai']) > $mulai) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, list<array{JamMulai: string, JamSelesai: string, DiOutlet: bool}>>  $shift
     * @param  list<string>  $hari
     */
    private static function JedaCukup(array $shift, array $hari, int $indeksHari, int $mulai, int $selesai, ?int $jedaMinimal): bool
    {
        if ($jedaMinimal === null || $jedaMinimal <= 0) {
            return true;
        }

        foreach ([$indeksHari - 1, $indeksHari + 1] as $j) {
            $tanggal = $hari[$j] ?? null;

            foreach ($tanggal === null ? [] : ($shift[$tanggal] ?? []) as $s) {
                [$m, $sl] = self::Rentang($s['JamMulai'], $s['JamSelesai']);
                $geser = ($j - $indeksHari) * 1440;
                $jeda = $j < $indeksHari ? $mulai - ($sl + $geser) : ($m + $geser) - $selesai;

                if ($jeda < $jedaMinimal) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return array{0: int, 1: int} menit mulai dan selesai dari tengah malam, selesai lewat tengah malam + 1440 */
    private static function Rentang(string $jamMulai, string $jamSelesai): array
    {
        $m = self::Menit($jamMulai);
        $s = self::Menit($jamSelesai);

        return [$m, $s <= $m ? $s + 1440 : $s];
    }

    private static function Durasi(string $jamMulai, string $jamSelesai): int
    {
        [$m, $s] = self::Rentang($jamMulai, $jamSelesai);

        return $s - $m;
    }

    private static function Menit(string $jam): int
    {
        return (int) substr($jam, 0, 2) * 60 + (int) substr($jam, 3, 2);
    }
}
