<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Enum\StatusTukarShift;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KetersediaanKaryawan;
use App\Domain\Karyawan\Model\PermintaanTukarShift;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Organisasi\Kueri\LokasiAbsensiOutlet;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use Carbon\CarbonImmutable;

/**
 * Jadwal pribadi karyawan di halaman Absen (F-18, D-251): shift 14 hari ke depan, rekan yang bisa diajak bertukar (beserta
 * shiftnya di outlet yang sama), permintaan tukar yang diajukan karyawan ini, dan yang menunggu tanggapannya. Hanya nama
 * dan jam, tanpa data pribadi rekan.
 *
 * D-361: tiap shift membawa jawaban konfirmasi karyawan. Jawaban juga memuat shift kosong di outlet pangkalan yang bisa
 * diambil (dan yang sedang diajukan karyawan ini), serta waktu rutin "tidak bisa" miliknya.
 */
final class JadwalSaya
{
    public const HARI_KE_DEPAN = 14;

    public function __construct(
        private readonly TanggalBisnisOutlet $tanggalBisnis,
        private readonly LokasiAbsensiOutlet $lokasi,
    ) {}

    /**
     * @return array{
     *     Shift: list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string, NamaOutlet: string|null, Konfirmasi: string|null, AlasanTolak: string|null}>,
     *     Rekan: list<array{Uuid: string, Nama: string, Shift: list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string}>}>,
     *     Diajukan: list<array{Uuid: string, Status: string, Label: string, Tanggal: string, JamMulai: string, JamSelesai: string, Rekan: string, TukarDengan: string|null, AlasanKeputusan: string|null}>,
     *     Masuk: list<array{Uuid: string, Pemohon: string, Tanggal: string, JamMulai: string, JamSelesai: string, TukarDengan: string|null, Alasan: string}>,
     *     ShiftTerbuka: list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string, Catatan: string|null, NamaOutlet: string|null, Status: string, Label: string}>,
     *     TidakBisa: list<array{HariKe: int, JamMulai: string|null, JamSelesai: string|null, Catatan: string|null}>
     * }
     */
    public function Ambil(Karyawan $karyawan): array
    {
        $idOutletAcuan = $karyawan->IdOutlet ?? 0;
        $mulai = $this->tanggalBisnis->HitungKalender($idOutletAcuan)->toDateString();
        $sampai = CarbonImmutable::parse($mulai, 'UTC')->addDays(self::HARI_KE_DEPAN - 1)->toDateString();
        $milik = JadwalKerja::query()->terbit()->where('IdKaryawan', $karyawan->Id)->whereBetween('Tanggal', [$mulai, $sampai])->orderBy('Tanggal')->orderBy('JamMulai')->get();
        $idOutlet = $milik->pluck('IdOutlet')->unique()->values()->all();
        $rekan = $idOutlet === [] ? collect() : Karyawan::query()
            ->where('Id', '!=', $karyawan->Id)
            ->where('Status', StatusKaryawan::Aktif->value)
            ->whereIn('Id', JadwalKerja::query()->terbit()->whereIn('IdOutlet', $idOutlet)->whereBetween('Tanggal', [$mulai, $sampai])->select('IdKaryawan'))
            ->orderBy('Nama')
            ->get();
        $jadwalRekan = $rekan->isEmpty() ? collect() : JadwalKerja::query()->terbit()
            ->whereIn('IdKaryawan', $rekan->pluck('Id')->all())
            ->whereIn('IdOutlet', $idOutlet)
            ->whereBetween('Tanggal', [$mulai, $sampai])
            ->orderBy('Tanggal')
            ->orderBy('JamMulai')
            ->get()
            ->groupBy('IdKaryawan');
        $permintaan = PermintaanTukarShift::query()
            ->where(fn ($q) => $q->where('IdKaryawanPemohon', $karyawan->Id)->orWhere(fn ($x) => $x->where('IdKaryawanRekan', $karyawan->Id)->where('Status', StatusTukarShift::MenungguRekan->value)))
            ->where(fn ($q) => $q->whereIn('Status', StatusTukarShift::NilaiTerbuka())->orWhere('DiputuskanPada', '>=', now()->subDays(7)))
            ->orderByDesc('Id')
            ->limit(30)
            ->get();
        $jadwalPermintaan = JadwalKerja::query()->whereKey($permintaan->pluck('IdJadwalPemohon')->merge($permintaan->pluck('IdJadwalRekan')->filter())->all())->get()->keyBy('Id');
        $nama = Karyawan::query()->whereKey($permintaan->pluck('IdKaryawanPemohon')->merge($permintaan->pluck('IdKaryawanRekan'))->unique()->all())->pluck('Nama', 'Id');

        $diajukan = [];
        $masuk = [];

        foreach ($permintaan as $p) {
            $j = $jadwalPermintaan->get($p->IdJadwalPemohon);

            if (! $j instanceof JadwalKerja) {
                continue;
            }

            $balasan = $p->IdJadwalRekan === null ? null : $jadwalPermintaan->get($p->IdJadwalRekan);
            $tukarDengan = $balasan instanceof JadwalKerja ? $balasan->Tanggal->toDateString().' '.$balasan->JamMulai.'–'.$balasan->JamSelesai : null;

            if ($p->IdKaryawanPemohon === $karyawan->Id) {
                $diajukan[] = [
                    'Uuid' => $p->Uuid,
                    'Status' => $p->Status->value,
                    'Label' => $p->Status->AmbilLabel(),
                    'Tanggal' => $j->Tanggal->toDateString(),
                    'JamMulai' => $j->JamMulai,
                    'JamSelesai' => $j->JamSelesai,
                    'Rekan' => (string) ($nama[$p->IdKaryawanRekan] ?? ''),
                    'TukarDengan' => $tukarDengan,
                    'AlasanKeputusan' => $p->AlasanKeputusan,
                ];
            } else {
                $masuk[] = [
                    'Uuid' => $p->Uuid,
                    'Pemohon' => (string) ($nama[$p->IdKaryawanPemohon] ?? ''),
                    'Tanggal' => $j->Tanggal->toDateString(),
                    'JamMulai' => $j->JamMulai,
                    'JamSelesai' => $j->JamSelesai,
                    'TukarDengan' => $tukarDengan,
                    'Alasan' => $p->Alasan,
                ];
            }
        }

        return [
            'Shift' => array_values($milik->map(fn (JadwalKerja $j): array => [
                'Uuid' => $j->Uuid,
                'Tanggal' => $j->Tanggal->toDateString(),
                'JamMulai' => $j->JamMulai,
                'JamSelesai' => $j->JamSelesai,
                'NamaOutlet' => $this->lokasi->AmbilNama($j->IdOutlet),
                'Konfirmasi' => $j->Konfirmasi?->value,
                'AlasanTolak' => $j->AlasanTolak,
            ])->all()),
            'Rekan' => array_values($rekan->map(fn (Karyawan $r): array => [
                'Uuid' => $r->Uuid,
                'Nama' => $r->Nama,
                'Shift' => array_values(($jadwalRekan->get($r->Id) ?? collect())->map(fn (JadwalKerja $j): array => [
                    'Uuid' => $j->Uuid,
                    'Tanggal' => $j->Tanggal->toDateString(),
                    'JamMulai' => $j->JamMulai,
                    'JamSelesai' => $j->JamSelesai,
                ])->all()),
            ])->all()),
            'Diajukan' => $diajukan,
            'Masuk' => $masuk,
            'ShiftTerbuka' => $karyawan->IdOutlet === null ? [] : array_values(ShiftTerbuka::query()
                ->where('IdOutlet', $karyawan->IdOutlet)
                ->whereBetween('Tanggal', [$mulai, $sampai])
                ->where(fn ($q) => $q->where('Status', StatusShiftTerbuka::Terbuka->value)->orWhere(fn ($x) => $x->where('Status', StatusShiftTerbuka::Diajukan->value)->where('IdKaryawanPengaju', $karyawan->Id)))
                ->orderBy('Tanggal')
                ->orderBy('JamMulai')
                ->get()
                ->map(fn (ShiftTerbuka $t): array => [
                    'Uuid' => $t->Uuid,
                    'Tanggal' => $t->Tanggal->toDateString(),
                    'JamMulai' => $t->JamMulai,
                    'JamSelesai' => $t->JamSelesai,
                    'Catatan' => $t->Catatan,
                    'NamaOutlet' => $this->lokasi->AmbilNama($t->IdOutlet),
                    'Status' => $t->Status->value,
                    'Label' => $t->Status->AmbilLabel(),
                ])
                ->all()),
            'TidakBisa' => array_values(KetersediaanKaryawan::query()->where('IdKaryawan', $karyawan->Id)->orderBy('HariKe')->orderBy('JamMulai')->get()
                ->map(fn (KetersediaanKaryawan $t): array => ['HariKe' => $t->HariKe, 'JamMulai' => $t->JamMulai, 'JamSelesai' => $t->JamSelesai, 'Catatan' => $t->Catatan])
                ->all()),
        ];
    }
}
