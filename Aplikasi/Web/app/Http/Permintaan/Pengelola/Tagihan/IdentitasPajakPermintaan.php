<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Pengelola\Tagihan;

use Illuminate\Foundation\Http\FormRequest;

/** Identitas pajak Payoung sebagai penjual di Faktur Pajak langganan (PGL-14, D-433). */
final class IdentitasPajakPermintaan extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'Nama' => ['required', 'string', 'max:150'],
            'Npwp' => ['required', 'string', 'max:30'],
            'Alamat' => ['required', 'string', 'max:500'],
            'Alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['Nama' => 'nama penjual', 'Npwp' => 'NPWP penjual', 'Alamat' => 'alamat penjual', 'Alasan' => 'alasan perubahan'];
    }
}
