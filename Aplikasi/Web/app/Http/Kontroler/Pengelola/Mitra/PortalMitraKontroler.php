<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Pengelola\Mitra;

use App\Domain\Pengelola\Mitra\Aksi\MintaKodeMasukMitra;
use App\Domain\Pengelola\Mitra\Aksi\VerifikasiKodeMasukMitra;
use App\Domain\Pengelola\Mitra\Kueri\PortalMitra;
use App\Domain\Pengelola\Mitra\Layanan\SesiPortalMitra;
use App\Http\Kontroler\Kontroler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * PGL-23 portal mitra `/mitra` (P-12 langkah 6): masuk dengan kode email tanpa kata sandi, lalu lihat tenant rujukan,
 * komisi, pencairan, dan materi ajakan miliknya sendiri. Tanpa akses ke data tenant (BR-P12.3).
 */
final class PortalMitraKontroler extends Kontroler
{
    public function Tampilkan(Request $permintaan, SesiPortalMitra $sesi, PortalMitra $kueri): Response
    {
        $mitra = $sesi->Cari($permintaan->cookies->getString(SesiPortalMitra::NAMA_COOKIE));

        return Inertia::render('Publik/PortalMitra', [
            'Portal' => $mitra === null ? null : $kueri->Susun($mitra),
            'EmailKode' => $mitra === null ? $permintaan->session()->get('EmailKodeMitra') : null,
        ]);
    }

    public function MintaKode(Request $permintaan, MintaKodeMasukMitra $minta): RedirectResponse
    {
        $data = $permintaan->validate(['Email' => ['required', 'email', 'max:191']]);
        $minta->Jalankan($data['Email']);

        return redirect('/mitra')->with('EmailKodeMitra', $data['Email']);
    }

    public function Masuk(Request $permintaan, VerifikasiKodeMasukMitra $verifikasi): RedirectResponse
    {
        $data = $permintaan->validate(['Email' => ['required', 'email', 'max:191'], 'Kode' => ['required', 'string', 'max:10']]);
        $token = $verifikasi->Jalankan($data['Email'], $data['Kode']);

        return redirect('/mitra')->withCookie(self::BuatCookie($token, SesiPortalMitra::HARI_BERLAKU * 24 * 60));
    }

    public function Keluar(Request $permintaan, SesiPortalMitra $sesi): RedirectResponse
    {
        $sesi->Cabut($permintaan->cookies->getString(SesiPortalMitra::NAMA_COOKIE));

        return redirect('/mitra')->withCookie(self::BuatCookie('', -1));
    }

    /** HttpOnly, SameSite=Lax, hanya untuk jalur `/mitra`. */
    private static function BuatCookie(string $nilai, int $menit): Cookie
    {
        return cookie(SesiPortalMitra::NAMA_COOKIE, $nilai, $menit, '/mitra', null, (bool) config('session.secure'), true, false, 'lax');
    }
}
