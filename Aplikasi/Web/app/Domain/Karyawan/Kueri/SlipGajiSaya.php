<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Tenant\Kueri\ProfilTenant;

/**
 * Slip gaji milik karyawan sendiri di halaman Absen (F-18, D-376), lewat login maupun tautan pribadi, dan di menu akun
 * "Slip gaji" bagi karyawan berakun yang tidak ikut absensi (D-379). Hanya rekap yang
 * sudah **dibayar** (draf dan yang baru disetujui masih bisa berubah). Karyawan hanya melihat barisnya sendiri: total
 * rekap seluruh usaha tidak ikut dikirim.
 */
final class SlipGajiSaya
{
    public const JUMLAH_TERAKHIR = 12;

    public function __construct(
        private readonly DaftarRekapGaji $rekap,
        private readonly ProfilTenant $profil,
    ) {}

    /**
     * D-379: karyawan yang tertaut ke akun [idPengguna], apa pun status absensinya (Manajer, Supervisor, atau karyawan
     * yang tidak ikut absensi). Dasar menu akun "Slip gaji" dan halaman `/kelola/slip-gaji`.
     */
    public function CariMilikPengguna(int $idPengguna): ?Karyawan
    {
        return Karyawan::query()->where('IdPengguna', $idPengguna)->first();
    }

    /**
     * @return list<array{UuidRekap: string, LabelPeriode: string, TanggalBayar: string|null, Bersih: string}>
     */
    public function Daftar(Karyawan $karyawan): array
    {
        $baris = RekapGajiBaris::query()->where('IdKaryawan', $karyawan->Id)->get();

        return array_values(RekapGaji::query()
            ->whereKey($baris->pluck('IdRekapGaji')->all())
            ->where('Status', StatusRekapGaji::Dibayar->value)
            ->orderByDesc('TanggalMulai')
            ->limit(self::JUMLAH_TERAKHIR)
            ->get()
            ->map(fn (RekapGaji $r): array => [
                'UuidRekap' => $r->Uuid,
                'LabelPeriode' => DaftarRekapGaji::AmbilLabelPeriode($r, $baris->firstOrFail('IdRekapGaji', $r->Id), $karyawan),
                'TanggalBayar' => $r->TanggalBayar?->toDateString(),
                'Bersih' => $baris->firstOrFail('IdRekapGaji', $r->Id)->Bersih,
            ])->all());
    }

    /**
     * Props halaman slip satu karyawan, atau null bila rekap tidak ada, belum dibayar, atau tidak memuat karyawan ini.
     *
     * @return array{Rekap: array<string, mixed>, Baris: list<array<string, mixed>>, Usaha: array{Nama: string|null, Npwp: string|null}}|null
     */
    public function Ambil(Karyawan $karyawan, string $uuidRekap): ?array
    {
        $rekap = RekapGaji::query()->where('Uuid', $uuidRekap)->where('Status', StatusRekapGaji::Dibayar->value)->first();

        if ($rekap === null) {
            return null;
        }

        $detail = $this->rekap->AmbilDetail($rekap);
        $baris = array_values(array_filter($detail['Baris'], fn (array $b): bool => $b['UuidKaryawan'] === $karyawan->Uuid));

        if ($baris === []) {
            return null;
        }

        $usaha = $this->profil->Ambil($rekap->IdTenant);

        return [
            'Rekap' => array_intersect_key($detail['Rekap'], array_flip(['Uuid', 'Periode', 'LabelPeriode', 'Status', 'TanggalBayar'])),
            'Baris' => $baris,
            'Usaha' => ['Nama' => $usaha['Nama'], 'Npwp' => $usaha['Npwp']],
        ];
    }
}
