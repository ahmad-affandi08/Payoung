<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 rekap gaji tahap 2a (D-380), tahap expand: iuran BPJS opsional.
 * - `TarifBpjs` (data master platform, tanpa tenant): persen iuran per program (Kesehatan, Jht, Jp, Jkk per tingkat risiko,
 *   Jkm) bagian pemberi kerja & pekerja, batas atas upah, bertanggal berlaku. Diisi dari `database/Data/TarifBpjsAwal.json`.
 * - `AturanGaji` (satu baris per tenant): saklar BPJS Kesehatan & Ketenagakerjaan (bawaan mati), program JHT/JP, tingkat
 *   risiko JKK.
 * - `Karyawan.IkutBpjsKesehatan`/`IkutBpjsKetenagakerjaan` (bawaan ikut; berlaku hanya bila saklar usaha menyala).
 * - `RekapGajiBaris.BpjsPekerja` (dipotong dari gaji), `BpjsPemberiKerja` (beban usaha), `RincianBpjs` (salinan per program).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('TarifBpjs', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->string('Program', 15);
            $tabel->string('TingkatRisiko', 15)->nullable();
            $tabel->decimal('PersenPemberiKerja', 9, 6);
            $tabel->decimal('PersenPekerja', 9, 6);
            $tabel->decimal('BatasUpah', 18, 2)->nullable();
            $tabel->date('BerlakuMulai');
            $tabel->string('DasarHukum', 200);
            $tabel->WaktuStandar();
            $tabel->unique(['Program', 'TingkatRisiko', 'BerlakuMulai'], 'UniqTarifBpjsProgramTingkatRisikoBerlakuMulai');
        });

        Schema::create('AturanGaji', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkAturanGajiIdTenant')->restrictOnDelete();
            $tabel->boolean('BpjsKesehatanAktif')->default(false);
            $tabel->boolean('BpjsKetenagakerjaanAktif')->default(false);
            $tabel->boolean('IkutJht')->default(true);
            $tabel->boolean('IkutJp')->default(true);
            $tabel->string('TingkatRisikoJkk', 15)->default('SangatRendah');
            $tabel->WaktuStandar();
            $tabel->unique(['IdTenant'], 'UniqAturanGajiIdTenant');
        });

        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->boolean('IkutBpjsKesehatan')->default(true);
            $tabel->boolean('IkutBpjsKetenagakerjaan')->default(true);
        });

        Schema::table('RekapGajiBaris', function (Blueprint $tabel): void {
            $tabel->decimal('BpjsPekerja', 18, 2)->default(0);
            $tabel->decimal('BpjsPemberiKerja', 18, 2)->default(0);
            $tabel->json('RincianBpjs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('RekapGajiBaris', function (Blueprint $tabel): void {
            $tabel->dropColumn(['BpjsPekerja', 'BpjsPemberiKerja', 'RincianBpjs']);
        });

        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->dropColumn(['IkutBpjsKesehatan', 'IkutBpjsKetenagakerjaan']);
        });

        Schema::dropIfExists('AturanGaji');
        Schema::dropIfExists('TarifBpjs');
    }
};
