<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Enum\StatusTukarShift;
use App\Domain\Karyawan\Layanan\PenghitungKekuranganStaf;
use App\Domain\Karyawan\Layanan\PenghitungTarifKehadiran;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\KebutuhanStaf;
use App\Domain\Karyawan\Model\KetersediaanKaryawan;
use App\Domain\Karyawan\Model\PermintaanTukarShift;
use App\Domain\Karyawan\Model\ShiftKerja;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Isian jadwal mingguan satu outlet (F-18): baris = karyawan aktif berpangkalan di outlet ini atau yang punya jadwal di
 * outlet ini minggu tersebut; kolom = Senin–Minggu. Sel jadwal di outlet lain ditandai (tidak bisa diubah dari
 * sini). `Cuti` memuat hari cuti/izin yang berlaku pada minggu itu (tanggal → jenis & berbayar) untuk tampil di sel jadwal.
 * Sejak D-251 satu sel memuat daftar shift (boleh lebih dari satu per hari) dan jawaban juga membawa daftar shift bernama,
 * kebutuhan staf outlet, kekurangan staf minggu itu, dan permintaan tukar shift yang
 * menunggu keputusan pengelola.
 *
 * D-361: tiap shift membawa status draf dan konfirmasi karyawan, tiap baris membawa waktu "tidak bisa" karyawan dan (bila
 * pemanggil berhak melihat gaji) upah sejamnya untuk perkiraan biaya staf. Jawaban juga memuat shift kosong minggu itu,
 * jumlah draf, dan aturan yang dipakai peringatan jadwal (batas jam seminggu, jeda istirahat, target biaya staf).
 */
final class JadwalMingguan
{
    public function __construct(private readonly CutiAktifKaryawan $cuti, private readonly AturanKehadiranTenant $aturan) {}

    /**
     * @return array{
     *     Hari: list<string>,
     *     Baris: list<array{Uuid: string, Nama: string, Jabatan: string|null, Aktif: bool, Jadwal: array<string, list<array{Uuid: string, JamMulai: string, JamSelesai: string, OutletLain: bool, UuidShift: string|null, Draf: bool, Konfirmasi: string|null, AlasanTolak: string|null}>>, Cuti: array<string, array{Jenis: string, Berbayar: bool}>, TidakBisa: list<array{HariKe: int, JamMulai: string|null, JamSelesai: string|null, Catatan: string|null}>, HariLibur: list<int>, UpahSejam: string|null}>,
     *     ShiftKerja: list<array{Uuid: string, Nama: string, JamMulai: string, JamSelesai: string, Aktif: bool, Urutan: int}>,
     *     Kebutuhan: list<array{HariKe: int, JamMulai: string, JamSelesai: string, Minimal: int}>,
     *     Kekurangan: list<array{Tanggal: string, JamMulai: string, JamSelesai: string, Minimal: int, Terjadwal: int, Kurang: int}>,
     *     TukarShift: list<array{Uuid: string, Pemohon: string, Rekan: string, Tanggal: string, JamMulai: string, JamSelesai: string, TukarDengan: string|null, Alasan: string}>,
     *     ShiftTerbuka: list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string, Catatan: string|null, Status: string, Label: string, Pengaju: string|null}>,
     *     JumlahDraf: int,
     *     Aturan: array{BatasJamMingguan: int|null, JedaIstirahatMinimalJam: int|null, JadwalPerluTerbit: bool, TargetPersenBiayaStaf: string|null, LiburMinimalPerMinggu: int|null}
     * }
     */
    public function Ambil(int $idOutlet, CarbonImmutable $senin, bool $denganUpah = false): array
    {
        $hari = [];

        for ($i = 0; $i < 7; $i++) {
            $hari[] = $senin->addDays($i)->toDateString();
        }

        // Sehari sebelum Senin ikut dibaca: shift malam Minggu lalu menutupi dini hari Senin.
        $jadwalLuas = JadwalKerja::query()->whereBetween('Tanggal', [$senin->subDay()->toDateString(), $hari[6]])->orderBy('JamMulai')->get();
        $jadwal = $jadwalLuas->filter(fn (JadwalKerja $j): bool => $j->Tanggal->toDateString() >= $hari[0]);
        $idDiOutlet = $jadwal->where('IdOutlet', $idOutlet)->pluck('IdKaryawan')->unique()->all();
        $karyawan = Karyawan::query()
            ->where(fn ($k) => $k->where(fn ($q) => $q->where('IdOutlet', $idOutlet)->where('Status', StatusKaryawan::Aktif->value))->orWhereIn('Id', $idDiOutlet))
            ->orderBy('Nama')
            ->get();
        $idKaryawan = array_values(array_map('intval', $karyawan->pluck('Id')->all()));
        // Cuti dibaca sekali sejak sehari sebelum Senin (untuk hitungan kekurangan staf shift malam) dan dipakai dua-duanya.
        $cutiLuas = $this->cuti->AmbilPerTanggal($senin->subDay()->toDateString(), $hari[6], $idKaryawan);
        $cuti = array_map(fn (array $perTanggal): array => array_filter($perTanggal, fn (string $tanggal): bool => $tanggal >= $hari[0], ARRAY_FILTER_USE_KEY), $cutiLuas);
        $shift = ShiftKerja::query()->orderBy('Urutan')->orderBy('JamMulai')->orderBy('Nama')->get();
        $uuidShift = $shift->pluck('Uuid', 'Id');
        $tidakBisa = KetersediaanKaryawan::query()->whereIn('IdKaryawan', $idKaryawan)->orderBy('HariKe')->orderBy('JamMulai')->get()->groupBy('IdKaryawan');
        $perSel = $jadwal->groupBy(fn (JadwalKerja $j): string => $j->IdKaryawan.'|'.$j->Tanggal->toDateString());
        $baris = [];

        foreach ($karyawan as $k) {
            $sel = [];

            foreach ($hari as $tanggal) {
                $sel[$tanggal] = array_values(($perSel->get($k->Id.'|'.$tanggal) ?? collect())
                    ->map(fn (JadwalKerja $j): array => [
                        'Uuid' => $j->Uuid,
                        'JamMulai' => $j->JamMulai,
                        'JamSelesai' => $j->JamSelesai,
                        'OutletLain' => $j->IdOutlet !== $idOutlet,
                        'UuidShift' => $j->IdShiftKerja === null ? null : ($uuidShift[$j->IdShiftKerja] ?? null),
                        'Draf' => $j->Draf,
                        'Konfirmasi' => $j->Konfirmasi?->value,
                        'AlasanTolak' => $j->AlasanTolak,
                    ])
                    ->all());
            }

            $baris[] = [
                'Uuid' => $k->Uuid,
                'Nama' => $k->Nama,
                'Jabatan' => $k->Jabatan,
                'Aktif' => $k->Status === StatusKaryawan::Aktif,
                'Jadwal' => $sel,
                'Cuti' => $cuti[$k->Id] ?? [],
                'TidakBisa' => array_values(($tidakBisa->get($k->Id) ?? collect())->map(fn (KetersediaanKaryawan $t): array => ['HariKe' => $t->HariKe, 'JamMulai' => $t->JamMulai, 'JamSelesai' => $t->JamSelesai, 'Catatan' => $t->Catatan])->all()),
                'HariLibur' => $k->HariLibur ?? [],
                'UpahSejam' => $denganUpah && $k->GajiPokok !== null ? (string) PenghitungTarifKehadiran::AmbilUpahSejam($k)->toScale(2, RoundingMode::HalfUp) : null,
            ];
        }

        $kebutuhan = array_values(KebutuhanStaf::query()->where('IdOutlet', $idOutlet)->orderBy('HariKe')->orderBy('JamMulai')->get()
            ->map(fn (KebutuhanStaf $b): array => ['HariKe' => $b->HariKe, 'JamMulai' => $b->JamMulai, 'JamSelesai' => $b->JamSelesai, 'Minimal' => $b->Minimal])
            ->all());

        return [
            'Hari' => $hari,
            'Baris' => $baris,
            'ShiftKerja' => array_values($shift->map(fn (ShiftKerja $s): array => ['Uuid' => $s->Uuid, 'Nama' => $s->Nama, 'JamMulai' => $s->JamMulai, 'JamSelesai' => $s->JamSelesai, 'Aktif' => $s->Aktif, 'Urutan' => $s->Urutan])->all()),
            'Kebutuhan' => $kebutuhan,
            'Kekurangan' => $kebutuhan === [] ? [] : $this->HitungKekurangan($kebutuhan, $jadwalLuas->where('IdOutlet', $idOutlet), $hari, $cutiLuas),
            'TukarShift' => $this->AmbilTukarShift($idOutlet),
            'ShiftTerbuka' => $this->AmbilShiftTerbuka($idOutlet, $hari),
            'JumlahDraf' => $jadwal->where('IdOutlet', $idOutlet)->where('Draf', true)->count(),
            'Aturan' => array_intersect_key($this->aturan->Ambil(), array_flip(['BatasJamMingguan', 'JedaIstirahatMinimalJam', 'JadwalPerluTerbit', 'TargetPersenBiayaStaf', 'LiburMinimalPerMinggu'])),
        ];
    }

    /**
     * @param  list<string>  $hari
     * @return list<array{Uuid: string, Tanggal: string, JamMulai: string, JamSelesai: string, Catatan: string|null, Status: string, Label: string, Pengaju: string|null}>
     */
    private function AmbilShiftTerbuka(int $idOutlet, array $hari): array
    {
        $baris = ShiftTerbuka::query()
            ->where('IdOutlet', $idOutlet)
            ->whereBetween('Tanggal', [$hari[0], $hari[6]])
            ->where('Status', '!=', StatusShiftTerbuka::Dibatalkan->value)
            ->orderBy('Tanggal')
            ->orderBy('JamMulai')
            ->get();
        $nama = Karyawan::query()->whereKey($baris->pluck('IdKaryawanPengaju')->filter()->unique()->all())->pluck('Nama', 'Id');

        return array_values($baris->map(fn (ShiftTerbuka $s): array => [
            'Uuid' => $s->Uuid,
            'Tanggal' => $s->Tanggal->toDateString(),
            'JamMulai' => $s->JamMulai,
            'JamSelesai' => $s->JamSelesai,
            'Catatan' => $s->Catatan,
            'Status' => $s->Status->value,
            'Label' => $s->Status->AmbilLabel(),
            'Pengaju' => $s->IdKaryawanPengaju === null ? null : (string) ($nama[$s->IdKaryawanPengaju] ?? ''),
        ])->all());
    }

    /**
     * @param  list<array{HariKe: int, JamMulai: string, JamSelesai: string, Minimal: int}>  $kebutuhan
     * @param  Collection<int, JadwalKerja>  $jadwalOutlet
     * @param  list<string>  $hari
     * @param  array<int, array<string, array{Jenis: string, Berbayar: bool}>>  $cuti
     * @return list<array{Tanggal: string, JamMulai: string, JamSelesai: string, Minimal: int, Terjadwal: int, Kurang: int}>
     */
    private function HitungKekurangan(array $kebutuhan, $jadwalOutlet, array $hari, array $cuti): array
    {
        $perTanggal = [];

        foreach ($jadwalOutlet as $j) {
            $tanggal = $j->Tanggal->toDateString();

            if (isset($cuti[$j->IdKaryawan][$tanggal])) {
                continue;
            }

            $perTanggal[$tanggal][] = ['IdKaryawan' => $j->IdKaryawan, 'JamMulai' => $j->JamMulai, 'JamSelesai' => $j->JamSelesai];
        }

        return PenghitungKekuranganStaf::Hitung($kebutuhan, $perTanggal, $hari);
    }

    /**
     * Permintaan tukar shift yang sudah disetujui rekan dan menunggu pengelola, untuk shift di outlet ini.
     *
     * @return list<array{Uuid: string, Pemohon: string, Rekan: string, Tanggal: string, JamMulai: string, JamSelesai: string, TukarDengan: string|null, Alasan: string}>
     */
    private function AmbilTukarShift(int $idOutlet): array
    {
        $permintaan = PermintaanTukarShift::query()->where('Status', StatusTukarShift::MenungguPengelola->value)->orderBy('Id')->get();

        if ($permintaan->isEmpty()) {
            return [];
        }

        $jadwal = JadwalKerja::query()->whereKey($permintaan->pluck('IdJadwalPemohon')->merge($permintaan->pluck('IdJadwalRekan')->filter())->all())->get()->keyBy('Id');
        $nama = Karyawan::query()->whereKey($permintaan->pluck('IdKaryawanPemohon')->merge($permintaan->pluck('IdKaryawanRekan'))->unique()->all())->pluck('Nama', 'Id');
        $hasil = [];

        foreach ($permintaan as $p) {
            $j = $jadwal->get($p->IdJadwalPemohon);

            if (! $j instanceof JadwalKerja || $j->IdOutlet !== $idOutlet) {
                continue;
            }

            $balasan = $p->IdJadwalRekan === null ? null : $jadwal->get($p->IdJadwalRekan);
            $hasil[] = [
                'Uuid' => $p->Uuid,
                'Pemohon' => (string) ($nama[$p->IdKaryawanPemohon] ?? ''),
                'Rekan' => (string) ($nama[$p->IdKaryawanRekan] ?? ''),
                'Tanggal' => $j->Tanggal->toDateString(),
                'JamMulai' => $j->JamMulai,
                'JamSelesai' => $j->JamSelesai,
                'TukarDengan' => $balasan instanceof JadwalKerja ? $balasan->Tanggal->toDateString().' '.$balasan->JamMulai.'–'.$balasan->JamSelesai : null,
                'Alasan' => $p->Alasan,
            ];
        }

        return $hasil;
    }
}
