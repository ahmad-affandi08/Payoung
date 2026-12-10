<?php

declare(strict_types=1);

namespace App\Domain\Tenant\Kueri;

use App\Domain\Tenant\Model\PengumumanPemilik;
use Illuminate\Database\Eloquent\Builder;

/** Pengumuman pemilik yang masih aktif untuk tenant berjalan (D-391), terbaru dulu. */
final class PengumumanPemilikAktif
{
    /** @return Builder<PengumumanPemilik> */
    public function Kueri(): Builder
    {
        return PengumumanPemilik::query()->whereNull('DicabutPada')->where('TampilSampai', '>', now())->orderByDesc('Id');
    }

    /**
     * Bentuk yang sama dengan `PengumumanBerlaku` supaya banner Ruang Kerja kasir tidak perlu berubah. Jenis `Info`
     * (bisa ditutup kasir selama aplikasi berjalan), diberi label "Dari pemilik".
     *
     * @return list<array{Uuid: string, Judul: string, Isi: string, Jenis: string, LabelJenis: string, Tautan: null, BolehDitutup: bool, PemeliharaanMulai: null, PemeliharaanSelesai: null, TampilSampai: string}>
     */
    public function AmbilUntukKasir(): array
    {
        return array_values($this->Kueri()->limit(5)->get()->map(fn (PengumumanPemilik $p): array => [
            'Uuid' => $p->Uuid,
            'Judul' => $p->Judul,
            'Isi' => $p->Isi,
            'Jenis' => 'Info',
            'LabelJenis' => 'Dari pemilik',
            'Tautan' => null,
            'BolehDitutup' => true,
            'PemeliharaanMulai' => null,
            'PemeliharaanSelesai' => null,
            'TampilSampai' => $p->TampilSampai->utc()->toIso8601ZuluString(),
        ])->all());
    }
}
