<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Tenant\Kueri\SumberFiturTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as TestCaseDasar;
use Illuminate\Routing\Events\Routing;
use RuntimeException;
use Symfony\Component\Process\Process;

abstract class TestCase extends TestCaseDasar
{
    /**
     * D-35: edisi aplikasi untuk test berikutnya (null = bawaan `Saas`). Edisi menentukan rute & jadwal yang
     * didaftarkan saat aplikasi dibuat, jadi dipasang ke lingkungan sebelum `parent::setUp()` membuat aplikasi;
     * berkas test edisi Lisensi mengaturnya di `beforeAll` dan mengembalikannya di `afterAll`.
     */
    public static ?string $edisiUji = null;

    protected function setUp(): void
    {
        // Selalu diisi eksplisit (bukan dihapus) agar `EDISI` di `.env` lokal pengembang tidak ikut terbaca test.
        $edisi = self::$edisiUji ?? 'Saas';
        putenv('EDISI='.$edisi);
        $_ENV['EDISI'] = $_SERVER['EDISI'] = $edisi;
        $this->JalankanMigrasiBertambah();

        parent::setUp();
        // Test HTTP tidak bergantung pada aset Vite yang sudah di-build (CI tidak menjalankan `npm run build` di job PHP).
        $this->withoutVite();
        // Inertia SSR memanggil server dev lewat HTTP bila `public/hot` ada (sisa `npm run dev` di mesin pengembang).
        // Panggilan itu tercatat oleh `Http::fake` dan merusak `Http::assertNothingSent`; hasil test tidak boleh bergantung
        // pada keadaan mesin.
        config(['inertia.ssr.enabled' => false]);

        // Ingatan fitur tenant (`SumberFiturTenant`) dan izin (`AksesPengguna`) hidup selama satu permintaan di produksi. Satu test memakai satu
        // aplikasi untuk banyak permintaan HTTP, jadi ingatan dikosongkan di awal setiap permintaan agar perilakunya sama.
        $this->app->make('events')->listen(Routing::class, function (): void {
            $this->app->make(SumberFiturTenant::class)->Lupakan();
            $this->app->make(AksesPengguna::class)->Lupakan();
        });
    }

    /**
     * Mesin pengembang (`TES_MIGRASI_BERTAMBAH=1` di `phpunit.lokal.xml`): database test yang sudah termigrasi tidak
     * dibangun ulang dari ratusan migrasi tiap kali Pest dijalankan. Sekali per proses `migrate` biasa dijalankan (migrasi
     * baru tetap diterapkan), lalu `RefreshDatabase` dianggap sudah bermigrasi sehingga hanya membungkus tiap test dengan
     * transaksi. Tanpa penanda (CI) perilakunya tetap `migrate:fresh` bawaan.
     */
    private function JalankanMigrasiBertambah(): void
    {
        if (RefreshDatabaseState::$migrated
            || ! filter_var(getenv('TES_MIGRASI_BERTAMBAH'), FILTER_VALIDATE_BOOL)
            || ! in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            return;
        }

        // Proses terpisah karena aplikasi test belum dibuat. Variabel lingkungan PHPUnit (database test) diwarisi.
        $proses = new Process([PHP_BINARY, dirname(__DIR__).'/artisan', 'migrate', '--force', '--no-interaction']);
        $proses->setTimeout(null)->run();

        if (! $proses->isSuccessful()) {
            throw new RuntimeException('Migrasi database test gagal: '.$proses->getErrorOutput().$proses->getOutput());
        }

        RefreshDatabaseState::$migrated = true;
    }
}
