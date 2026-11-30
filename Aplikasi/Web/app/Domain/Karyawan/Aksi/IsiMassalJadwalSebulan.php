<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Isi massal sebulan (F-18, D-343, izin `karyawan.kelola`): satu shift bernama dipasang ke banyak karyawan pada semua
 * tanggal di satu bulan yang jatuh pada hari pekan terpilih (ISO 1 = Senin … 7 = Minggu). Tanggal sebelum `$hariIni`
 * tidak diisi supaya rekap gaji tidak menghitungnya "tidak masuk". Diproses per minggu lewat `IsiMassalJadwal` dalam
 * satu transaksi, jadi aturan lewati-yang-sudah-berjadwal, bentrok, dan bertumpuk sama persis dengan isian mingguan.
 * Bukan pola berulang (D-267): jadwal ditulis sekali, tidak ada aturan yang tersimpan.
 */
final class IsiMassalJadwalSebulan
{
    public function __construct(private readonly IsiMassalJadwal $isi) {}

    /**
     * @param  string  $bulan  `YYYY-MM`
     * @param  list<int>  $hariPekan
     * @param  list<string>  $uuidKaryawan
     * @return array{Terisi: int, Dilewati: int}
     */
    public function Jalankan(int $idOutlet, string $bulan, array $hariPekan, string $uuidShift, array $uuidKaryawan, CarbonImmutable $hariIni, ?int $idPengguna): array
    {
        $awal = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan) === 1 ? CarbonImmutable::createFromFormat('!Y-m', $bulan, 'UTC') : null;

        if (! $awal instanceof CarbonImmutable) {
            throw new PelanggaranAturanBisnis('BulanTidakValid', 'Bulan tidak valid.', 'Bulan');
        }

        $mulai = $hariIni->toDateString();
        $perMinggu = [];

        for ($t = $awal; $t->month === $awal->month; $t = $t->addDay()) {
            if ($t->toDateString() >= $mulai && in_array($t->dayOfWeekIso, $hariPekan, true)) {
                $perMinggu[$t->startOfWeek(CarbonImmutable::MONDAY)->toDateString()][] = $t->toDateString();
            }
        }

        return DB::transaction(function () use ($perMinggu, $idOutlet, $uuidShift, $uuidKaryawan, $idPengguna): array {
            $total = ['Terisi' => 0, 'Dilewati' => 0];

            foreach ($perMinggu as $senin => $tanggal) {
                $hasil = $this->isi->Jalankan($idOutlet, CarbonImmutable::parse($senin, 'UTC'), $uuidShift, $uuidKaryawan, $tanggal, $idPengguna);
                $total = ['Terisi' => $total['Terisi'] + $hasil['Terisi'], 'Dilewati' => $total['Dilewati'] + $hasil['Dilewati']];
            }

            return $total;
        }, 3);
    }
}
