<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 rekap gaji berperiode bebas & karyawan pilihan (D-454). Satu periode boleh punya beberapa rekap (karyawan
 * berbeda), jadi `Periode` tidak lagi unik per tenant. Yang mencegah bayar ganda adalah tanggal per karyawan:
 * `RekapGajiBaris.RentangDihitung` menyimpan tanggal yang benar-benar digaji bila sebagian rentang rekap sudah ada di
 * rekap lain (null = seluruh rentang rekap, berlaku juga bagi semua baris lama). `SemuaKaryawan` false = rekap untuk
 * karyawan pilihan, tidak dipakai sebagai acuan usulan periode berikutnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('RekapGaji', function (Blueprint $tabel): void {
            $tabel->boolean('SemuaKaryawan')->default(true);
            $tabel->index(['IdTenant', 'Periode'], 'IdxRekapGajiIdTenantPeriode');
        });

        Schema::table('RekapGaji', function (Blueprint $tabel): void {
            $tabel->dropUnique('UniqRekapGajiIdTenantPeriode');
        });

        Schema::table('RekapGajiBaris', function (Blueprint $tabel): void {
            $tabel->json('RentangDihitung')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('RekapGajiBaris', function (Blueprint $tabel): void {
            $tabel->dropColumn('RentangDihitung');
        });

        Schema::table('RekapGaji', function (Blueprint $tabel): void {
            $tabel->unique(['IdTenant', 'Periode'], 'UniqRekapGajiIdTenantPeriode');
        });

        Schema::table('RekapGaji', function (Blueprint $tabel): void {
            $tabel->dropIndex('IdxRekapGajiIdTenantPeriode');
            $tabel->dropColumn('SemuaKaryawan');
        });
    }
};
