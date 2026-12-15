<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18: staf yang melayani ikut disimpan per baris pesanan meja (daftar Uuid karyawan), supaya komisinya tetap tercatat
 * saat pesanan dibayar, juga dari perangkat lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PesananTerbukaDetail', function (Blueprint $tabel): void {
            $tabel->json('Staf')->nullable()->after('Catatan');
        });
    }

    public function down(): void
    {
        Schema::table('PesananTerbukaDetail', function (Blueprint $tabel): void {
            $tabel->dropColumn('Staf');
        });
    }
};
