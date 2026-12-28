<?php

declare(strict_types=1);

namespace App\Http\Respons;

use App\Domain\Bersama\Laporan\GambarLaporan;
use App\Domain\Bersama\Laporan\NamaBerkasUnduhan;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\UrlLogoPublik;
use App\Domain\Organisasi\Model\Outlet;
use App\Domain\Tenant\Kueri\PengaturanStrukTenant;
use App\Domain\Tenant\Layanan\PenyimpanLogoTenant;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Slip gaji (F-18, D-376, D-450) untuk keempat jalan masuknya: halaman Inertia, atau dengan `?format=pdf` berkas PDF yang
 * langsung diunduh (satu slip per halaman). Hak akses sudah diperiksa pemanggil, jadi isi PDF persis isi halamannya.
 */
final class ResponsSlipGaji
{
    /**
     * @param  array<string, mixed>  $props  `Rekap`, `Baris`, `Usaha` (lihat `PropsSlipGaji` di frontend)
     */
    public static function Kirim(Request $permintaan, string $halaman, array $props): SymfonyResponse
    {
        $pdf = $permintaan->query('format') === 'pdf';
        $props['Kop'] = self::SusunKop($props['Baris'], $pdf);

        if ($pdf) {
            return self::Pdf($props);
        }

        return Inertia::render($halaman, $props + ['UnduhPdf' => '?'.http_build_query([...$permintaan->query(), 'format' => 'pdf'])])->toResponse($permintaan);
    }

    /**
     * Alamat dan logo outlet tiap karyawan (D-460). Karyawan tanpa outlet memakai outlet pertama, sama dengan
     * `UrlLogoPublik`. Halaman menerima alamat gambar, PDF menerima gambarnya langsung karena tidak boleh mengambil URL.
     *
     * @param  list<array<string, mixed>>  $baris
     * @return array<string, array{Alamat: string|null, Logo: string|null}> per `UuidKaryawan`
     */
    private static function SusunKop(array $baris, bool $pdf): array
    {
        $idTenant = app(KonteksTenant::class)->Wajib();
        $outlet = Outlet::query()->orderBy('Id')->get(['Id', 'Alamat'])->keyBy('Id');
        $kop = [];
        $hasil = [];

        foreach (Karyawan::query()->whereIn('Uuid', array_column($baris, 'UuidKaryawan'))->pluck('IdOutlet', 'Uuid') as $uuid => $idOutlet) {
            $milik = $outlet->get($idOutlet) ?? $outlet->first();
            $hasil[$uuid] = $kop[$milik->Id ?? 0] ??= [
                'Alamat' => $milik?->Alamat,
                'Logo' => $pdf ? self::BacaLogo($idTenant, $milik?->Id) : app(UrlLogoPublik::class)->Ambil($idTenant, $milik?->Id),
            ];
        }

        return $hasil;
    }

    private static function BacaLogo(int $idTenant, ?int $idOutlet): ?string
    {
        $path = app(PengaturanStrukTenant::class)->AmbilPathLogoUsaha($idTenant, $idOutlet);
        $gambar = $path === null ? null : GambarLaporan::Siapkan(app(PenyimpanLogoTenant::class)->Baca($path), 176);

        return $gambar === null ? null : 'data:image/png;base64,'.base64_encode($gambar['Png']);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private static function Pdf(array $props): Response
    {
        $pilihan = new Options;
        $pilihan->set('isRemoteEnabled', false);
        $pilihan->set('isPhpEnabled', false);
        $pilihan->set('defaultFont', 'DejaVu Sans');
        // Huruf Lato didaftarkan dompdf ke folder ini sekali, lalu dipakai ulang (folder bawaannya di dalam vendor).
        File::ensureDirectoryExists(storage_path('app/huruf-pdf'));
        $pilihan->set('fontDir', storage_path('app/huruf-pdf'));
        $pilihan->set('fontCache', storage_path('app/huruf-pdf'));
        $pilihan->set('chroot', [resource_path('fonts')]);

        $pdf = new Dompdf($pilihan);
        $pdf->loadHtml(view('Karyawan.SlipGaji', $props)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        /** @var list<array{Nama: string, LabelPeriode: string}> $baris */
        $baris = $props['Baris'];
        /** @var array{LabelPeriode: string} $rekap */
        $rekap = $props['Rekap'];
        /** @var array{Nama: string|null} $usaha */
        $usaha = $props['Usaha'];
        $satu = count($baris) === 1 ? $baris[0] : null;
        $nama = NamaBerkasUnduhan::Susun('Slip Gaji'.($satu === null ? '' : ' '.$satu['Nama']), (string) $usaha['Nama'], $satu['LabelPeriode'] ?? $rekap['LabelPeriode']);

        return new Response((string) $pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => NamaBerkasUnduhan::Disposisi($nama, 'pdf'),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
