<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Pengelola\Tagihan;

use App\Domain\Bersama\Laporan\NamaBerkasUnduhan;
use App\Domain\Laporan\Layanan\PenulisCsvLaporan;
use App\Domain\Pengelola\Tagihan\Aksi\CatatNomorFakturPajakLangganan;
use App\Domain\Pengelola\Tagihan\Aksi\UbahIdentitasPajakPlatform;
use App\Domain\Pengelola\Tagihan\Layanan\PenyusunFakturPajakLangganan;
use App\Domain\Pengelola\Tagihan\Layanan\PenyusunNotaKreditLangganan;
use App\Domain\Pengelola\TimInternal\Enum\IzinPengelola;
use App\Domain\Penjualan\Layanan\PenulisXmlCoretax;
use App\Domain\Tenant\Layanan\PengaturanPenagihanPlatform;
use App\Domain\Tenant\Model\Tenant;
use App\Http\Kontroler\Kontroler;
use App\Http\Kontroler\Pengelola\PelakuPengelola;
use App\Http\Permintaan\Pengelola\Tagihan\IdentitasPajakPermintaan;
use App\Http\Permintaan\Pengelola\Tagihan\NomorFakturPajakLanggananPermintaan;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Faktur Pajak & nota kredit tagihan langganan (PGL-14, D-433, P-08 langkah 6): ekspor XML Coretax atas tagihan yang
 * dibayar pada suatu periode, pencatatan nomor Faktur Pajak, dan rekap nota kredit atas refund. Melihat dan mengunduh
 * untuk semua peran Tagihan, mencatat nomor untuk `tagihan.terbitkan`, identitas penjual untuk `tagihan.pengaturan`.
 */
final class FakturPajakLanggananKontroler extends Kontroler
{
    use PelakuPengelola;

    public function __construct(
        private readonly PenyusunFakturPajakLangganan $faktur,
        private readonly PenyusunNotaKreditLangganan $notaKredit,
        private readonly PengaturanPenagihanPlatform $pengaturan,
    ) {}

    public function Tampilkan(Request $permintaan): Response
    {
        [$dari, $sampai] = $this->BacaPeriode($permintaan);
        $hasil = $this->faktur->Susun($dari, $sampai);
        $siap = array_flip(array_map(fn ($f): string => $f->nomorFaktur, $hasil->faktur));
        $tagihan = $this->faktur->AmbilTagihan($dari, $sampai);
        $tenant = Tenant::query()->whereIn('Id', $tagihan->pluck('IdTenant')->unique()->all())->pluck('Nama', 'Id');
        $nota = $this->notaKredit->Susun($dari, $sampai);
        $pelaku = $this->AmbilPelaku();

        return Inertia::render('Pengelola/Tagihan/FakturPajak', [
            'Saring' => ['Dari' => $dari->toDateString(), 'Sampai' => $sampai->toDateString()],
            'Identitas' => $this->pengaturan->IdentitasPajak(),
            'BolehUbahIdentitas' => $pelaku->PunyaIzin(IzinPengelola::TagihanPengaturan),
            'BolehCatatNomor' => $pelaku->PunyaIzin(IzinPengelola::TagihanTerbitkan),
            'Ringkasan' => $hasil->KeRingkasan(),
            'Tagihan' => $tagihan->map(fn ($t): array => [
                'Uuid' => $t->Uuid,
                'Nomor' => $t->Nomor,
                'NamaTenant' => $tenant->get($t->IdTenant, ''),
                'DibayarPada' => $t->DibayarPada?->toIso8601String(),
                'Status' => $t->Status->value,
                'Dpp' => $t->DasarPengenaanPajak,
                'Ppn' => $t->JumlahPpn,
                'NomorFakturPajak' => $t->NomorFakturPajak,
                'Siap' => isset($siap[$t->Nomor]),
                'Masalah' => $hasil->masalahFaktur[$t->Nomor] ?? [],
            ])->values()->all(),
            'NotaKredit' => ['Jumlah' => count($nota['Baris']), 'TotalDpp' => $nota['TotalDpp'], 'TotalPpn' => $nota['TotalPpn'], 'Masalah' => $nota['Masalah']],
        ]);
    }

    public function UnduhXml(Request $permintaan, PenulisXmlCoretax $penulis): SymfonyResponse
    {
        [$dari, $sampai] = $this->BacaPeriode($permintaan);
        $hasil = $this->faktur->Susun($dari, $sampai);

        if (! $hasil->BisaDiekspor()) {
            abort(422, $hasil->masalahUmum[0] ?? 'Tidak ada Faktur Pajak yang siap diekspor pada periode ini.');
        }

        return response($penulis->Tulis($hasil), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => NamaBerkasUnduhan::Disposisi(NamaBerkasUnduhan::Rapikan('Faktur Pajak Langganan', NamaBerkasUnduhan::Ringkas($dari->toDateString().' - '.$sampai->toDateString())), 'xml'),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function UnduhNotaKredit(Request $permintaan): SymfonyResponse
    {
        [$dari, $sampai] = $this->BacaPeriode($permintaan);
        $nota = $this->notaKredit->Susun($dari, $sampai);

        if ($nota['Baris'] === []) {
            abort(422, $nota['Masalah'][0]['Alasan'] ?? 'Tidak ada nota kredit yang siap pada periode ini.');
        }

        return PenulisCsvLaporan::Alirkan(
            'Nota Kredit Langganan '.NamaBerkasUnduhan::Ringkas($dari->toDateString().' - '.$sampai->toDateString()),
            array_keys($nota['Baris'][0]),
            array_map(fn (array $baris): array => array_values($baris), $nota['Baris']),
        );
    }

    public function CatatNomor(string $tagihan, NomorFakturPajakLanggananPermintaan $permintaan, CatatNomorFakturPajakLangganan $catat): RedirectResponse
    {
        $hasil = $catat->Jalankan($this->AmbilPelaku(), $tagihan, $permintaan->validated('NomorFakturPajak'));

        return back()->with('Kilat', $hasil->NomorFakturPajak === null ? "Nomor Faktur Pajak tagihan {$hasil->Nomor} dikosongkan." : "Nomor Faktur Pajak tagihan {$hasil->Nomor} dicatat.");
    }

    public function SimpanIdentitas(IdentitasPajakPermintaan $permintaan, UbahIdentitasPajakPlatform $ubah): RedirectResponse
    {
        $ubah->Jalankan(
            $this->AmbilPelaku(),
            $permintaan->string('Nama')->toString(),
            $permintaan->string('Npwp')->toString(),
            $permintaan->string('Alamat')->toString(),
            $permintaan->string('Alasan')->trim()->toString(),
        );

        return back()->with('Kilat', 'Identitas pajak penjual disimpan. Berlaku untuk berkas yang diekspor sesudah ini.');
    }

    /**
     * Periode bawaan bulan berjalan (WIB), rentang paling panjang 366 hari.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function BacaPeriode(Request $permintaan): array
    {
        $hariIni = CarbonImmutable::now(PenyusunFakturPajakLangganan::ZONA)->startOfDay();
        $sampai = self::BacaTanggal($permintaan->query('sampai')) ?? $hariIni;
        $dari = self::BacaTanggal($permintaan->query('dari')) ?? $sampai->startOfMonth();

        if ($dari->greaterThan($sampai) || $dari->diffInDays($sampai) > 366) {
            $dari = $sampai->startOfMonth();
        }

        return [$dari, $sampai];
    }

    private static function BacaTanggal(mixed $nilai): ?CarbonImmutable
    {
        if (! is_string($nilai) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) !== 1) {
            return null;
        }

        $tanggal = CarbonImmutable::createFromFormat('!Y-m-d', $nilai, PenyusunFakturPajakLangganan::ZONA);

        return $tanggal instanceof CarbonImmutable && $tanggal->toDateString() === $nilai ? $tanggal : null;
    }
}
