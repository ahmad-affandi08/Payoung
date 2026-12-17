<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F-04 PR (D-436): permintaan pembelian juga memuat kebutuhan yang bukan produk stok (sabun, tisu, gas, servis).
 * Baris bebas = `IdProduk` kosong, dengan kategori biaya (`IdKategoriKas`) yang menentukan akun bebannya. Realisasinya
 * dicatat sebagai transaksi kas & bank (`IdTransaksiKasBank`) lengkap dengan nominal nota (`Realisasi`).
 * Izin `pembelian.permintaan.buat` dipisah dari `pembelian.kelola` supaya bar dan dapur bisa meminta tanpa melihat
 * pembelian, dan diberikan ke peran yang sekarang bisa berjualan atau mengambil pesanan meja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PermintaanPembelianDetail', function (Blueprint $tabel): void {
            $tabel->unsignedBigInteger('IdProduk')->nullable()->change();
            $tabel->foreignId('IdKategoriKas')->nullable()->after('IdProduk')->constrained('KategoriKas', 'Id', 'FkPermintaanPembelianDetailIdKategoriKas')->restrictOnDelete();
            $tabel->foreignId('IdTransaksiKasBank')->nullable()->after('HargaPerkiraan')->constrained('TransaksiKasBank', 'Id', 'FkPermintaanPembelianDetailIdTransaksiKasBank')->restrictOnDelete();
            $tabel->decimal('Realisasi', 18, 2)->nullable()->after('IdTransaksiKasBank');
            $tabel->unsignedBigInteger('DibeliOleh')->nullable()->after('Realisasi');
            $tabel->timestamp('DibeliPada')->nullable()->after('DibeliOleh');
        });

        DB::table('PeranIzin')->insertUsing(
            ['IdTenant', 'IdPeran', 'KunciIzin'],
            DB::table('PeranIzin', 'Sumber')
                ->select(['Sumber.IdTenant', 'Sumber.IdPeran'])
                ->selectRaw("'pembelian.permintaan.buat'")
                ->whereIn('Sumber.KunciIzin', ['penjualan.buat', 'pesanan.meja.catat'])
                ->groupBy('Sumber.IdTenant', 'Sumber.IdPeran')
                ->whereNotExists(fn (Builder $kueri) => $kueri->from('PeranIzin', 'Ada')
                    ->whereColumn('Ada.IdPeran', 'Sumber.IdPeran')
                    ->where('Ada.KunciIzin', 'pembelian.permintaan.buat')),
        );
    }

    public function down(): void
    {
        DB::table('PeranIzin')->where('KunciIzin', 'pembelian.permintaan.buat')->delete();
        DB::table('PermintaanPembelianDetail')->whereNull('IdProduk')->delete();

        Schema::table('PermintaanPembelianDetail', function (Blueprint $tabel): void {
            $tabel->dropForeign('FkPermintaanPembelianDetailIdKategoriKas');
            $tabel->dropForeign('FkPermintaanPembelianDetailIdTransaksiKasBank');
            $tabel->dropColumn(['IdKategoriKas', 'IdTransaksiKasBank', 'Realisasi', 'DibeliOleh', 'DibeliPada']);
            $tabel->unsignedBigInteger('IdProduk')->nullable(false)->change();
        });
    }
};
