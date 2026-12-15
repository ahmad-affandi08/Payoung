<?php

declare(strict_types=1);

namespace App\Domain\Bersama\Laporan;

use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Tenant\Kueri\RingkasanTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Nama berkas unduhan yang rapi dan terbaca (D-414): "Judul - Usaha - Periode.ext", mis.
 * `Rekap Kehadiran Karyawan - Brewland Coffee - 01 Okt s.d. 31 Okt 2026.xlsx`. Satu pembuat untuk semua jalur unduhan
 * supaya aturannya tidak bercabang. Huruf bukan ASCII dilipat dan karakter terlarang dibuang, jadi aman di semua sistem
 * operasi dan header HTTP (`filename="…"`).
 */
final class NamaBerkasUnduhan
{
    private const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const BULAN_PENUH = ['Januari' => 'Jan', 'Februari' => 'Feb', 'Maret' => 'Mar', 'April' => 'Apr', 'Mei' => 'Mei', 'Juni' => 'Jun', 'Juli' => 'Jul', 'Agustus' => 'Agu', 'September' => 'Sep', 'Oktober' => 'Okt', 'November' => 'Nov', 'Desember' => 'Des'];

    private const CAKUPAN_UMUM = ['', 'Semua Outlet', 'Outlet yang Anda kelola'];

    private const MAKS_PANJANG = 140;

    /** Nama dasar (tanpa ekstensi) laporan templat D-43: judul, outlet atau usaha, lalu periode. */
    public static function DariDefinisi(DefinisiLaporan $d): string
    {
        $tempat = in_array($d->cakupan, self::CAKUPAN_UMUM, true) ? $d->namaUsaha : $d->cakupan;

        return self::Susun($d->judul, $tempat, self::Periode($d));
    }

    /** Gabungkan bagian dengan " - ", bersihkan tiap bagian, lewati yang kosong. */
    public static function Susun(string ...$bagian): string
    {
        $bersih = array_values(array_filter(array_map(self::Bersihkan(...), $bagian), fn (string $b): bool => $b !== ''));
        $nama = implode(' - ', $bersih);

        return $nama === '' ? 'Laporan' : rtrim(mb_substr($nama, 0, self::MAKS_PANJANG), ' .-');
    }

    /** Tanggal pendek untuk nama berkas: `15 Des 2026`. */
    public static function Tanggal(\DateTimeInterface $waktu): string
    {
        return $waktu->format('d').' '.self::BULAN[(int) $waktu->format('n')].' '.$waktu->format('Y');
    }

    /** Periode laporan: dari saringan `Periode` atau `Per tanggal`, bila tidak ada tanggal laporan dibuat. */
    public static function Periode(DefinisiLaporan $d): string
    {
        foreach ($d->saringan as [$label, $nilai]) {
            if (str_starts_with($label, 'Periode') && trim($nilai) !== '' && $nilai !== '-') {
                return self::Ringkas($nilai);
            }

            if ($label === 'Per tanggal' && trim($nilai) !== '') {
                return 'Per '.self::Ringkas($nilai);
            }
        }

        $waktu = CarbonImmutable::instance($d->dibuatPada ?? new \DateTimeImmutable('now'))->setTimezone($d->zonaWaktu);

        return 'Dibuat '.self::Tanggal($waktu);
    }

    /** "01 Oktober 2026 - 31 Oktober 2026" menjadi "01 Okt s.d. 31 Okt 2026", "20/10/2026" menjadi "20 Okt 2026". */
    public static function Ringkas(string $label): string
    {
        $teks = preg_replace_callback('#\b(\d{2})/(\d{2})/(\d{4})\b#', fn (array $m): string => $m[1].' '.(self::BULAN[(int) $m[2]] ?? $m[2]).' '.$m[3], $label) ?? $label;
        $teks = preg_replace_callback('#\b(\d{4})-(\d{2})-(\d{2})\b#', fn (array $m): string => $m[3].' '.(self::BULAN[(int) $m[2]] ?? $m[2]).' '.$m[1], $teks) ?? $teks;
        $teks = str_replace(array_keys(self::BULAN_PENUH), array_values(self::BULAN_PENUH), $teks);
        $teks = str_replace(' - ', ' s.d. ', $teks);

        // Tahun yang sama di kedua ujung cukup ditulis sekali: "01 Okt 2026 s.d. 31 Okt 2026" menjadi "01 Okt s.d. 31 Okt 2026".
        if (preg_match('/^(.*?) (\d{4}) s\.d\. (.+) (\d{4})$/', $teks, $m) === 1 && $m[2] === $m[4]) {
            return $m[1].' s.d. '.$m[3].' '.$m[4];
        }

        return $teks;
    }

    /**
     * Untuk jalur unduhan yang tidak punya `DefinisiLaporan` (templat impor, ekspor data, daftar konsol): mengubah nama
     * lama (`daftar-penjualan`, `TemplatImporPelanggan`, tanggal ISO) menjadi kata terbaca, lalu menambahkan nama usaha
     * dan `$periode` (bila kosong dan nama belum memuat tahun, tanggal hari ini).
     */
    public static function Rapikan(string $nama, string $periode = ''): string
    {
        if (! str_contains($nama, ' ')) {
            $nama = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $nama) ?? $nama;
            $nama = preg_replace_callback('#(\d{4})-(\d{2})-(\d{2})#', fn (array $m): string => ' '.$m[3].' '.(self::BULAN[(int) $m[2]] ?? $m[2]).' '.$m[1].' ', $nama) ?? $nama;
            $nama = ucwords(trim(preg_replace('/[\s_-]+/', ' ', $nama) ?? $nama));
        }

        $adaTahun = preg_match('/\b20\d{2}\b/', $nama.$periode) === 1;

        return self::Susun($nama, self::NamaUsahaSaatIni() ?? '', $periode !== '' || $adaTahun ? $periode : self::Tanggal(CarbonImmutable::now('Asia/Jakarta')));
    }

    /** Header `Content-Disposition` lampiran dengan nama berkas aman. */
    public static function Disposisi(string $nama, string $ekstensi): string
    {
        return 'attachment; filename="'.self::Susun($nama).'.'.preg_replace('/[^a-z0-9]/i', '', $ekstensi).'"';
    }

    private static function NamaUsahaSaatIni(): ?string
    {
        $id = app(KonteksTenant::class)->Ambil();

        return $id === null ? null : (app(RingkasanTenant::class)->Ambil([$id])[0]['Nama'] ?? null);
    }

    private static function Bersihkan(string $bagian): string
    {
        $bagian = str_replace([' | ', '&'], [' - ', 'dan'], $bagian);
        $bagian = Str::ascii($bagian);
        $bagian = preg_replace('#[\\\\/:*?"<>|;%\x00-\x1F]+#', ' ', $bagian) ?? $bagian;

        return trim(preg_replace('/\s+/', ' ', $bagian) ?? $bagian, ' .-');
    }
}
