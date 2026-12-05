<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KetersediaanKaryawan;
use Illuminate\Support\Facades\DB;

/**
 * Karyawan menyimpan waktu rutin mingguan saat tidak bisa bekerja (F-18, D-361), misalnya kuliah Selasa 08:00–12:00 atau
 * libur tiap Jumat. Daftar baru menggantikan seluruh daftar lama. Jam kosong = seharian. Rentang jam tidak melewati
 * tengah malam. Dipakai sebagai peringatan di jadwal dan dihindari susun otomatis. Audit `ketersediaan-karyawan.simpan`.
 */
final class SimpanKetersediaanKaryawan
{
    public const MAKS_BARIS = 14;

    private const POLA_JAM = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private readonly PencatatAudit $audit) {}

    /**
     * @param  list<array{HariKe: int, JamMulai: string|null, JamSelesai: string|null, Catatan: string|null}>  $baris
     * @return int jumlah baris tersimpan
     */
    public function Jalankan(Karyawan $karyawan, array $baris): int
    {
        if (count($baris) > self::MAKS_BARIS) {
            throw new PelanggaranAturanBisnis('TerlaluBanyak', 'Paling banyak '.self::MAKS_BARIS.' waktu tidak bisa.', 'Baris');
        }

        foreach ($baris as $i => $b) {
            if ($b['HariKe'] < 1 || $b['HariKe'] > 7) {
                throw new PelanggaranAturanBisnis('HariTidakValid', 'Hari tidak valid.', "Baris.{$i}.HariKe");
            }

            $seharian = $b['JamMulai'] === null && $b['JamSelesai'] === null;

            if (! $seharian && ($b['JamMulai'] === null || $b['JamSelesai'] === null
                || ! preg_match(self::POLA_JAM, $b['JamMulai']) || ! preg_match(self::POLA_JAM, $b['JamSelesai'])
                || $b['JamMulai'] >= $b['JamSelesai'])) {
                throw new PelanggaranAturanBisnis('JamTidakValid', 'Isi jam mulai dan selesai (JJ:MM, mulai sebelum selesai), atau kosongkan keduanya untuk seharian.', "Baris.{$i}.JamMulai");
            }
        }

        return DB::transaction(function () use ($karyawan, $baris): int {
            KetersediaanKaryawan::query()->where('IdKaryawan', $karyawan->Id)->delete();

            foreach ($baris as $b) {
                KetersediaanKaryawan::query()->create([
                    'IdKaryawan' => $karyawan->Id,
                    'HariKe' => $b['HariKe'],
                    'JamMulai' => $b['JamMulai'],
                    'JamSelesai' => $b['JamSelesai'],
                    'Catatan' => $b['Catatan'] === null || trim($b['Catatan']) === '' ? null : mb_substr(trim($b['Catatan']), 0, 120),
                ]);
            }

            $this->audit->Catat('ketersediaan-karyawan.simpan', $karyawan, nilaiBaru: ['Jumlah' => count($baris)]);

            return count($baris);
        }, 3);
    }
}
