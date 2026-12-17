<?php

declare(strict_types=1);

namespace App\Domain\Bersama\Unduhan\Layanan;

/**
 * Batas baris ekspor laporan berbasis tabel (D-124). Ekspor langsung (diunduh saat itu juga) tetap dibatasi 5.000 baris
 * supaya permintaan web tidak menggantung; ekspor besar yang disiapkan di latar belakang (Pusat Unduhan) boleh jauh
 * lebih banyak. Ekspor langsung yang terpotong dialihkan ke Pusat Unduhan oleh `EksporDiLatarBelakang` (D-430). Instans "scoped": mode latar belakang hanya berlaku di proses penyiapan, tidak terbawa antar-request.
 */
final class BatasEksporLaporan
{
    private bool $latarBelakang = false;

    private bool $terpotong = false;

    public function AktifkanLatarBelakang(): void
    {
        $this->latarBelakang = true;
    }

    public function NonaktifkanLatarBelakang(): void
    {
        $this->latarBelakang = false;
    }

    public function CekLatarBelakang(): bool
    {
        return $this->latarBelakang;
    }

    /** Dicatat penyaji daftar saat barisnya melebihi batas dan sebagian tidak ikut terbaca. */
    public function CatatTerpotong(): void
    {
        $this->terpotong = true;
    }

    public function CekTerpotong(): bool
    {
        return $this->terpotong;
    }

    public function Maks(): int
    {
        $langsung = (int) config('tenant.MaksBarisEksporLangsung');

        return $this->latarBelakang ? max($langsung, (int) config('tenant.MaksBarisEksporBesar')) : $langsung;
    }
}
