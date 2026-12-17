<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PGL-14 (D-433): nomor Faktur Pajak (NSFP) yang diterbitkan Coretax untuk tagihan langganan, dicatat Keuangan sesudah
 * berkas diunggah. Dibutuhkan nota kredit (retur) yang merujuk faktur asal. Tidak memengaruhi angka tagihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('TagihanLangganan', function (Blueprint $tabel): void {
            $tabel->string('NomorFakturPajak', 30)->nullable()->after('Total');
        });
    }

    public function down(): void
    {
        Schema::table('TagihanLangganan', function (Blueprint $tabel): void {
            $tabel->dropColumn('NomorFakturPajak');
        });
    }
};
