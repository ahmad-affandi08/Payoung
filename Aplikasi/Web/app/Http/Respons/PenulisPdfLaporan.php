<?php

declare(strict_types=1);

namespace App\Http\Respons;

use App\Domain\Bersama\Laporan\NamaBerkasUnduhan;
use DOMElement;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use Illuminate\Http\Response;

/**
 * PDF asli untuk semua laporan (D-448): satu berkas yang langsung diunduh, isinya sama dengan halaman cetak karena
 * memakai data tampilan yang sama (`PenyajiLaporan::SusunData`). Tanpa jendela cetak peramban.
 *
 * Kepala laporan dari `resources/views/Laporan/Pdf.blade.php`. Tabelnya digambar langsung ke kanvas: tabel HTML
 * dompdf menghabiskan ratusan MB untuk seribu baris dan memotong kolom kanan bila kolomnya banyak.
 * Tidak ada akses jaringan dari dompdf: logo sudah berupa data URI.
 */
final class PenulisPdfLaporan
{
    /** Tepi halaman dalam pt, sama dengan `@page` di templat (12 mm kiri kanan, 14 mm atas, 16 mm bawah). */
    private const TEPI = 34.0;

    private const TEPI_ATAS = 39.7;

    private const TEPI_BAWAH = 45.4;

    private const JARAK_BARIS = 1.3;

    private const WARNA_MEREK = [0.114, 0.294, 0.310];

    private const WARNA_TEKS = [0.122, 0.161, 0.200];

    private const WARNA_REDUP = [0.357, 0.404, 0.439];

    private const WARNA_GARIS = [0.851, 0.871, 0.886];

    private const WARNA_JUMLAH = [0.933, 0.945, 0.945];

    private float $huruf = 8.5;

    private float $y = 0.0;

    /** @var array<int, float> */
    private array $lebar = [];

    /** @var array<string, float> lebar teks pada ukuran 1 pt */
    private array $ukuranTeks = [];

    private string $biasa;

    private string $tebal;

    /**
     * @param  list<array{Judul: string, Rata: string}>  $kolom
     */
    private function __construct(private readonly Dompdf $pdf, private readonly array $kolom)
    {
        $this->biasa = (string) $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $this->tebal = (string) $pdf->getFontMetrics()->getFont('DejaVu Sans', 'bold');
    }

    /**
     * @param  array<string, mixed>  $data  keluaran `PenyajiLaporan::SusunData`
     */
    public static function Alirkan(array $data): Response
    {
        $nama = is_string($data['NamaBerkas'] ?? null) ? $data['NamaBerkas'] : 'Laporan';

        return new Response(self::Susun($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => NamaBerkasUnduhan::Disposisi($nama, 'pdf'),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function Susun(array $data): string
    {
        /** @var list<array{Judul: string, Rata: string}> $kolom */
        $kolom = array_values((array) ($data['Kolom'] ?? []));
        /** @var list<list<string>> $baris */
        $baris = (array) ($data['Baris'] ?? []);
        $jumlah = array_map(static fn (mixed $sel): string => is_scalar($sel) ? (string) $sel : '', array_values((array) ($data['Jumlah'] ?? []))) ?: null;

        $pilihan = new Options;
        $pilihan->set('isRemoteEnabled', false);
        $pilihan->set('isPhpEnabled', false);
        $pilihan->set('defaultFont', 'DejaVu Sans');

        $mulai = self::TEPI_ATAS;
        $pdf = new Dompdf($pilihan);
        $pdf->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function (Frame $bingkai) use (&$mulai): void {
                $simpul = $bingkai->get_node();

                if ($simpul instanceof DOMElement && $simpul->getAttribute('class') === 'mulai-tabel') {
                    $mulai = (float) $bingkai->get_position('y');
                }
            },
        ]]);
        $pdf->loadHtml(view('Laporan.Pdf', $data)->render(), 'UTF-8');
        $pdf->setPaper('A4', count($kolom) > 5 ? 'landscape' : 'portrait');
        $pdf->render();

        $tabel = new self($pdf, $kolom);
        $tabel->y = $mulai + 8;
        $tabel->HitungLebar($baris, $jumlah);

        // Kepala tabel tidak ditinggal sendirian di dasar halaman pertama.
        if ($tabel->y + 8 * $tabel->TinggiTeks() > $pdf->getCanvas()->get_height() - self::TEPI_BAWAH) {
            $pdf->getCanvas()->new_page();
            $tabel->y = self::TEPI_ATAS;
        }

        $tabel->GambarKepala();

        foreach ($baris as $sel) {
            $tabel->GambarBaris($sel);
        }

        if ($baris === []) {
            $tabel->GambarKosong();
        }

        if ($jumlah !== null) {
            $tabel->GambarBaris($jumlah, true);
        }

        $tabel->GambarKaki();

        return (string) $pdf->output();
    }

    /**
     * Lebar tiap kolom dari isi terpanjangnya. Angka tidak pernah dipatah, teks boleh turun baris per kata. Bila tetap
     * tidak muat, ukuran huruf dikecilkan sebesar kelebihannya.
     *
     * @param  list<list<string>>  $baris
     * @param  list<string>|null  $jumlah
     */
    private function HitungLebar(array $baris, ?array $jumlah): void
    {
        $tersedia = $this->pdf->getCanvas()->get_width() - 2 * self::TEPI;
        $this->huruf = count($this->kolom) > 10 ? 7.2 : 8.5;
        $minimal = [];
        $wajar = [];

        foreach ($this->kolom as $j => $kolom) {
            $minimal[$j] = $this->UkurKataTerpanjang($kolom['Judul'], true);
            $wajar[$j] = $minimal[$j];

            foreach ([...array_column($baris, $j), $jumlah[$j] ?? ''] as $i => $teks) {
                $teks = (string) $teks;
                $tebal = $jumlah !== null && $i === count($baris);
                $penuh = $this->Ukur($teks, $tebal);
                $wajar[$j] = max($wajar[$j], $penuh);
                // Kata sangat panjang (mis. tautan) dipatah, tidak boleh mengecilkan seluruh tabel.
                $minimal[$j] = max($minimal[$j], $kolom['Rata'] === 'kanan'
                    ? $penuh
                    : min($this->UkurKataTerpanjang($teks, $tebal), 14.0));
            }
        }

        $jarak = 0.9 * count($this->kolom);
        $this->huruf = min($this->huruf, $tersedia / (array_sum($minimal) + $jarak));
        $sisa = $tersedia / $this->huruf - $jarak - array_sum($minimal);
        $tambahan = array_map(static fn (float $w, float $m): float => $w - $m, $wajar, $minimal);
        $kurang = array_sum($tambahan);

        foreach ($minimal as $j => $m) {
            $porsi = $kurang > $sisa
                ? $tambahan[$j] / $kurang * $sisa
                : $tambahan[$j] + ($sisa - $kurang) * $wajar[$j] / max(0.001, array_sum($wajar));
            $this->lebar[$j] = ($m + $porsi + 0.9) * $this->huruf;
        }
    }

    private function GambarKepala(): void
    {
        $isi = [];

        foreach ($this->kolom as $j => $kolom) {
            $isi[$j] = $this->PatahTeks($kolom['Judul'], $this->IsiLebar($j), true);
        }

        $this->GambarSel($isi, true, self::WARNA_MEREK, [1.0, 1.0, 1.0]);
    }

    /**
     * @param  list<string>  $sel
     */
    private function GambarBaris(array $sel, bool $jumlah = false): void
    {
        $kanvas = $this->pdf->getCanvas();
        $isi = [];
        $maks = (int) floor(($kanvas->get_height() - self::TEPI_ATAS - self::TEPI_BAWAH) / $this->TinggiTeks()) - 8;

        foreach ($this->kolom as $j => $kolom) {
            $teks = (string) ($sel[$j] ?? '');
            $isi[$j] = $kolom['Rata'] === 'kanan' ? [$teks] : $this->PatahTeks($teks, $this->IsiLebar($j), $jumlah);

            // Satu baris tidak boleh lebih tinggi dari satu halaman.
            if (count($isi[$j]) > $maks) {
                $isi[$j] = [...array_slice($isi[$j], 0, $maks - 1), '…'];
            }
        }

        if ($this->y + $this->TinggiSel($isi) > $kanvas->get_height() - self::TEPI_BAWAH) {
            $kanvas->new_page();
            $this->y = self::TEPI_ATAS;
            $this->GambarKepala();
        }

        $atas = $this->y;
        $this->GambarSel($isi, $jumlah, $jumlah ? self::WARNA_JUMLAH : null, self::WARNA_TEKS);
        $kanan = $kanvas->get_width() - self::TEPI;

        if ($jumlah) {
            $kanvas->line(self::TEPI, $atas, $kanan, $atas, self::WARNA_TEKS, 1.0);
        }

        $kanvas->line(self::TEPI, $this->y, $kanan, $this->y, $jumlah ? self::WARNA_TEKS : self::WARNA_GARIS, $jumlah ? 1.0 : 0.6);
    }

    private function GambarKosong(): void
    {
        $teks = 'Tidak ada data pada filter ini.';
        $kanvas = $this->pdf->getCanvas();
        $x = ($kanvas->get_width() - $this->Ukur($teks, false) * $this->huruf) / 2;
        $kanvas->text($x, $this->y + 9, $teks, $this->biasa, $this->huruf, self::WARNA_REDUP);
        $this->y += 9 + 2 * $this->TinggiTeks();
    }

    private function GambarKaki(): void
    {
        $kanvas = $this->pdf->getCanvas();
        $y = $kanvas->get_height() - 28;
        $merek = 'Dibuat dengan Payoung | payoung.id';
        $kanvas->page_text(self::TEPI, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $this->biasa, 7.5, self::WARNA_REDUP);
        $kanvas->page_text($kanvas->get_width() - self::TEPI - $this->Ukur($merek, false) * 7.5, $y, $merek, $this->biasa, 7.5, self::WARNA_REDUP);
    }

    /**
     * @param  array<int, list<string>>  $isi
     * @param  array{float, float, float}|null  $latar
     * @param  array{float, float, float}  $warna
     */
    private function GambarSel(array $isi, bool $tebal, ?array $latar, array $warna): void
    {
        $kanvas = $this->pdf->getCanvas();
        $tinggi = $this->TinggiSel($isi);
        $x = self::TEPI;

        if ($latar !== null) {
            $kanvas->filled_rectangle($x, $this->y, $kanvas->get_width() - 2 * self::TEPI, $tinggi, $latar);
        }

        foreach ($isi as $j => $larik) {
            $y = $this->y + ($tinggi - count($larik) * $this->TinggiTeks()) / 2;

            foreach ($larik as $teks) {
                $sisa = $this->lebar[$j] - $this->Ukur($teks, $tebal) * $this->huruf;
                $geser = match ($this->kolom[$j]['Rata']) {
                    'kanan' => $sisa - 0.45 * $this->huruf,
                    'tengah' => $sisa / 2,
                    default => 0.45 * $this->huruf,
                };

                if ($teks !== '') {
                    $kanvas->text($x + $geser, $y, $teks, $tebal ? $this->tebal : $this->biasa, $this->huruf, $warna);
                }

                $y += $this->TinggiTeks();
            }

            $x += $this->lebar[$j];
        }

        $this->y += $tinggi;
    }

    /**
     * @param  array<int, list<string>>  $isi
     */
    private function TinggiSel(array $isi): float
    {
        return max(1, ...array_map(count(...), array_values($isi))) * $this->TinggiTeks() + 0.7 * $this->huruf;
    }

    private function TinggiTeks(): float
    {
        return $this->huruf * self::JARAK_BARIS;
    }

    /** Lebar isi kolom (tanpa jarak tepi) dalam satuan 1 pt huruf. */
    private function IsiLebar(int $j): float
    {
        return $this->lebar[$j] / $this->huruf - 0.9 + 0.001;
    }

    /**
     * @return list<string>
     */
    private function PatahTeks(string $teks, float $lebar, bool $tebal): array
    {
        $hasil = [];
        $kini = '';

        foreach (preg_split('/\s+/u', trim($teks)) ?: [] as $kata) {
            $coba = $kini === '' ? $kata : "{$kini} {$kata}";

            if ($this->Ukur($coba, $tebal) <= $lebar) {
                $kini = $coba;

                continue;
            }

            if ($kini !== '') {
                $hasil[] = $kini;
            }

            while (mb_strlen($kata) > 1 && $this->Ukur($kata, $tebal) > $lebar) {
                $n = mb_strlen($kata) - 1;

                while ($n > 1 && $this->Ukur(mb_substr($kata, 0, $n), $tebal) > $lebar) {
                    $n--;
                }

                $hasil[] = mb_substr($kata, 0, $n);
                $kata = mb_substr($kata, $n);
            }

            $kini = $kata;
        }

        return [...$hasil, $kini];
    }

    private function UkurKataTerpanjang(string $teks, bool $tebal): float
    {
        return max(0.0, ...array_map(fn (string $kata): float => $this->Ukur($kata, $tebal), preg_split('/\s+/u', $teks) ?: ['']));
    }

    private function Ukur(string $teks, bool $tebal): float
    {
        return $this->ukuranTeks[($tebal ? 'b' : 'n').$teks] ??= $teks === ''
            ? 0.0
            : $this->pdf->getFontMetrics()->getTextWidth($teks, $tebal ? $this->tebal : $this->biasa, 100.0) / 100;
    }
}
