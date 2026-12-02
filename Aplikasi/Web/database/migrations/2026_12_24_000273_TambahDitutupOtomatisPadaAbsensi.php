<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 (D-349), tahap expand: kapan sistem menutup absensi yang lupa keluar. `Absensi.KeluarPada` tetap jam selesai jadwal
 * (jam kerja tidak membengkak), sedangkan kolom ini memberi tahu karyawan yang masih bekerja sampai kapan ia boleh absen
 * pulang susulan. Data lama kosong: tidak ada jendela susulan untuk catatan yang sudah lama ditutup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Absensi', function (Blueprint $tabel): void {
            $tabel->timestamp('DitutupOtomatisPada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('Absensi', function (Blueprint $tabel): void {
            $tabel->dropColumn('DitutupOtomatisPada');
        });
    }
};
