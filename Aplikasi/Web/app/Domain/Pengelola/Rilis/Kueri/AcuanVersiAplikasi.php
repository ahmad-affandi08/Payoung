<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Rilis\Kueri;

use App\Domain\Tenant\Enum\AplikasiRilis;
use App\Domain\Tenant\Enum\KanalRilis;
use App\Domain\Tenant\Enum\StatusRilis;
use App\Domain\Tenant\Model\RilisAplikasi;

/**
 * Versi terbaru dan versi minimal aplikasi Kasir untuk satu platform, dipakai Sebaran versi dan diagnosis tenant.
 * Terbaru = tertinggi di antara rilis `Aktif` kanal Stabil. Minimal = tertinggi di antara `VersiMinimum` yang sudah
 * berlaku (aturan yang sama dengan `VersiAplikasiPerangkat`). Tanpa rilis, nilainya null.
 */
final class AcuanVersiAplikasi
{
    /**
     * @return array{Terbaru: string|null, Minimal: string|null}
     */
    public function Ambil(string $platform): array
    {
        $terbaru = null;
        $minimal = null;

        foreach (RilisAplikasi::query()
            ->where('Aplikasi', AplikasiRilis::Pos->value)
            ->where('Platform', $platform)
            ->where('Status', '!=', StatusRilis::Draf->value)
            ->get() as $r) {
            if ($r->Status === StatusRilis::Aktif && $r->Kanal === KanalRilis::Stabil
                && ($terbaru === null || RilisAplikasi::BandingkanVersi($r->Versi, $terbaru) > 0)) {
                $terbaru = $r->Versi;
            }

            if ($r->VersiMinimum !== null && $r->VersiMinimumBerlakuPada !== null && $r->VersiMinimumBerlakuPada->lte(now())
                && ($minimal === null || RilisAplikasi::BandingkanVersi($r->VersiMinimum, $minimal) > 0)) {
                $minimal = $r->VersiMinimum;
            }
        }

        return ['Terbaru' => $terbaru, 'Minimal' => $minimal];
    }
}
