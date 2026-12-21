<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-446: satu belanja/penerimaan bisa punya sampai 5 foto nota. Lampiran pertama tetap di kolom `PathLampiran`
 * pada `PenerimaanBarang` (tidak ada yang berubah untuk dokumen lama), lampiran ke-2 s.d. ke-5 disimpan di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('PenerimaanBarangLampiran', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkPenerimaanBarangLampiranIdTenant')->restrictOnDelete();
            $tabel->foreignId('IdPenerimaanBarang')->constrained('PenerimaanBarang', 'Id', 'FkPenerimaanBarangLampiranIdPenerimaanBarang')->restrictOnDelete();
            $tabel->string('PathLampiran', 255);
            $tabel->string('NamaLampiran', 150);
            $tabel->string('MimeLampiran', 100);
            $tabel->unsignedInteger('UkuranLampiran');
            $tabel->unsignedSmallInteger('Urutan');
            $tabel->WaktuStandar();
            $tabel->index(['IdTenant', 'IdPenerimaanBarang'], 'IdxPenerimaanBarangLampiranIdTenantIdPenerimaanBarang');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('PenerimaanBarangLampiran');
    }
};
