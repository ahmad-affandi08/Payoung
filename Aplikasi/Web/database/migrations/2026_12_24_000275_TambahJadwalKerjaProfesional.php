<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F-18 (D-361), tahap expand: jadwal kerja setara aplikasi penjadwalan besar.
 * - `AturanKehadiran`: batas jam kerja seminggu dan jeda istirahat minimal antar shift (peringatan, bukan blokir),
 *   saklar jadwal perlu diterbitkan (bawaan mati: perilaku lama), target biaya staf terhadap penjualan, dan berapa
 *   transaksi yang sanggup dilayani satu staf per jam (dasar saran jumlah staf).
 * - `JadwalKerja`: draf (belum terlihat karyawan) dan konfirmasi karyawan (terima/tolak beserta alasan).
 * - `KetersediaanKaryawan`: jam rutin mingguan saat karyawan tidak bisa bekerja.
 * - `ShiftTerbuka`: shift kosong di sebuah outlet yang bisa diambil karyawan lalu disetujui pengelola.
 * Data lama: semua jadwal tetap terbit dan tanpa konfirmasi, sehingga perilaku tenant berjalan tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('AturanKehadiran', function (Blueprint $tabel): void {
            $tabel->unsignedSmallInteger('BatasJamMingguan')->nullable()->default(40);
            $tabel->unsignedTinyInteger('JedaIstirahatMinimalJam')->nullable()->default(8);
            $tabel->boolean('JadwalPerluTerbit')->default(false);
            $tabel->decimal('TargetPersenBiayaStaf', 5, 2)->nullable();
            $tabel->unsignedSmallInteger('TransaksiPerStafPerJam')->nullable();
        });

        Schema::table('JadwalKerja', function (Blueprint $tabel): void {
            $tabel->boolean('Draf')->default(false);
            $tabel->string('Konfirmasi', 10)->nullable();
            $tabel->string('AlasanTolak', 200)->nullable();
            $tabel->timestamp('DikonfirmasiPada')->nullable();
        });

        Schema::create('KetersediaanKaryawan', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->UuidPublik();
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkKetersediaanKaryawanIdTenant')->restrictOnDelete();
            $tabel->foreignId('IdKaryawan')->constrained('Karyawan', 'Id', 'FkKetersediaanKaryawanIdKaryawan')->cascadeOnDelete();
            $tabel->unsignedTinyInteger('HariKe');
            $tabel->string('JamMulai', 5)->nullable();
            $tabel->string('JamSelesai', 5)->nullable();
            $tabel->string('Catatan', 120)->nullable();
            $tabel->WaktuStandar();
            $tabel->index(['IdTenant', 'IdKaryawan', 'HariKe'], 'IdxKetersediaanKaryawanIdTenantIdKaryawanHariKe');
        });

        Schema::create('ShiftTerbuka', function (Blueprint $tabel): void {
            $tabel->id('Id');
            $tabel->UuidPublik();
            $tabel->foreignId('IdTenant')->constrained('Tenant', 'Id', 'FkShiftTerbukaIdTenant')->restrictOnDelete();
            $tabel->foreignId('IdOutlet')->constrained('Outlet', 'Id', 'FkShiftTerbukaIdOutlet')->restrictOnDelete();
            $tabel->foreignId('IdShiftKerja')->nullable()->constrained('ShiftKerja', 'Id', 'FkShiftTerbukaIdShiftKerja')->nullOnDelete();
            $tabel->date('Tanggal');
            $tabel->string('JamMulai', 5);
            $tabel->string('JamSelesai', 5);
            $tabel->string('Catatan', 200)->nullable();
            $tabel->string('Status', 12);
            $tabel->foreignId('IdKaryawanPengaju')->nullable()->constrained('Karyawan', 'Id', 'FkShiftTerbukaIdKaryawanPengaju')->restrictOnDelete();
            $tabel->timestamp('DiajukanPada')->nullable();
            $tabel->foreignId('IdJadwalKerja')->nullable()->constrained('JadwalKerja', 'Id', 'FkShiftTerbukaIdJadwalKerja')->nullOnDelete();
            $tabel->foreignId('DibuatOleh')->nullable()->constrained('Pengguna', 'Id', 'FkShiftTerbukaDibuatOleh')->restrictOnDelete();
            $tabel->foreignId('DiputuskanOleh')->nullable()->constrained('Pengguna', 'Id', 'FkShiftTerbukaDiputuskanOleh')->restrictOnDelete();
            $tabel->timestamp('DiputuskanPada')->nullable();
            $tabel->WaktuStandar();
            $tabel->index(['IdTenant', 'IdOutlet', 'Tanggal'], 'IdxShiftTerbukaIdTenantIdOutletTanggal');
            $tabel->index(['IdTenant', 'Status'], 'IdxShiftTerbukaIdTenantStatus');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ShiftTerbuka');
        Schema::dropIfExists('KetersediaanKaryawan');

        Schema::table('JadwalKerja', function (Blueprint $tabel): void {
            $tabel->dropColumn(['Draf', 'Konfirmasi', 'AlasanTolak', 'DikonfirmasiPada']);
        });

        Schema::table('AturanKehadiran', function (Blueprint $tabel): void {
            $tabel->dropColumn(['BatasJamMingguan', 'JedaIstirahatMinimalJam', 'JadwalPerluTerbit', 'TargetPersenBiayaStaf', 'TransaksiPerStafPerJam']);
        });
    }
};
