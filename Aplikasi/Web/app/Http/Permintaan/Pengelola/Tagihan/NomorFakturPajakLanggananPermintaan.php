<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Pengelola\Tagihan;

use Illuminate\Foundation\Http\FormRequest;

/** Nomor Faktur Pajak (NSFP) dari Coretax untuk satu tagihan langganan (PGL-14, D-433). Boleh dikosongkan. */
final class NomorFakturPajakLanggananPermintaan extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['NomorFakturPajak' => ['nullable', 'string', 'max:30']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['NomorFakturPajak' => 'nomor Faktur Pajak'];
    }
}
