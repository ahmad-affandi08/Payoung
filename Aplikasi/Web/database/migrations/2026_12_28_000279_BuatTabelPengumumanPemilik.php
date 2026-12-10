<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-391: pengumuman dari pemilik ke layar kasir semua outlet (dikirim dari Aplikasi Owner). Berbeda dari
 * `PengumumanPlatform` (data platform): milik satu tenant, masa tampil singkat, dicabut oleh pemilik. Tampil di banner
 * Ruang Kerja kasir lewat `konfigurasi-aplikasi.Pengumuman`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('PengumumanPemilik', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->UuidPublik();
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkPengumumanPemilikIdTenant')->restrictOnDelete();
            $tabel->foreignId('IdPengguna')->constrained('Pengguna', 'Id', 'FkPengumumanPemilikIdPengguna')->restrictOnDelete();
            $tabel->string('Judul', 80);
            $tabel->string('Isi', 500);
            $tabel->timestamp('TampilSampai');
            $tabel->timestamp('DicabutPada')->nullable();
            $tabel->WaktuStandar();
            $tabel->index(['IdTenant', 'DicabutPada', 'TampilSampai'], 'IdxPengumumanPemilikAktif');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('PengumumanPemilik');
    }
};
