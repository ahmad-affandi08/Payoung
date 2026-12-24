<?php

declare(strict_types=1);

namespace App\Domain\Akuntansi\Kueri;

use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Akuntansi\Model\Jurnal;

/**
 * Ringkasan jurnal satu dokumen sumber untuk halaman detail dokumen domain lain (F-05a, tipe FE
 * `PropsDetailStokAwal['Jurnal']`), urut pencatatan. `Pembalik` = jurnal ini membalik jurnal lain. API baca publik
 * Akuntansi supaya domain sumber tidak membaca tabel Jurnal langsung (§13.3).
 */
final class JurnalSumber
{
    /**
     * @return list<array{Uuid: string, Nomor: string, Tanggal: string, Keterangan: string, TotalDebit: string, Pembalik: bool}>
     */
    public function Ambil(JenisSumberJurnal $jenis, int $idSumber): array
    {
        return $this->AmbilBanyak($jenis, [$idSumber])[$idSumber] ?? [];
    }

    /**
     * Sama dengan `Ambil` untuk banyak dokumen sekaligus (daftar), dikunci IdSumber. Dokumen tanpa jurnal tidak ada.
     *
     * @param  list<int>  $idSumber
     * @return array<int, list<array{Uuid: string, Nomor: string, Tanggal: string, Keterangan: string, TotalDebit: string, Pembalik: bool}>>
     */
    public function AmbilBanyak(JenisSumberJurnal $jenis, array $idSumber): array
    {
        $hasil = [];

        if ($idSumber === []) {
            return $hasil;
        }

        foreach (Jurnal::query()->where('JenisSumber', $jenis->value)->whereIn('IdSumber', $idSumber)->orderBy('Id')->get() as $j) {
            $hasil[(int) $j->IdSumber][] = [
                'Uuid' => $j->Uuid,
                'Nomor' => $j->Nomor,
                'Tanggal' => $j->Tanggal->format('Y-m-d'),
                'Keterangan' => $j->Keterangan,
                'TotalDebit' => $j->TotalDebit,
                'Pembalik' => $j->IdJurnalDibalik !== null,
            ];
        }

        return $hasil;
    }
}
