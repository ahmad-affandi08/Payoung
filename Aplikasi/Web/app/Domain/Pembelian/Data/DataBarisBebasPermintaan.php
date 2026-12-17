<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Data;

use App\Domain\Bersama\Nilai\Kuantitas;
use App\Domain\Bersama\Nilai\Uang;

/**
 * Satu baris kebutuhan non-stok dalam permintaan pembelian (D-436): nama diketik sendiri, satuan teks bebas, dan kategori
 * biaya (Uuid `KategoriKas` jenis keluar) yang menentukan akun bebannya saat dibeli. `harga` hanya perkiraan per satuan.
 */
final readonly class DataBarisBebasPermintaan
{
    public function __construct(
        public string $nama,
        public string $satuan,
        public Kuantitas $jumlah,
        public Uang $harga,
        public string $uuidKategori,
    ) {}
}
