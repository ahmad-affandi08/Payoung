<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PGL-23 (D-434): portal mitra eksternal `/mitra`. Mitra masuk tanpa kata sandi: kode 6 digit dikirim ke email mitra
 * (`KodeMasukMitra`, hanya HMAC, 10 menit, 5 percobaan), lalu sesi 7 hari lewat cookie (`SesiMitra`, hanya HMAC token,
 * bisa dicabut). Tabel milik platform, tanpa `IdTenant`: mitra tidak punya akses ke data tenant (BR-P12.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('KodeMasukMitra', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->foreignId('IdMitra')->constrained('Mitra', 'Id', 'FkKodeMasukMitraIdMitra')->restrictOnDelete();
            $tabel->char('HashKode', 64);
            $tabel->unsignedTinyInteger('Percobaan')->default(0);
            $tabel->timestamp('KedaluwarsaPada');
            $tabel->timestamp('DipakaiPada')->nullable();
            $tabel->WaktuStandar();
            $tabel->index(['IdMitra', 'DibuatPada'], 'IdxKodeMasukMitraIdMitraDibuatPada');
        });

        Schema::create('SesiMitra', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->foreignId('IdMitra')->constrained('Mitra', 'Id', 'FkSesiMitraIdMitra')->restrictOnDelete();
            $tabel->char('HashToken', 64);
            $tabel->timestamp('KedaluwarsaPada');
            $tabel->timestamp('DicabutPada')->nullable();
            $tabel->WaktuStandar();
            $tabel->unique('HashToken', 'UniqSesiMitraHashToken');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('SesiMitra');
        Schema::dropIfExists('KodeMasukMitra');
    }
};
