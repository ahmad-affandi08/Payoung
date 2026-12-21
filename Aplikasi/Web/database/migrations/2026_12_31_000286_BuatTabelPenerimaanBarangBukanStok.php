<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-445: barang bukan stok dari nota belanja stok (D-444) dicatat sebagai transaksi kas & bank. Tabel ini
 * menautkannya ke belanja stoknya supaya tampil di detail belanja dan ikut dibalik saat belanja dibatalkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('PenerimaanBarangBukanStok', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkPenerimaanBarangBukanStokIdTenant')->restrictOnDelete();
            $tabel->foreignId('IdPenerimaanBarang')->constrained('PenerimaanBarang', 'Id', 'FkPenerimaanBarangBukanStokIdPenerimaanBarang')->restrictOnDelete();
            $tabel->foreignId('IdTransaksiKasBank')->constrained('TransaksiKasBank', 'Id', 'FkPenerimaanBarangBukanStokIdTransaksiKasBank')->restrictOnDelete();
            $tabel->string('Nama', 150);
            $tabel->unsignedSmallInteger('Urutan');
            $tabel->WaktuStandar();
            $tabel->index(['IdTenant', 'IdPenerimaanBarang'], 'IdxPenerimaanBarangBukanStokIdTenantIdPenerimaanBarang');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('PenerimaanBarangBukanStok');
    }
};
