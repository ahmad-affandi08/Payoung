<?php

declare(strict_types=1);

namespace App\Domain\Akuntansi\Layanan;

use App\Domain\Bersama\Nilai\Uang;

/**
 * Menjelaskan dalam kalimat biasa mengapa uang berubah dibanding periode pembanding (laporan Pemasukan & Pengeluaran
 * dan kartu "Uang bulan ini" di Beranda, F-14). Murni, tanpa kueri: pemanggil memberi ringkasan dan baris
 * pemasukan/pengeluaran yang sudah dihitung. Hasilnya paling banyak tiga kalimat: seberapa besar selisih berubah,
 * pengeluaran yang paling naik, dan pemasukan yang paling berubah. Perubahan kecil tidak disebut supaya kalimatnya
 * selalu berarti.
 */
final class PenjelasPerubahanUang
{
    /** Perubahan di bawah ini (rupiah) dianggap angka biasa, tidak layak disebut. */
    public const BATAS_RUPIAH = '100000';

    /** Baris hanya disebut bila berubah setidaknya sebesar ini dari nilai pembandingnya (persen). */
    public const BATAS_PERSEN = 20;

    /** @var array<string, string> */
    private const NAMA_PEMBANDING = [
        'Kemarin' => 'kemarin',
        'MingguLalu' => 'pekan lalu pada hari yang sama',
        'BulanLalu' => 'bulan lalu pada tanggal yang sama',
        'TahunLalu' => 'tahun lalu pada tanggal yang sama',
        'PeriodeSebelumnya' => 'periode sebelumnya',
    ];

    /**
     * @param  array{Selisih: string, SelisihSebelumnya: string}  $ringkasan
     * @param  list<array<string, string|null>>  $masuk  baris `Label`, `Nilai`, `NilaiSebelumnya`
     * @param  list<array<string, string|null>>  $keluar
     * @return list<string>
     */
    public static function Susun(array $ringkasan, array $masuk, array $keluar, string $jenisPembanding): array
    {
        // Periode pembanding tanpa uang sama sekali (tenant baru, bulan lalu kosong) tidak menjelaskan apa pun:
        // semua baris akan tampak "baru" dan setiap selisih tampak "naik". Lebih jujur diam.
        if (! self::AdaPembanding($ringkasan, $masuk, $keluar)) {
            return [];
        }

        $pembanding = self::NAMA_PEMBANDING[$jenisPembanding] ?? self::NAMA_PEMBANDING['PeriodeSebelumnya'];
        $kalimat = [];

        $selisihUang = Uang::Dari($ringkasan['Selisih'])->Kurangi(Uang::Dari($ringkasan['SelisihSebelumnya']));

        if (self::CukupBesar($selisihUang, Uang::Dari($ringkasan['SelisihSebelumnya']), bandingkanPersen: false)) {
            $kalimat[] = 'Selisih uang '.($selisihUang->BernilaiNegatif() ? 'turun ' : 'naik ')
                .self::Mutlak($selisihUang)->FormatRupiah()." dibanding {$pembanding}.";
        }

        $naik = self::PalingBerubah($keluar, naik: true);

        if ($naik !== null) {
            $kalimat[] = "Pengeluaran yang paling naik: {$naik['Label']}, naik ".self::Mutlak($naik['Delta'])->FormatRupiah().'.';
        }

        // Pemasukan yang menurun yang menjelaskan selisih turun, pemasukan yang naik yang menjelaskan selisih naik.
        $masukNaik = ! $selisihUang->BernilaiNegatif();
        $berubah = self::PalingBerubah($masuk, naik: $masukNaik);

        if ($berubah !== null) {
            $kalimat[] = 'Pemasukan yang paling '.($masukNaik ? 'naik' : 'turun').": {$berubah['Label']}, "
                .($masukNaik ? 'naik ' : 'turun ').self::Mutlak($berubah['Delta'])->FormatRupiah().'.';
        }

        return $kalimat;
    }

    /**
     * @param  array{Selisih: string, SelisihSebelumnya: string}  $ringkasan
     * @param  list<array<string, string|null>>  $masuk
     * @param  list<array<string, string|null>>  $keluar
     */
    private static function AdaPembanding(array $ringkasan, array $masuk, array $keluar): bool
    {
        if (! Uang::Dari($ringkasan['SelisihSebelumnya'])->BernilaiNol()) {
            return true;
        }

        foreach ([...$masuk, ...$keluar] as $baris) {
            if (! Uang::Dari($baris['NilaiSebelumnya'] ?? '0')->BernilaiNol()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Baris dengan perubahan terbesar ke arah [naik] yang melewati kedua batas, atau null.
     *
     * @param  list<array<string, string|null>>  $baris
     * @return array{Label: string, Delta: Uang}|null
     */
    private static function PalingBerubah(array $baris, bool $naik): ?array
    {
        $terbaik = null;

        foreach ($baris as $b) {
            $delta = Uang::Dari($b['Nilai'] ?? '0')->Kurangi(Uang::Dari($b['NilaiSebelumnya'] ?? '0'));

            if ($delta->BernilaiNegatif() === $naik || $delta->BernilaiNol()) {
                continue;
            }

            if (! self::CukupBesar($delta, Uang::Dari($b['NilaiSebelumnya'] ?? '0'), bandingkanPersen: true)) {
                continue;
            }

            if ($terbaik === null || self::Mutlak($delta)->Bandingkan(self::Mutlak($terbaik['Delta'])) > 0) {
                $terbaik = ['Label' => (string) ($b['Label'] ?? ''), 'Delta' => $delta];
            }
        }

        return $terbaik;
    }

    /** Besar perubahan melewati batas rupiah dan (bila diminta) batas persen terhadap nilai pembanding. */
    private static function CukupBesar(Uang $delta, Uang $pembanding, bool $bandingkanPersen): bool
    {
        $mutlak = self::Mutlak($delta);

        if ($mutlak->Bandingkan(Uang::Dari(self::BATAS_RUPIAH)) < 0) {
            return false;
        }

        if (! $bandingkanPersen || $pembanding->BernilaiNol()) {
            return true;
        }

        return $mutlak->Kali(100)->Bandingkan(self::Mutlak($pembanding)->Kali(self::BATAS_PERSEN)) >= 0;
    }

    private static function Mutlak(Uang $nilai): Uang
    {
        return $nilai->BernilaiNegatif() ? Uang::Nol()->Kurangi($nilai) : $nilai;
    }
}
