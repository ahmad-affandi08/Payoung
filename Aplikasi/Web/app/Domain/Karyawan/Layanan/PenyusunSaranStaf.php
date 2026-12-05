<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Layanan;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Saran jumlah staf dan perkiraan penjualan dari riwayat penjualan (F-18, D-361). Murni. Masukan = penjualan per hari
 * dalam minggu × jam lokal outlet selama `jumlahMinggu` minggu terakhir (dari laporan penjualan). Perkiraan penjualan
 * satu hari = rata-rata penjualan bersih hari yang sama per minggu. Saran staf per jam = rata-rata transaksi jam itu ÷
 * transaksi yang sanggup dilayani satu staf per jam, dibulatkan ke atas (jam yang pernah ada transaksi minimal satu staf).
 * Saran bisa dijadikan kebutuhan staf berjam untuk susun otomatis (`SusunKebutuhan`), jam berurutan dengan saran sama
 * digabung.
 */
final class PenyusunSaranStaf
{
    /**
     * @param  list<array{Hari: int, Jam: int, Bersih: string, JumlahTransaksi: int}>  $sel
     * @return array{PerkiraanHarian: array<int, string>, SaranPerJam: list<array{HariKe: int, Jam: int, RataTransaksi: string, Saran: int}>}
     */
    public static function Susun(array $sel, int $jumlahMinggu, ?int $transaksiPerStaf): array
    {
        $minggu = max(1, $jumlahMinggu);
        $bersih = [];
        $saran = [];

        foreach ($sel as $s) {
            $bersih[$s['Hari']] = ($bersih[$s['Hari']] ?? BigDecimal::zero())->plus(BigDecimal::of($s['Bersih']));

            if ($transaksiPerStaf !== null && $transaksiPerStaf > 0 && $s['JumlahTransaksi'] > 0) {
                $kapasitas = $minggu * $transaksiPerStaf;
                $saran[] = [
                    'HariKe' => $s['Hari'],
                    'Jam' => $s['Jam'],
                    'RataTransaksi' => (string) BigDecimal::of($s['JumlahTransaksi'])->dividedBy($minggu, 1, RoundingMode::HalfUp),
                    'Saran' => intdiv($s['JumlahTransaksi'] + $kapasitas - 1, $kapasitas),
                ];
            }
        }

        $perkiraan = [];

        for ($hari = 1; $hari <= 7; $hari++) {
            $perkiraan[$hari] = (string) ($bersih[$hari] ?? BigDecimal::zero())->dividedBy($minggu, 2, RoundingMode::HalfUp);
        }

        usort($saran, fn (array $a, array $b): int => [$a['HariKe'], $a['Jam']] <=> [$b['HariKe'], $b['Jam']]);

        return ['PerkiraanHarian' => $perkiraan, 'SaranPerJam' => $saran];
    }

    /**
     * Saran per jam jadi kebutuhan staf berjam (bentuk `KebutuhanStaf`). Jam 23 berakhir 23:59 supaya tidak melewati tengah
     * malam.
     *
     * @param  list<array{HariKe: int, Jam: int, RataTransaksi: string, Saran: int}>  $saranPerJam  urut hari lalu jam
     * @return list<array{HariKe: int, JamMulai: string, JamSelesai: string, Minimal: int}>
     */
    public static function SusunKebutuhan(array $saranPerJam): array
    {
        $hasil = [];
        $akhir = null;

        foreach ($saranPerJam as $s) {
            $terakhir = $hasil === [] ? null : $hasil[count($hasil) - 1];

            if ($terakhir !== null && $terakhir['HariKe'] === $s['HariKe'] && $terakhir['Minimal'] === $s['Saran'] && $akhir === $s['Jam']) {
                $hasil[count($hasil) - 1]['JamSelesai'] = self::Jam($s['Jam'] + 1);
            } else {
                $hasil[] = ['HariKe' => $s['HariKe'], 'JamMulai' => self::Jam($s['Jam']), 'JamSelesai' => self::Jam($s['Jam'] + 1), 'Minimal' => $s['Saran']];
            }

            $akhir = $s['Jam'] + 1;
        }

        return $hasil;
    }

    private static function Jam(int $jam): string
    {
        return $jam >= 24 ? '23:59' : sprintf('%02d:00', $jam);
    }
}
