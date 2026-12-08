<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 rekap gaji tahap 1 (D-376), tahap expand:
 * - `TunjanganKaryawan`: tunjangan tetap per karyawan (jabatan, transport, makan), `Tetap` per siklus atau `PerHariMasuk`.
 * - `Karyawan.TanggalMulaiKerja`/`TanggalBerhentiKerja`: dasar prorata gaji pokok & tunjangan tetap per hari kalender.
 * - `RekapGajiBaris.Tunjangan` + `RincianTunjangan` (salinan saat draf dibuat) + `HariProrata` (null = penuh).
 * - `RekapGaji.DisetujuiOleh`/`DisetujuiPada`: rekap wajib disetujui sebelum dibayar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('TunjanganKaryawan', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkTunjanganKaryawanIdTenant')->restrictOnDelete();
            $tabel->foreignId('IdKaryawan')->constrained('Karyawan', 'Id', 'FkTunjanganKaryawanIdKaryawan')->restrictOnDelete();
            $tabel->string('Nama', 80);
            $tabel->string('Dasar', 15);
            $tabel->decimal('Jumlah', 18, 2);
            $tabel->unsignedTinyInteger('Urutan')->default(0);
            $tabel->WaktuStandar();
            $tabel->index(['IdTenant', 'IdKaryawan'], 'IdxTunjanganKaryawanIdTenantIdKaryawan');
        });

        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->date('TanggalMulaiKerja')->nullable();
            $tabel->date('TanggalBerhentiKerja')->nullable();
        });

        Schema::table('RekapGajiBaris', function (Blueprint $tabel): void {
            $tabel->decimal('Tunjangan', 18, 2)->default(0);
            $tabel->json('RincianTunjangan')->nullable();
            $tabel->unsignedTinyInteger('HariProrata')->nullable();
        });

        Schema::table('RekapGaji', function (Blueprint $tabel): void {
            $tabel->foreignId('DisetujuiOleh')->nullable()->constrained('Pengguna', 'Id', 'FkRekapGajiDisetujuiOleh')->restrictOnDelete();
            $tabel->timestamp('DisetujuiPada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('RekapGaji', function (Blueprint $tabel): void {
            $tabel->dropForeign('FkRekapGajiDisetujuiOleh');
            $tabel->dropColumn(['DisetujuiOleh', 'DisetujuiPada']);
        });

        Schema::table('RekapGajiBaris', function (Blueprint $tabel): void {
            $tabel->dropColumn(['Tunjangan', 'RincianTunjangan', 'HariProrata']);
        });

        Schema::table('Karyawan', function (Blueprint $tabel): void {
            $tabel->dropColumn(['TanggalMulaiKerja', 'TanggalBerhentiKerja']);
        });

        Schema::dropIfExists('TunjanganKaryawan');
    }
};
