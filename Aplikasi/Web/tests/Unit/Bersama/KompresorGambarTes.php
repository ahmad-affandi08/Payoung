<?php

declare(strict_types=1);

use App\Domain\Bersama\Berkas\Layanan\KompresorGambar;
use Illuminate\Http\UploadedFile;

/** Foto "ponsel": 3000×2000 berderau supaya JPEG-nya besar. */
function BuatFotoBesar(): string
{
    $g = imagecreatetruecolor(3000, 2000);
    for ($i = 0; $i < 4000; $i++) {
        imagefilledrectangle($g, random_int(0, 2900), random_int(0, 1900), random_int(0, 2999), random_int(0, 1999), random_int(0, 0xFFFFFF));
    }
    ob_start();
    imagejpeg($g, null, 98);

    return (string) ob_get_clean();
}

it('mengecilkan foto besar menjadi JPEG berukuran kecil dengan sisi terpanjang dibatasi', function (): void {
    $asli = BuatFotoBesar();
    $hasil = (new KompresorGambar)->Kompres($asli, 1600, 80, false);

    expect($hasil)->not->toBeNull()->and($hasil['Ekstensi'])->toBe('jpg')->and(strlen($hasil['Isi']))->toBeLessThan(strlen($asli) / 2);
    [$lebar, $tinggi] = getimagesizefromstring($hasil['Isi']);
    expect(max($lebar, $tinggi))->toBe(1600);
});

it('menyimpan berkas asli bila bukan gambar (PDF) atau tidak jadi lebih kecil', function (): void {
    $pdf = UploadedFile::fake()->createWithContent('nota.pdf', "%PDF-1.4\n%%EOF");
    $hasil = (new KompresorGambar)->Olah($pdf);
    expect($hasil['Dikompres'])->toBeFalse()->and($hasil['Isi'])->toBe("%PDF-1.4\n%%EOF");

    $g = imagecreatetruecolor(200, 200);
    for ($i = 0; $i < 300; $i++) {
        imagefilledrectangle($g, random_int(0, 190), random_int(0, 190), random_int(0, 199), random_int(0, 199), random_int(0, 0xFFFFFF));
    }
    ob_start();
    imagejpeg($g, null, 5); // sudah sangat termampat: dikodekan ulang pada mutu 80 malah lebih besar
    $mungil = (string) ob_get_clean();
    expect((new KompresorGambar)->Kompres($mungil, 1600, 80, false))->toBeNull();
});

it('menjaga transparansi PNG untuk logo', function (): void {
    $g = imagecreatetruecolor(2400, 1200);
    imagesavealpha($g, true);
    imagefill($g, 0, 0, (int) imagecolorallocatealpha($g, 0, 0, 0, 127));
    imagefilledrectangle($g, 100, 100, 900, 600, (int) imagecolorallocate($g, 200, 30, 30));
    ob_start();
    imagepng($g);
    $png = (string) ob_get_clean();

    $hasil = (new KompresorGambar)->Kompres($png, 512, 85, true);
    expect($hasil)->not->toBeNull()->and($hasil['Ekstensi'])->toBe('png');
    $kecil = imagecreatefromstring($hasil['Isi']);
    expect((imagecolorat($kecil, 2, 2) >> 24) & 0x7F)->toBeGreaterThan(100); // sudut tetap (hampir) transparan
});
