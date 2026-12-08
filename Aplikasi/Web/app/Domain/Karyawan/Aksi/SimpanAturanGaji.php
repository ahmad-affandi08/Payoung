<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use App\Domain\Karyawan\Model\AturanGaji;
use Illuminate\Support\Facades\DB;

/**
 * Simpan aturan gaji usaha (D-380, izin `karyawan.gaji.kelola`): saklar BPJS Kesehatan & Ketenagakerjaan, program JHT/JP,
 * tingkat risiko JKK. Berlaku untuk draf rekap gaji yang dibuat sesudahnya. Audit `aturan-gaji.simpan`.
 */
final class SimpanAturanGaji
{
    public function __construct(private readonly PencatatAudit $audit) {}

    public function Jalankan(bool $kesehatan, bool $ketenagakerjaan, bool $jht, bool $jp, TingkatRisikoJkk $risiko, int $idPengguna): AturanGaji
    {
        return DB::transaction(function () use ($kesehatan, $ketenagakerjaan, $jht, $jp, $risiko, $idPengguna): AturanGaji {
            $aturan = AturanGaji::query()->lockForUpdate()->first() ?? new AturanGaji;
            $kolom = ['BpjsKesehatanAktif', 'BpjsKetenagakerjaanAktif', 'IkutJht', 'IkutJp', 'TingkatRisikoJkk'];
            $lama = $aturan->exists ? array_map(fn ($v) => $v instanceof TingkatRisikoJkk ? $v->value : $v, $aturan->only($kolom)) : null;
            $baru = ['BpjsKesehatanAktif' => $kesehatan, 'BpjsKetenagakerjaanAktif' => $ketenagakerjaan, 'IkutJht' => $jht, 'IkutJp' => $jp, 'TingkatRisikoJkk' => $risiko->value];
            $aturan->fill($baru)->save();
            $this->audit->Catat('aturan-gaji.simpan', $aturan, $lama, $baru, idPengguna: $idPengguna);

            return $aturan;
        });
    }
}
