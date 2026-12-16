<?php

declare(strict_types=1);

namespace App\Domain\Kasir\Layanan;

use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Sinkron\Data\DataKonteksSinkron;
use App\Domain\Bersama\Sinkron\Enum\StatusItemSinkron;
use App\Domain\Bersama\Sinkron\Kontrak\PenanganItemSinkron;
use App\Domain\Kasir\Aksi\CatatMutasiKas;
use App\Domain\Kasir\Data\DataMutasiKas;
use App\Domain\Kasir\Enum\JenisMutasiKas;
use Illuminate\Validation\Rule;

/**
 * Item outbox `MutasiKas.Catat` (F-06): `{UuidShift, Jenis, UuidKategori?, Jumlah, Catatan?, UuidPencatat,
 * DicatatPada, UuidPenyetuju?, Bukti?, Barang?}`. `Bukti` = foto bukti JPEG base64 (K-18), null/tanpa = tanpa foto.
 * `Barang` (D-381) = `[{UuidProduk, UuidProdukSatuan?, Jumlah, Total}]` barang belanjaan dari uang laci, tanpa = tidak ada.
 * `UuidPemasokHutang` (D-422) = pemasok yang hutangnya dibayar dari uang laci (kategori "Bayar hutang pemasok dari uang laci").
 */
final class PenanganSinkronMutasiKas implements PenanganItemSinkron
{
    public function __construct(private readonly CatatMutasiKas $catat) {}

    public function AmbilJenis(): string
    {
        return 'MutasiKas.Catat';
    }

    public function Proses(string $uuid, array $data, DataKonteksSinkron $konteks): StatusItemSinkron
    {
        $valid = ValidasiItemSinkron::Validasi($data, [
            'UuidShift' => ['required', 'string', 'ulid'],
            'Jenis' => ['required', 'string', Rule::enum(JenisMutasiKas::class)],
            'UuidKategori' => ['nullable', 'string', 'ulid'],
            'Jumlah' => ['required', 'string', 'regex:'.ValidasiItemSinkron::POLA_UANG],
            'Catatan' => ['nullable', 'string', 'max:255'],
            'UuidPencatat' => ['required', 'string', 'ulid'],
            'DicatatPada' => ['required', 'string', 'regex:'.ValidasiItemSinkron::POLA_WAKTU, 'date'],
            'UuidPenyetuju' => ['nullable', 'string', 'ulid'],
            'Bukti' => ['sometimes', 'nullable', 'string', 'max:'.((int) config('kasir.UkuranMaksimalBuktiKasKb') * 1400)],
            'UuidPemasokHutang' => ['sometimes', 'nullable', 'string', 'ulid'],
            'Barang' => ['sometimes', 'nullable', 'array', 'max:50'],
            'Barang.*.UuidProduk' => ['required', 'string', 'ulid'],
            'Barang.*.UuidProdukSatuan' => ['nullable', 'string', 'ulid'],
            'Barang.*.Jumlah' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'Barang.*.Total' => ['required', 'string', 'regex:'.ValidasiItemSinkron::POLA_UANG],
        ]);

        $catatan = isset($valid['Catatan']) ? trim((string) $valid['Catatan']) : '';

        return $this->catat->Jalankan(new DataMutasiKas(
            uuid: $uuid,
            idPerangkat: $konteks->idPerangkat,
            uuidShift: strtoupper((string) $valid['UuidShift']),
            jenis: JenisMutasiKas::from((string) $valid['Jenis']),
            uuidKategori: isset($valid['UuidKategori']) ? strtoupper((string) $valid['UuidKategori']) : null,
            jumlah: Uang::Dari((string) $valid['Jumlah']),
            catatan: $catatan === '' ? null : $catatan,
            uuidPencatat: strtoupper((string) $valid['UuidPencatat']),
            dicatatPada: ValidasiItemSinkron::AmbilWaktu((string) $valid['DicatatPada']),
            uuidPenyetuju: isset($valid['UuidPenyetuju']) ? strtoupper((string) $valid['UuidPenyetuju']) : null,
            bukti: isset($valid['Bukti']) && $valid['Bukti'] !== '' ? (string) $valid['Bukti'] : null,
            barang: array_values(array_map(fn (array $b): array => [
                'UuidProduk' => strtoupper((string) $b['UuidProduk']),
                'UuidProdukSatuan' => isset($b['UuidProdukSatuan']) ? strtoupper((string) $b['UuidProdukSatuan']) : null,
                'Jumlah' => Kuantitas::Dari((string) $b['Jumlah']),
                'Total' => Uang::Dari((string) $b['Total']),
            ], is_array($valid['Barang'] ?? null) ? $valid['Barang'] : [])),
            uuidPemasokHutang: isset($valid['UuidPemasokHutang']) ? strtoupper((string) $valid['UuidPemasokHutang']) : null,
        ));
    }
}
