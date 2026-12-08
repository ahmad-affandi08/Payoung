<?php

declare(strict_types=1);

namespace App\Console\Perintah;

use App\Domain\Karyawan\Aksi\SiapkanTarifBpjsBawaan;
use Illuminate\Console\Command;

/** D-380: tarif iuran BPJS bertanggal dari berkas data (aditif & idempoten). Bagian `rilis:pasang`. */
final class SiapkanTarifBpjsPerintah extends Command
{
    protected $signature = 'karyawan:siapkan-tarif-bpjs';

    protected $description = 'Menambahkan tarif iuran BPJS yang belum ada dari database/Data/TarifBpjsAwal.json (D-380).';

    public function handle(SiapkanTarifBpjsBawaan $siapkan): int
    {
        $this->info($siapkan->Jalankan().' baris tarif BPJS ditambahkan.');

        return self::SUCCESS;
    }
}
