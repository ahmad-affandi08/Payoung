<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;

/**
 * Gaji per karyawan untuk lembar Penggajian di buku Excel laporan keuangan (D-401). Hanya rekap yang sudah Dibayar
 * dan tanggal bayarnya jatuh di periode, karena itulah saat jurnal gaji dan uang keluar tercatat. Outlet karyawan
 * dipakai sebagai batas, sama dengan jurnal gaji yang dicatat per outlet karyawan.
 */
final class PenggajianUntukBuku
{
    /** Baris paling banyak dalam satu lembar. */
    public const BATAS_BARIS = 10000;

    /**
     * @param  list<int>|null  $idOutlet  null = semua outlet
     * @return array{Baris: list<array<string, mixed>>, Terpotong: bool}
     */
    public function Ambil(string $dari, string $sampai, ?array $idOutlet): array
    {
        $rekap = RekapGaji::query()
            ->where('Status', StatusRekapGaji::Dibayar->value)
            ->whereBetween('TanggalBayar', [$dari, $sampai])
            ->orderBy('TanggalBayar')
            ->orderBy('Id')
            ->get();

        if ($rekap->isEmpty()) {
            return ['Baris' => [], 'Terpotong' => false];
        }

        $baris = RekapGajiBaris::query()->whereIn('IdRekapGaji', $rekap->pluck('Id')->all())->orderBy('Id')->get()->groupBy('IdRekapGaji');
        $karyawan = Karyawan::query()->whereIn('Id', $baris->flatten(1)->pluck('IdKaryawan')->unique()->all())->get()->keyBy('Id');
        $hasil = [];

        foreach ($rekap as $r) {
            foreach ($baris->get($r->Id, collect()) as $b) {
                $orang = $karyawan->get($b->IdKaryawan);

                if ($idOutlet !== null && ! in_array($orang?->IdOutlet, $idOutlet, true)) {
                    continue;
                }

                if (count($hasil) >= self::BATAS_BARIS) {
                    return ['Baris' => $hasil, 'Terpotong' => true];
                }

                $hasil[] = [
                    'TanggalBayar' => $r->TanggalBayar?->toDateString() ?? '',
                    'Periode' => $r->AmbilLabel(),
                    'Karyawan' => $orang->Nama ?? 'Karyawan dihapus',
                    'Jabatan' => $orang->Jabatan ?? '',
                    'IdOutlet' => $orang?->IdOutlet,
                    'GajiPokok' => $b->GajiPokok,
                    'Tunjangan' => $b->Tunjangan,
                    'Komisi' => $b->Komisi,
                    'Lembur' => $b->Lembur,
                    'Tambahan' => $b->Tambahan,
                    'Kotor' => $b->HitungKotor()->KeString(),
                    'PotonganKasbon' => $b->PotonganKasbon,
                    'PotonganKehadiran' => Uang::Dari($b->PotonganTerlambat)->Tambah(Uang::Dari($b->PotonganTidakMasuk))->KeString(),
                    'PotonganLain' => $b->PotonganLain,
                    'BpjsPekerja' => $b->BpjsPekerja,
                    'Bersih' => $b->Bersih,
                ];
            }
        }

        return ['Baris' => $hasil, 'Terpotong' => false];
    }
}
