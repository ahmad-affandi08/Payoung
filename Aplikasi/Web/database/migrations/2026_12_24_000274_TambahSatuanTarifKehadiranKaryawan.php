<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 (D-358): tarif lembur, potongan terlambat, dan potongan tidak masuk boleh diisi rupiah atau persen dari upah.
 * Data lama tetap rupiah (`Nominal`), jadi rekap gaji yang sudah ada tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->string('SatuanTarifLembur', 10)->default('Nominal');
            $tabel->string('SatuanPotonganTerlambat', 10)->default('Nominal');
            $tabel->string('SatuanPotonganTidakMasuk', 10)->default('Nominal');
        });
    }

    public function down(): void
    {
        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->dropColumn(['SatuanTarifLembur', 'SatuanPotonganTerlambat', 'SatuanPotonganTidakMasuk']);
        });
    }
};
