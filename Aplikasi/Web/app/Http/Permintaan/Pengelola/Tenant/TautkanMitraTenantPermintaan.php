<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Pengelola\Tenant;

use App\Domain\Tenant\Model\Mitra;
use Illuminate\Foundation\Http\FormRequest;

/** D-435: pilih mitra (kosong = lepas dari mitra) dan alasan yang tercatat di log audit. */
final class TautkanMitraTenantPermintaan extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'UuidMitra' => ['nullable', 'string', 'exists:Mitra,Uuid'],
            'Alasan' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['Alasan.min' => 'Tulis alasan minimal 10 karakter agar tim lain paham keputusannya.'];
    }

    public function AmbilMitra(): ?Mitra
    {
        return $this->filled('UuidMitra') ? Mitra::query()->where('Uuid', $this->string('UuidMitra')->toString())->firstOrFail() : null;
    }

    public function AmbilAlasan(): string
    {
        return trim($this->string('Alasan')->toString());
    }
}
