<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Enum\StatusTukarShift;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\PermintaanTukarShift;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use Illuminate\Database\Eloquent\Builder;

/**
 * Persetujuan jadwal di Aplikasi Owner (D-366, OWN-04 + D-361): shift kosong yang diambil karyawan dan tukar shift yang
 * sudah disetujui rekan, menunggu keputusan pengelola. Dibatasi outlet akses pengguna. Hanya nama dan jam, tanpa data
 * pribadi karyawan.
 */
final class PersetujuanJadwalPemilik
{
    public function __construct(private readonly PetaUuidOutlet $outlet) {}

    /**
     * @param  list<int>|null  $idOutletBoleh
     * @return list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string, NamaOutlet: string|null, NamaKaryawan: string, Catatan: string|null, DiajukanPada: string|null}>
     */
    public function AmbilShiftKosong(?array $idOutletBoleh): array
    {
        $baris = ShiftTerbuka::query()
            ->where('Status', StatusShiftTerbuka::Diajukan->value)
            ->when($idOutletBoleh !== null, fn (Builder $k) => $k->whereIn('IdOutlet', $idOutletBoleh ?? []))
            ->orderBy('DiajukanPada')
            ->limit(50)
            ->get();
        $nama = Karyawan::query()->whereKey($baris->pluck('IdKaryawanPengaju')->filter()->unique()->all())->pluck('Nama', 'Id');
        $outlet = $this->NamaOutlet($baris->pluck('IdOutlet')->all());

        return array_values($baris->map(fn (ShiftTerbuka $s): array => [
            'Uuid' => $s->Uuid,
            'Tanggal' => $s->Tanggal->toDateString(),
            'JamMulai' => $s->JamMulai,
            'JamSelesai' => $s->JamSelesai,
            'NamaOutlet' => $outlet[$s->IdOutlet] ?? null,
            'NamaKaryawan' => (string) ($nama[$s->IdKaryawanPengaju] ?? ''),
            'Catatan' => $s->Catatan,
            'DiajukanPada' => $s->DiajukanPada?->toIso8601ZuluString(),
        ])->all());
    }

    /**
     * @param  list<int>|null  $idOutletBoleh
     * @return list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string, NamaOutlet: string|null, Pemohon: string, Rekan: string, TukarDengan: string|null, Alasan: string, DiajukanPada: string|null}>
     */
    public function AmbilTukarShift(?array $idOutletBoleh): array
    {
        $permintaan = PermintaanTukarShift::query()->where('Status', StatusTukarShift::MenungguPengelola->value)->orderBy('Id')->limit(50)->get();

        if ($permintaan->isEmpty()) {
            return [];
        }

        $jadwal = JadwalKerja::query()->whereKey($permintaan->pluck('IdJadwalPemohon')->merge($permintaan->pluck('IdJadwalRekan')->filter())->all())->get()->keyBy('Id');
        $nama = Karyawan::query()->whereKey($permintaan->pluck('IdKaryawanPemohon')->merge($permintaan->pluck('IdKaryawanRekan'))->unique()->all())->pluck('Nama', 'Id');
        $outlet = $this->NamaOutlet($jadwal->pluck('IdOutlet')->all());
        $hasil = [];

        foreach ($permintaan as $p) {
            $j = $jadwal->get($p->IdJadwalPemohon);

            if (! $j instanceof JadwalKerja || ($idOutletBoleh !== null && ! in_array($j->IdOutlet, $idOutletBoleh, true))) {
                continue;
            }

            $balasan = $p->IdJadwalRekan === null ? null : $jadwal->get($p->IdJadwalRekan);
            $hasil[] = [
                'Uuid' => $p->Uuid,
                'Tanggal' => $j->Tanggal->toDateString(),
                'JamMulai' => $j->JamMulai,
                'JamSelesai' => $j->JamSelesai,
                'NamaOutlet' => $outlet[$j->IdOutlet] ?? null,
                'Pemohon' => (string) ($nama[$p->IdKaryawanPemohon] ?? ''),
                'Rekan' => (string) ($nama[$p->IdKaryawanRekan] ?? ''),
                'TukarDengan' => $balasan instanceof JadwalKerja ? $balasan->Tanggal->toDateString().' '.$balasan->JamMulai.'–'.$balasan->JamSelesai : null,
                'Alasan' => $p->Alasan,
                'DiajukanPada' => ($p->RekanMenanggapiPada ?? $p->DibuatPada)?->toIso8601ZuluString(),
            ];
        }

        return $hasil;
    }

    /**
     * @param  array<mixed>  $id
     * @return array<int, string>
     */
    private function NamaOutlet(array $id): array
    {
        $hasil = [];

        foreach ($this->outlet->AmbilRingkas(array_values(array_unique(array_map('intval', $id)))) as $o) {
            $hasil[$o['Id']] = $o['Nama'];
        }

        return $hasil;
    }
}
