<?php

declare(strict_types=1);

namespace App\Http\Perantara;

use App\Domain\Akuntansi\Layanan\PenyusunBukuPemasukanPengeluaran as Buku;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Bersama\Unduhan\Aksi\AntrekanBerkasUnduhan;
use App\Domain\Bersama\Unduhan\Aksi\ProsesBerkasUnduhan;
use App\Domain\Bersama\Unduhan\Layanan\BatasEksporLaporan;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Http\Respons\PenyajiLaporan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ekspor laporan besar lewat Pusat Unduhan (D-124): bila rute ekspor dipanggil dengan `?latarbelakang=1` (Excel atau
 * CSV), peminta langsung dialihkan ke halaman Pusat Unduhan, sedangkan penangan ekspor yang sebenarnya dijalankan
 * setelah respons dikirim (fase `terminating`) dengan batas baris yang lebih besar. Berkas hasilnya diunduh dari sana.
 *
 * Dipasang di tingkat rute SETELAH middleware izin & cakupan outlet, sehingga otorisasi sudah diperiksa sebelum apa pun
 * ditunda, dan penangan yang ditunda berjalan dengan pengguna, tenant, dan saringan yang sama dengan permintaan aslinya.
 * Cetak dan PDF tidak didukung di latar belakang (cetak dirender peramban, PDF dibatasi 1.500 baris) dan jatuh ke perilaku biasa.
 */
final class EksporDiLatarBelakang
{
    public function __construct(
        private readonly AntrekanBerkasUnduhan $antrekan,
        private readonly ProsesBerkasUnduhan $proses,
        private readonly AksesPengguna $akses,
        private readonly KonteksTenant $konteks,
    ) {}

    public function handle(Request $permintaan, Closure $lanjut): Response
    {
        $format = PenyajiLaporan::AmbilFormat($permintaan);

        if (! $permintaan->isMethod('GET') || in_array($format, [PenyajiLaporan::FORMAT_CETAK, PenyajiLaporan::FORMAT_PDF], true)) {
            return $lanjut($permintaan);
        }

        if ($permintaan->boolean('latarbelakang')) {
            return $this->AntrekanKePusatUnduhan($permintaan, $lanjut, $format);
        }

        // D-430: ekspor langsung yang terpotong batas baris diganti ekspor lengkap di Pusat Unduhan.
        $respons = $lanjut($permintaan);

        return app(BatasEksporLaporan::class)->CekTerpotong() ? $this->AntrekanKePusatUnduhan($permintaan, $lanjut, $format) : $respons;
    }

    private function AntrekanKePusatUnduhan(Request $permintaan, Closure $lanjut, string $format): Response
    {
        $pelaku = $permintaan->user();
        abort_if($pelaku === null, 403);

        try {
            $berkas = $this->antrekan->Jalankan((int) $pelaku->getAuthIdentifier(), $format, $this->JudulAwal($permintaan), [...$this->IzinRute($permintaan), ...$this->IzinLembar($permintaan, (int) $pelaku->getAuthIdentifier())]);
        } catch (PelanggaranAturanBisnis $galat) {
            return redirect()->route('kelola.unduhan.daftar')->withErrors(['Umum' => $galat->getMessage()]);
        }

        // Satu kali saja: pada proses yang melayani banyak permintaan (Octane, test), callback `terminating` yang
        // terdaftar tetap ikut dijalankan di akhir permintaan berikutnya.
        $sudahJalan = false;
        app()->terminating(function () use (&$sudahJalan, $berkas, $lanjut, $permintaan): void {
            if ($sudahJalan) {
                return;
            }

            $sudahJalan = true;
            $this->proses->Jalankan($berkas, fn (): Response => $lanjut($permintaan));
        });

        return redirect()->route('kelola.unduhan.daftar')->with('Kilat', 'Berkas sedang disiapkan. Halaman ini diperbarui otomatis. Unduh begitu statusnya Siap.');
    }

    /**
     * Kunci izin tenant yang dipasang rute ini lewat `WajibIzinTenant` (tiap butir boleh berisi alternatif `a|b`).
     *
     * @return list<string>
     */
    private function IzinRute(Request $permintaan): array
    {
        $awalan = WajibIzinTenant::class.':';
        $izin = [];

        foreach ($permintaan->route()?->gatherMiddleware() ?? [] as $perantara) {
            if (is_string($perantara) && str_starts_with($perantara, $awalan)) {
                $izin[] = substr($perantara, strlen($awalan));
            }
        }

        return $izin;
    }

    /**
     * Izin tambahan untuk lembar buku Excel yang memuat data sensitif (D-412). Lembar dilewati bila pembuatnya tidak
     * berizin, jadi izin hanya ditambahkan untuk lembar yang benar-benar ikut dibuat. Tanpa ini, berkas berisi
     * penggajian tetap bisa diunduh sesudah izin gaji pemiliknya dicabut, karena hanya izin rute yang diperiksa ulang.
     *
     * @return list<string>
     */
    private function IzinLembar(Request $permintaan, int $idPengguna): array
    {
        $diminta = $permintaan->query('lembar', []);
        $idTenant = $this->konteks->Ambil();

        if (! is_array($diminta) || $idTenant === null) {
            return [];
        }

        $peta = [
            Buku::KODE_PENGGAJIAN => IzinTenant::KaryawanGajiKelola,
            Buku::KODE_KOMISI => IzinTenant::KaryawanLihat,
            Buku::KODE_BAHAN_TERBUANG => IzinTenant::PersediaanLihat,
            Buku::KODE_REFUND => IzinTenant::LaporanPenjualanLihat,
            Buku::KODE_BELANJA_PER_NOTA => IzinTenant::PembelianKelola,
            Buku::KODE_STOK => IzinTenant::PersediaanLihat,
            Buku::KODE_PENJUALAN_PRODUK => IzinTenant::LaporanPenjualanLihat,
        ];
        $izin = [];

        // Pilihan dinormalkan seperti di kontroler: Laba rugi otomatis menyertakan lembar Stok.
        foreach (Buku::NormalkanPilihan(array_values(array_map('strval', $diminta))) as $kode) {
            $butir = $peta[$kode] ?? null;

            if ($butir !== null && $this->akses->CekIzin($idTenant, $idPengguna, $butir)) {
                $izin[$butir->value] = $butir->value;
            }
        }

        return array_values($izin);
    }

    /** "kelola.laporan.penjualan.ekspor" → "Laporan penjualan"; diganti nama berkas sebenarnya setelah selesai. */
    private function JudulAwal(Request $permintaan): string
    {
        $nama = (string) $permintaan->route()?->getName();
        $bagian = array_values(array_filter(explode('.', $nama), fn (string $b): bool => $b !== 'kelola' && $b !== 'ekspor'));

        return $bagian === [] ? 'Laporan' : ucfirst(str_replace('-', ' ', implode(' ', $bagian)));
    }
}
