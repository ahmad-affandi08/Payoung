<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jenis pesanan (v3.51) ikut disimpan di pesanan terbuka tanpa meja, supaya tidak hilang saat dibuka lagi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PesananTerbuka', function (Blueprint $tabel): void {
            $tabel->string('Kanal', 30)->nullable()->after('Label');
        });
    }

    public function down(): void
    {
        Schema::table('PesananTerbuka', function (Blueprint $tabel): void {
            $tabel->dropColumn('Kanal');
        });
    }
};
