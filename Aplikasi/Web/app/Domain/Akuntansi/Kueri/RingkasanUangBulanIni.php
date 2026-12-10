<?php

declare(strict_types=1);

namespace App\Domain\Akuntansi\Kueri;

use App\Domain\Akuntansi\Data\SaringLaporanKeuangan;
use App\Domain\Bersama\Nilai\Uang;
use Carbon\CarbonImmutable;

/**
 * Kartu "Uang bulan ini" di Beranda back-office (F-14, D-394): uang masuk, uang keluar, dan selisihnya dari tanggal 1
 * bulan berjalan sampai hari ini, uang yang sekarang ada di kas dan bank, piutang dan hutang, serta kalimat penjelas
 * perubahannya. Seluruh angka datang dari kueri Pemasukan & Pengeluaran (D-255), jadi selalu sama dengan halaman
 * laporannya. Tanpa akun kas & bank hasilnya null dan kartu tidak tampil.
 */
final class RingkasanUangBulanIni
{
    public function __construct(
        private readonly PemasukanPengeluaran $laporan,
        private readonly SaldoAkunKasBank $saldoKasBank,
    ) {}

    /**
     * @param  list<int>|null  $idOutletBoleh  null = semua outlet
     * @return array<string, mixed>|null
     */
    public function Ambil(CarbonImmutable $hariIni, ?array $idOutletBoleh): ?array
    {
        $isi = $this->laporan->Ambil(new SaringLaporanKeuangan(
            $hariIni->startOfMonth()->toDateString(),
            $hariIni->toDateString(),
            null,
            $idOutletBoleh,
        ));

        if ($isi['AdaAkunKas'] !== true) {
            return null;
        }

        $uangDiKasBank = Uang::Nol();

        foreach ($this->saldoKasBank->Ambil($idOutletBoleh) as $akun) {
            $uangDiKasBank = $uangDiKasBank->Tambah(Uang::Dari($akun['Saldo']));
        }

        return [
            'Dari' => $isi['Periode']['Dari'],
            'Sampai' => $isi['Periode']['Sampai'],
            'Pembanding' => $isi['Periode']['Pembanding'],
            'Masuk' => $isi['Ringkasan']['Masuk'],
            'Keluar' => $isi['Ringkasan']['Keluar'],
            'Selisih' => $isi['Ringkasan']['Selisih'],
            'PerubahanSelisih' => $isi['Ringkasan']['PerubahanSelisih'],
            'UangDiKasBank' => $uangDiKasBank->KeString(),
            'Piutang' => $isi['Catatan']['Piutang'],
            'Hutang' => $isi['Catatan']['Hutang'],
            'MenungguCair' => $isi['Catatan']['MenungguCair'],
            'Penjelasan' => $isi['Penjelasan'],
        ];
    }
}
