<?php

declare(strict_types=1);

namespace App\Console\Perintah;

use App\Domain\Pengelola\Referensi\Aksi\SiapkanReferensiBankBawaan;
use Illuminate\Console\Command;

/** D-392: daftar bank & dompet digital bawaan untuk metode pembayaran tenant (aditif & idempoten). Bagian `rilis:pasang`. */
final class SiapkanReferensiBankPerintah extends Command
{
    protected $signature = 'referensi:siapkan-bank';

    protected $description = 'Menambahkan bank dan dompet digital bawaan yang belum ada ke referensi pembayaran (D-392).';

    public function handle(SiapkanReferensiBankBawaan $siapkan): int
    {
        $this->info($siapkan->Jalankan().' bank/dompet digital ditambahkan.');

        return self::SUCCESS;
    }
}
