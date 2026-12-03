<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Kelola;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Kata sandi sementara untuk anggota yang lupa kata sandinya (D-351). Aturannya sama dengan kata sandi awal "Tambah staf".
 */
final class AturKataSandiAnggotaPermintaan extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'KataSandi' => ['required', 'string', 'max:100', Password::min(8)->letters()->numbers()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['KataSandi.required' => 'Isi kata sandi sementara.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['KataSandi' => 'kata sandi sementara'];
    }
}
