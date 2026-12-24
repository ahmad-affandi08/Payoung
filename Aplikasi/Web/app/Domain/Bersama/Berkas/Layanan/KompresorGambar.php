<?php

declare(strict_types=1);

namespace App\Domain\Bersama\Berkas\Layanan;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * D-446: semua unggahan gambar dikecilkan sebelum disimpan. Foto ponsel 3-5 MB menjadi puluhan sampai ratusan KB
 * (sisi terpanjang dibatasi, dikodekan ulang JPEG, metadata EXIF terbuang, orientasi EXIF diterapkan dulu supaya
 * foto tidak berputar). Berkas yang bukan JPG/PNG/WebP (mis. PDF), gambar raksasa, atau hasil yang tidak lebih kecil
 * dari aslinya disimpan apa adanya. `PertahankanAlpha` untuk logo & gambar bertransparansi (hasil PNG).
 */
final class KompresorGambar
{
    public const SISI_DOKUMEN = 1600;

    public const KUALITAS_DOKUMEN = 80;

    /** Batas piksel sebelum didekode (GD memakai sekitar 4 byte per piksel). */
    private const PIKSEL_MAKSIMAL = 25_000_000;

    /**
     * @return array{Isi: string, Ekstensi: string, Mime: string, Ukuran: int, Dikompres: bool}
     */
    public function Olah(UploadedFile $berkas, int $sisiMaksimal = self::SISI_DOKUMEN, int $kualitas = self::KUALITAS_DOKUMEN, bool $pertahankanAlpha = false): array
    {
        $asli = (string) file_get_contents((string) $berkas->getRealPath());
        $hasil = $this->Kompres($asli, $sisiMaksimal, $kualitas, $pertahankanAlpha);

        if ($hasil !== null) {
            return [...$hasil, 'Ukuran' => strlen($hasil['Isi']), 'Dikompres' => true];
        }

        return [
            'Isi' => $asli,
            'Ekstensi' => Str::lower($berkas->guessExtension() ?? $berkas->getClientOriginalExtension()),
            'Mime' => (string) $berkas->getMimeType(),
            'Ukuran' => strlen($asli),
            'Dikompres' => false,
        ];
    }

    /** Nama tampilan berkas yang sudah dikodekan ulang: ekstensi mengikuti hasilnya (nota.png menjadi nota.jpg). */
    public static function NamaBaru(string $namaAsli, bool $dikompres, string $ekstensi): string
    {
        $nama = Str::limit(basename($namaAsli), 150, '');

        return $dikompres ? Str::limit(pathinfo($nama, PATHINFO_FILENAME), 140, '').'.'.$ekstensi : $nama;
    }

    /**
     * `$wajibKodekanUlang` = metadata berkas asli (lokasi GPS) tidak boleh tersimpan: hasil dipakai walau tidak lebih kecil,
     * dan null berarti gambar tidak bisa diolah.
     *
     * @return array{Isi: string, Ekstensi: string, Mime: string}|null null = simpan berkas asli
     */
    public function Kompres(string $asli, int $sisiMaksimal, int $kualitas, bool $pertahankanAlpha, bool $wajibKodekanUlang = false): ?array
    {
        $info = $asli === '' ? false : @getimagesizefromstring($asli);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > self::PIKSEL_MAKSIMAL) {
            return null;
        }

        $orientasi = 1;

        if ($info[2] === IMAGETYPE_JPEG) {
            // Tanpa pembaca EXIF orientasinya tidak diketahui; lebih aman menyimpan aslinya daripada foto berputar.
            if (! function_exists('exif_read_data') && ! $wajibKodekanUlang) {
                return null;
            }

            $exif = function_exists('exif_read_data') ? @exif_read_data('data://image/jpeg;base64,'.base64_encode($asli)) : false;
            $orientasi = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        }

        $gambar = @imagecreatefromstring($asli);

        if (! $gambar instanceof GdImage) {
            return null;
        }

        $gambar = $this->Putar($gambar, $orientasi);
        $lebar = imagesx($gambar);
        $tinggi = imagesy($gambar);
        $terpanjang = max($lebar, $tinggi);
        $diperkecil = $terpanjang > $sisiMaksimal;

        if ($diperkecil) {
            $kecil = imagescale($gambar, max(1, intdiv($lebar * $sisiMaksimal, $terpanjang)), max(1, intdiv($tinggi * $sisiMaksimal, $terpanjang)), IMG_BICUBIC);
            $gambar = $kecil instanceof GdImage ? $kecil : $gambar;
        }

        $alpha = $pertahankanAlpha && $info[2] !== IMAGETYPE_JPEG;
        $isi = $alpha ? $this->KodekanPng($gambar) : $this->KodekanJpeg($gambar, $kualitas);

        if ($isi === '' || (! $wajibKodekanUlang && strlen($isi) >= strlen($asli) && ! $diperkecil && $orientasi === 1)) {
            return null;
        }

        return $alpha ? ['Isi' => $isi, 'Ekstensi' => 'png', 'Mime' => 'image/png'] : ['Isi' => $isi, 'Ekstensi' => 'jpg', 'Mime' => 'image/jpeg'];
    }

    private function Putar(GdImage $gambar, int $orientasi): GdImage
    {
        $sudut = [3 => 180, 6 => -90, 8 => 90][$orientasi] ?? 0;

        if ($sudut === 0) {
            return $gambar;
        }

        $putar = imagerotate($gambar, $sudut, 0);

        return $putar instanceof GdImage ? $putar : $gambar;
    }

    /** Latar putih menggantikan transparansi (nota & foto dokumen). */
    private function KodekanJpeg(GdImage $gambar, int $kualitas): string
    {
        $kanvas = imagecreatetruecolor(imagesx($gambar), imagesy($gambar));
        imagefill($kanvas, 0, 0, (int) imagecolorallocate($kanvas, 255, 255, 255));
        imagecopy($kanvas, $gambar, 0, 0, 0, 0, imagesx($gambar), imagesy($gambar));
        imageinterlace($kanvas, true);
        ob_start();
        imagejpeg($kanvas, null, $kualitas);

        return (string) ob_get_clean();
    }

    private function KodekanPng(GdImage $gambar): string
    {
        imagealphablending($gambar, false);
        imagesavealpha($gambar, true);
        ob_start();
        imagepng($gambar, null, 9);

        return (string) ob_get_clean();
    }
}
