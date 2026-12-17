<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-437: permintaan pembelian bisa langsung dibelanjakan (belanja stok tanpa pemasok, mis. beli di pasar) tanpa lewat
 * pesanan pembelian. Kolom ini menyimpan penerimaan barang hasil belanjanya. Status baru `Dibelanjakan` memakai kolom
 * string yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PermintaanPembelian', function (Blueprint $tabel): void {
            $tabel->foreignId('IdPenerimaanBarang')->nullable()->after('IdPesananPembelian')->constrained('PenerimaanBarang', 'Id', 'FkPermintaanPembelianIdPenerimaanBarang')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('PermintaanPembelian', function (Blueprint $tabel): void {
            $tabel->dropForeign('FkPermintaanPembelianIdPenerimaanBarang');
            $tabel->dropColumn('IdPenerimaanBarang');
        });
    }
};
