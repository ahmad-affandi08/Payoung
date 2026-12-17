<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Kelola\Pembelian;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Isian "Catat pengeluaran" satu baris bebas permintaan pembelian (D-436): nominal nota, sumber dana, tanggal, foto nota. */
final class CatatPengeluaranPermintaanPermintaan extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'Jumlah' => ['required', 'string', AturanPembelian::UANG],
            'UuidAkunSumber' => ['required', 'string', 'ulid'],
            'Tanggal' => ['required', 'date_format:Y-m-d'],
            'Foto' => AturanPembelian::Lampiran(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return AturanPembelian::Pesan();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['Jumlah' => 'nominal nota', 'UuidAkunSumber' => 'sumber dana', 'Tanggal' => 'tanggal', 'Foto' => 'foto nota'];
    }

    public function AmbilTanggal(): CarbonImmutable
    {
        return AturanPembelian::Tanggal($this->validated('Tanggal')) ?? CarbonImmutable::today();
    }

    public function AmbilFoto(): ?UploadedFile
    {
        $foto = $this->file('Foto');

        return $foto instanceof UploadedFile ? $foto : null;
    }
}
