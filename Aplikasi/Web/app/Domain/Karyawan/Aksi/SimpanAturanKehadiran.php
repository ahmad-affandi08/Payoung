<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Kueri\AturanKehadiranTenant;
use App\Domain\Karyawan\Model\AturanKehadiran;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Simpan aturan kehadiran tenant (F-18 bagian 5, D-44; izin `karyawan.kelola`). Semua menit bulat: masuk paling awal
 * 0–480, toleransi terlambat & pulang cepat 0–120, ambang lembur 0–240, pengingat shift 5–240 menit sebelum mulai,
 * peringatan pengelola 5–240 menit setelah jam mulai dan tidak lebih awal dari toleransi terlambat (peringatan
 * "belum masuk" yang datang sebelum batas terlambat akan keliru). D-180: saklar simpan foto bukti dan tolak absen di luar
 * radius. D-250: saklar tutup otomatis absensi yang lupa keluar dan batas tunggunya, 0–720 menit setelah jam selesai
 * jadwal. D-361: batas jam seminggu 1–84 jam, jeda istirahat 1–24 jam, target biaya staf 1–100 persen, dan transaksi per
 * staf per jam 1–500 (semuanya boleh kosong = tidak dipakai). Audit `aturan-kehadiran.simpan`.
 */
final class SimpanAturanKehadiran
{
    public function __construct(private readonly PencatatAudit $audit) {}

    /**
     * @param  array{WajibJadwal: bool, MasukPalingAwalMenit: int, ToleransiTerlambatMenit: int, ToleransiPulangCepatMenit: int, LemburSetelahMenit: int, PengingatShiftAktif: bool, PengingatShiftMenitSebelum: int, PeringatanPengelolaAktif: bool, PeringatanPengelolaSetelahMenit: int, SimpanFotoBukti: bool, TolakDiLuarRadius: bool, TerimaKeaslianRendah: bool, TutupOtomatisAktif: bool, TutupOtomatisSetelahMenit: int, BatasJamMingguan: int|null, JedaIstirahatMinimalJam: int|null, JadwalPerluTerbit: bool, TargetPersenBiayaStaf: string|null, TransaksiPerStafPerJam: int|null, LiburMinimalPerMinggu: int|null}  $nilai
     */
    public function Jalankan(array $nilai, int $idPengguna): AturanKehadiran
    {
        $this->Periksa($nilai);

        return DB::transaction(function () use ($nilai, $idPengguna): AturanKehadiran {
            $aturan = AturanKehadiran::query()->lockForUpdate()->first() ?? new AturanKehadiran;
            $lama = AturanKehadiranTenant::Petakan($aturan);
            $aturan->fill($nilai);
            $aturan->save();

            if ($lama !== $nilai) {
                $this->audit->Catat('aturan-kehadiran.simpan', $aturan, $lama, $nilai, idPengguna: $idPengguna);
            }

            return $aturan;
        });
    }

    /**
     * @param  array<string, bool|int|string|null>  $nilai
     */
    private function Periksa(array $nilai): void
    {
        $bolehKosong = [
            'BatasJamMingguan' => [1, 84, 'Batas jam kerja seminggu', 'jam'],
            'JedaIstirahatMinimalJam' => [1, 24, 'Jeda istirahat antar shift', 'jam'],
            'TransaksiPerStafPerJam' => [1, 500, 'Transaksi per staf per jam', 'transaksi'],
            'LiburMinimalPerMinggu' => [1, 3, 'Libur minimal seminggu', 'hari'],
        ];

        foreach ($bolehKosong as $kunci => [$min, $maks, $nama, $satuan]) {
            $v = $nilai[$kunci] ?? null;

            if ($v !== null && (! is_int($v) || $v < $min || $v > $maks)) {
                throw new PelanggaranAturanBisnis('NilaiAturanTidakValid', "{$nama} harus {$min}–{$maks} {$satuan}, atau dikosongkan.", $kunci);
            }
        }

        $target = $nilai['TargetPersenBiayaStaf'] ?? null;

        if ($target !== null && (! is_string($target) || ! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $target) || BigDecimal::of($target)->isLessThan(1) || BigDecimal::of($target)->isGreaterThan(100))) {
            throw new PelanggaranAturanBisnis('NilaiAturanTidakValid', 'Target biaya staf harus 1–100 persen, atau dikosongkan.', 'TargetPersenBiayaStaf');
        }

        $batas = [
            'MasukPalingAwalMenit' => [0, 480, 'Masuk paling awal'],
            'ToleransiTerlambatMenit' => [0, 120, 'Toleransi terlambat'],
            'ToleransiPulangCepatMenit' => [0, 120, 'Toleransi pulang cepat'],
            'LemburSetelahMenit' => [0, 240, 'Ambang lembur'],
            'PengingatShiftMenitSebelum' => [5, 240, 'Pengingat shift'],
            'PeringatanPengelolaSetelahMenit' => [5, 240, 'Peringatan ke pengelola'],
            'TutupOtomatisSetelahMenit' => [0, 720, 'Batas tunggu tutup otomatis'],
        ];

        foreach ($batas as $kunci => [$min, $maks, $nama]) {
            $v = $nilai[$kunci] ?? null;

            if (! is_int($v) || $v < $min || $v > $maks) {
                throw new PelanggaranAturanBisnis('NilaiAturanTidakValid', "{$nama} harus {$min}–{$maks} menit.", $kunci);
            }
        }

        if ((int) $nilai['PeringatanPengelolaSetelahMenit'] < (int) $nilai['ToleransiTerlambatMenit']) {
            throw new PelanggaranAturanBisnis('PeringatanTerlaluAwal', 'Peringatan ke pengelola tidak boleh lebih awal dari toleransi terlambat.', 'PeringatanPengelolaSetelahMenit');
        }
    }
}
