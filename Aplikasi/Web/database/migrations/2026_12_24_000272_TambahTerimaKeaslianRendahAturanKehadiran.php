<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 absensi wajah (D-347), tahap expand: saklar tenant "terima wajah berskor keaslian rendah". Nyala (bawaan): absen
 * tetap diterima bila wajah cocok, hanya ditandai "perlu dicek" untuk pengelola. Mati: absen ditolak dengan petunjuk
 * mencari tempat lebih terang (perilaku ketat sebelumnya).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('AturanKehadiran', function (Blueprint $tabel): void {
            $tabel->boolean('TerimaKeaslianRendah')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('AturanKehadiran', function (Blueprint $tabel): void {
            $tabel->dropColumn('TerimaKeaslianRendah');
        });
    }
};
