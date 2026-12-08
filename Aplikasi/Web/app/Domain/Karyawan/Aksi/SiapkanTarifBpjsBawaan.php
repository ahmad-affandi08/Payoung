<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Karyawan\Enum\ProgramBpjs;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use App\Domain\Karyawan\Model\TarifBpjs;
use RuntimeException;

/**
 * Tarif BPJS dari berkas data `database/Data/TarifBpjsAwal.json` (D-380). Idempoten dan aditif: baris (program, tingkat
 * risiko, tanggal berlaku) yang belum ada ditambahkan, yang sudah ada tidak disentuh (tarif tidak pernah disunting,
 * perubahan = baris baru). Angka tarif hanya ada di berkas data, tidak di kode.
 */
final class SiapkanTarifBpjsBawaan
{
    /** @return int jumlah baris tarif yang ditambahkan */
    public function Jalankan(?string $path = null): int
    {
        $jumlah = 0;

        foreach (self::BacaData($path ?? database_path('Data/TarifBpjsAwal.json')) as $t) {
            $ada = TarifBpjs::query()->where('Program', $t['Program'])
                ->when($t['TingkatRisiko'] === null, fn ($q) => $q->whereNull('TingkatRisiko'), fn ($q) => $q->where('TingkatRisiko', $t['TingkatRisiko']))
                ->whereDate('BerlakuMulai', $t['BerlakuMulai'])
                ->exists();

            if (! $ada) {
                TarifBpjs::query()->create($t);
                $jumlah++;
            }
        }

        return $jumlah;
    }

    /**
     * @return list<array{Program: string, TingkatRisiko: string|null, PersenPemberiKerja: string, PersenPekerja: string, BatasUpah: string|null, BerlakuMulai: string, DasarHukum: string}>
     */
    private static function BacaData(string $path): array
    {
        $isi = is_readable($path) ? file_get_contents($path) : false;
        $data = $isi === false ? null : json_decode($isi, true);

        if (! is_array($data) || ! is_array($data['Tarif'] ?? null)) {
            throw new RuntimeException("Berkas tarif BPJS tidak valid: {$path}");
        }

        $hasil = [];

        foreach ($data['Tarif'] as $b) {
            $risiko = $b['TingkatRisiko'] ?? null;

            if (! is_array($b) || ProgramBpjs::tryFrom((string) ($b['Program'] ?? '')) === null
                || ($risiko !== null && TingkatRisikoJkk::tryFrom((string) $risiko) === null)
                || ! is_string($b['PersenPemberiKerja'] ?? null) || ! is_string($b['PersenPekerja'] ?? null)
                || ! (is_string($b['BatasUpah'] ?? null) || ($b['BatasUpah'] ?? null) === null)
                || ! is_string($b['BerlakuMulai'] ?? null) || ! is_string($b['DasarHukum'] ?? null)) {
                throw new RuntimeException("Baris tarif BPJS tidak lengkap di {$path}. Persen & batas upah wajib string desimal.");
            }

            $hasil[] = [
                'Program' => (string) $b['Program'],
                'TingkatRisiko' => $risiko === null ? null : (string) $risiko,
                'PersenPemberiKerja' => $b['PersenPemberiKerja'],
                'PersenPekerja' => $b['PersenPekerja'],
                'BatasUpah' => $b['BatasUpah'],
                'BerlakuMulai' => $b['BerlakuMulai'],
                'DasarHukum' => $b['DasarHukum'],
            ];
        }

        return $hasil;
    }
}
