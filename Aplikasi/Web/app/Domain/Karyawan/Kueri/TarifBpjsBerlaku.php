<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\ProgramBpjs;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use App\Domain\Karyawan\Model\TarifBpjs;

/**
 * Tarif BPJS yang berlaku pada [tanggal] (D-380): per program baris dengan `BerlakuMulai` terbaru yang ≤ tanggal itu.
 * JKK memakai baris tingkat risiko usaha. Program tanpa tarif tidak ada di hasil (tidak dihitung).
 */
final class TarifBpjsBerlaku
{
    /**
     * @return array<string, array{PersenPemberiKerja: string, PersenPekerja: string, BatasUpah: string|null}> kunci = ProgramBpjs value
     */
    public function Ambil(string $tanggal, TingkatRisikoJkk $risiko): array
    {
        $hasil = [];

        foreach (ProgramBpjs::cases() as $program) {
            $tarif = TarifBpjs::query()
                ->where('Program', $program->value)
                ->when($program === ProgramBpjs::Jkk, fn ($q) => $q->where('TingkatRisiko', $risiko->value), fn ($q) => $q->whereNull('TingkatRisiko'))
                ->where('BerlakuMulai', '<=', $tanggal)
                ->orderByDesc('BerlakuMulai')
                ->first();

            if ($tarif !== null) {
                $hasil[$program->value] = [
                    'PersenPemberiKerja' => (string) $tarif->PersenPemberiKerja,
                    'PersenPekerja' => (string) $tarif->PersenPekerja,
                    'BatasUpah' => $tarif->BatasUpah === null ? null : (string) $tarif->BatasUpah,
                ];
            }
        }

        return $hasil;
    }
}
