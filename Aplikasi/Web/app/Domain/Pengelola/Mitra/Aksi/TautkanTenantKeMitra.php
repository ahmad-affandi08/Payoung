<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Mitra\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Pengelola\TimInternal\Layanan\PencatatAuditPengelola;
use App\Domain\Pengelola\TimInternal\Model\PenggunaPengelola;
use App\Domain\Tenant\Enum\StatusMitra;
use App\Domain\Tenant\Enum\StatusTenant;
use App\Domain\Tenant\Model\AtribusiMitra;
use App\Domain\Tenant\Model\Mitra;
use App\Domain\Tenant\Model\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * D-435 (P-12, BR-P12.2): petugas konsol menautkan tenant yang dulu mendaftar langsung ke mitra perujuk, memindahkannya
 * ke mitra lain, atau melepasnya (`$mitra` null). Satu tenant tetap satu mitra: baris `AtribusiMitra` per tenant
 * diperbarui, bukan ditambah, dan riwayat lamanya ada di log audit.
 *
 * Komisi hanya untuk tagihan yang lunas SETELAH penautan: `PencatatKomisiMitra` menghitung saat pelunasan, jadi tagihan
 * yang sudah lunas tidak pernah ikut dihitung mundur. Komisi lama tetap milik mitra lamanya. Melepas = atribusi
 * diakhiri (`BerakhirPada`), tagihan berikutnya tidak berkomisi.
 */
final class TautkanTenantKeMitra
{
    public function __construct(private readonly PencatatAuditPengelola $audit) {}

    public function Jalankan(PenggunaPengelola $pelaku, Tenant $tenant, ?Mitra $mitra, string $alasan): void
    {
        DB::transaction(function () use ($pelaku, $tenant, $mitra, $alasan): void {
            // Kunci baris tenant: dua petugas menautkan tenant yang sama tidak bisa saling menimpa atau menabrak unik IdTenant.
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->Id);

            if ($tenant->Status === StatusTenant::Ditutup) {
                throw new PelanggaranAturanBisnis('BR-P12.2', 'Tenant yang sudah ditutup tidak bisa ditautkan ke mitra.', 'UuidMitra');
            }

            $atribusi = AtribusiMitra::query()->where('IdTenant', $tenant->Id)->first();
            $berlaku = $atribusi instanceof AtribusiMitra && ($atribusi->BerakhirPada === null || $atribusi->BerakhirPada->isFuture());
            $lama = $berlaku ? Mitra::query()->whereKey($atribusi->IdMitra)->first() : null;
            $nilaiLama = $lama instanceof Mitra ? ['Mitra' => $lama->Kode, 'Sumber' => $atribusi?->Sumber] : ['Mitra' => null];

            if ($mitra === null) {
                if (! $atribusi instanceof AtribusiMitra || ! $berlaku) {
                    throw new PelanggaranAturanBisnis('BR-P12.2', 'Tenant ini memang belum punya mitra perujuk.', 'UuidMitra');
                }

                $atribusi->forceFill(['BerakhirPada' => CarbonImmutable::now()])->save();
                $this->audit->Catat('mitra.atribusi.lepas', $tenant, $nilaiLama, ['Mitra' => null], $alasan, $pelaku->Id, $tenant->Id);

                return;
            }

            if ($mitra->Status !== StatusMitra::Aktif) {
                throw new PelanggaranAturanBisnis('BR-P12.2', 'Mitra yang ditangguhkan tidak bisa ditautkan ke tenant.', 'UuidMitra');
            }

            if ($lama instanceof Mitra && $lama->Id === $mitra->Id) {
                throw new PelanggaranAturanBisnis('BR-P12.2', 'Tenant ini sudah ditautkan ke mitra tersebut.', 'UuidMitra');
            }

            $isi = ['IdMitra' => $mitra->Id, 'Sumber' => AtribusiMitra::SUMBER_MANUAL, 'DiklikPada' => null, 'MulaiPada' => CarbonImmutable::now(), 'BerakhirPada' => null];

            if ($atribusi instanceof AtribusiMitra) {
                $atribusi->forceFill($isi)->save();
            } else {
                AtribusiMitra::query()->create(['IdTenant' => $tenant->Id, ...$isi]);
            }

            $this->audit->Catat(
                $lama instanceof Mitra ? 'mitra.atribusi.pindah' : 'mitra.atribusi.tautkan',
                $tenant,
                $nilaiLama,
                ['Mitra' => $mitra->Kode, 'Sumber' => AtribusiMitra::SUMBER_MANUAL],
                $alasan,
                $pelaku->Id,
                $tenant->Id,
            );
        });
    }
}
