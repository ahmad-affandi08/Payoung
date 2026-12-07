<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 (D-369), tahap expand: libur dalam jadwal kerja.
 * - `Karyawan.HariLibur`: hari libur tetap mingguan yang diatur pengelola, daftar hari ke (1 = Senin … 7 = Minggu) dalam
 *   JSON. Null = tanpa libur tetap (data lama).
 * - `AturanKehadiran.LiburMinimalPerMinggu`: paling sedikit berapa hari libur seminggu (null = tidak dipakai). Bawaan 1
 *   hari, sesuai istirahat mingguan UU Ketenagakerjaan untuk 6 hari kerja. Dipatuhi susun otomatis dan jadi peringatan di
 *   kisi jadwal, tidak memblokir jadwal yang disusun tangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->json('HariLibur')->nullable();
        });

        Schema::table('AturanKehadiran', function (Blueprint $tabel): void {
            $tabel->unsignedTinyInteger('LiburMinimalPerMinggu')->nullable()->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('AturanKehadiran', function (Blueprint $tabel): void {
            $tabel->dropColumn('LiburMinimalPerMinggu');
        });

        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->dropColumn('HariLibur');
        });
    }
};
