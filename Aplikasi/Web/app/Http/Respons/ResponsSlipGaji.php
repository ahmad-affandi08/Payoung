<?php

declare(strict_types=1);

namespace App\Http\Respons;

use App\Domain\Bersama\Laporan\NamaBerkasUnduhan;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        if ($permintaan->query('format') === 'pdf') {
            return self::Pdf($props);
        }

        return Inertia::render($halaman, $props + ['UnduhPdf' => '?'.http_build_query([...$permintaan->query(), 'format' => 'pdf'])])->toResponse($permintaan);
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
