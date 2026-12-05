<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Data\DataJadwalMingguan;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Kueri\CutiAktifKaryawan;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\ShiftKerja;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Shift kosong (F-18, D-361). Pengelola (izin `karyawan.kelola`) membuat shift kosong di outlet, karyawan berpangkalan di
 * outlet itu mengambilnya dari halaman Absen, lalu pengelola menyetujui (shift menjadi `JadwalKerja` terbit milik
 * karyawan itu, diperiksa ulang lewat `SimpanJadwalMingguan`: bentrok outlet lain, bertumpuk, nonaktif) atau menolak
 * (shift kembali terbuka). Shift yang sudah lewat tidak bisa dibuat, diambil, atau disetujui. Audit `shift-terbuka.*`.
 */
final class KelolaShiftTerbuka
{
    public const MAKS_SEKALI_BUAT = 10;

    public function __construct(
        private readonly PencatatAudit $audit,
        private readonly SimpanJadwalMingguan $simpan,
        private readonly CutiAktifKaryawan $cuti,
        private readonly TanggalBisnisOutlet $tanggalBisnis,
    ) {}

    /** @return int jumlah shift kosong yang dibuat */
    public function Buat(int $idOutlet, string $tanggal, string $jamMulai, string $jamSelesai, ?string $uuidShift, int $jumlah, ?string $catatan, int $idPengguna): int
    {
        if (! preg_match(SimpanJadwalMingguan::POLA_JAM, $jamMulai) || ! preg_match(SimpanJadwalMingguan::POLA_JAM, $jamSelesai) || $jamMulai === $jamSelesai) {
            throw new PelanggaranAturanBisnis('JamTidakValid', 'Jam shift tidak valid (format JJ:MM, mulai ≠ selesai).', 'JamMulai');
        }

        if ($jumlah < 1 || $jumlah > self::MAKS_SEKALI_BUAT) {
            throw new PelanggaranAturanBisnis('JumlahTidakValid', 'Jumlah shift kosong 1 sampai '.self::MAKS_SEKALI_BUAT.'.', 'Jumlah');
        }

        if ($tanggal < $this->tanggalBisnis->HitungKalender($idOutlet)->toDateString()) {
            throw new PelanggaranAturanBisnis('ShiftSudahLewat', 'Shift kosong hanya untuk hari ini atau sesudahnya.', 'Tanggal');
        }

        $idShift = null;

        if ($uuidShift !== null) {
            $idShift = ShiftKerja::query()->where('Uuid', $uuidShift)->value('Id');

            if ($idShift === null) {
                throw new PelanggaranAturanBisnis('ShiftTidakDitemukan', 'Shift tidak ditemukan.', 'UuidShift');
            }
        }

        return DB::transaction(function () use ($idOutlet, $tanggal, $jamMulai, $jamSelesai, $idShift, $jumlah, $catatan, $idPengguna): int {
            for ($i = 0; $i < $jumlah; $i++) {
                $baris = ShiftTerbuka::query()->create([
                    'IdOutlet' => $idOutlet,
                    'IdShiftKerja' => $idShift,
                    'Tanggal' => $tanggal,
                    'JamMulai' => $jamMulai,
                    'JamSelesai' => $jamSelesai,
                    'Catatan' => $catatan === null || trim($catatan) === '' ? null : mb_substr(trim($catatan), 0, 200),
                    'Status' => StatusShiftTerbuka::Terbuka,
                    'DibuatOleh' => $idPengguna,
                ]);
                $this->audit->Catat('shift-terbuka.buat', $baris, nilaiBaru: ['Tanggal' => $tanggal, 'JamMulai' => $jamMulai, 'JamSelesai' => $jamSelesai], idPengguna: $idPengguna);
            }

            return $jumlah;
        }, 3);
    }

    /** @param  list<int>|null  $idOutletBoleh */
    public function Batalkan(string $uuid, int $idPengguna, ?array $idOutletBoleh = null): ShiftTerbuka
    {
        return DB::transaction(function () use ($uuid, $idPengguna, $idOutletBoleh): ShiftTerbuka {
            $baris = $this->Cari($uuid, $idOutletBoleh);

            if (! in_array($baris->Status, [StatusShiftTerbuka::Terbuka, StatusShiftTerbuka::Diajukan], true)) {
                throw new PelanggaranAturanBisnis('TidakBisaDibatalkan', 'Shift kosong ini sudah terisi atau dibatalkan.', 'Umum');
            }

            $baris->forceFill(['Status' => StatusShiftTerbuka::Dibatalkan, 'DiputuskanOleh' => $idPengguna, 'DiputuskanPada' => now()])->save();
            $this->audit->Catat('shift-terbuka.batal', $baris, idPengguna: $idPengguna);

            return $baris;
        }, 3);
    }

    /** Karyawan mengambil shift kosong di outlet pangkalannya. Menunggu persetujuan pengelola. */
    public function Ambil(Karyawan $karyawan, string $uuid): ShiftTerbuka
    {
        return DB::transaction(function () use ($karyawan, $uuid): ShiftTerbuka {
            $baris = ShiftTerbuka::query()->where('Uuid', $uuid)->lockForUpdate()->first();

            if (! $baris instanceof ShiftTerbuka || $baris->IdOutlet !== $karyawan->IdOutlet || $karyawan->Status !== StatusKaryawan::Aktif) {
                throw new PelanggaranAturanBisnis('ShiftTidakDitemukan', 'Shift kosong ini tidak tersedia untuk Anda.', 'Umum');
            }

            if ($baris->Status !== StatusShiftTerbuka::Terbuka) {
                throw new PelanggaranAturanBisnis('SudahDiambil', 'Shift ini sudah diambil rekan lain.', 'Umum');
            }

            $this->PastikanBelumLewat($baris);
            $this->PastikanTidakCuti($karyawan, $baris);
            $baris->forceFill(['Status' => StatusShiftTerbuka::Diajukan, 'IdKaryawanPengaju' => $karyawan->Id, 'DiajukanPada' => now()])->save();
            $this->audit->Catat('shift-terbuka.ambil', $baris, nilaiBaru: ['IdKaryawan' => $karyawan->Id]);

            return $baris;
        }, 3);
    }

    /**
     * @param  list<int>|null  $idOutletBoleh  outlet yang boleh diakses pengelola, null = semua
     */
    public function Putuskan(string $uuid, bool $setuju, int $idPengguna, ?array $idOutletBoleh = null): ShiftTerbuka
    {
        return DB::transaction(function () use ($uuid, $setuju, $idPengguna, $idOutletBoleh): ShiftTerbuka {
            $baris = $this->Cari($uuid, $idOutletBoleh);

            if ($baris->Status !== StatusShiftTerbuka::Diajukan || $baris->IdKaryawanPengaju === null) {
                throw new PelanggaranAturanBisnis('TidakBisaDiputuskan', 'Shift kosong ini belum diajukan atau sudah diputuskan.', 'Umum');
            }

            if (! $setuju) {
                $baris->forceFill(['Status' => StatusShiftTerbuka::Terbuka, 'IdKaryawanPengaju' => null, 'DiajukanPada' => null])->save();
                $this->audit->Catat('shift-terbuka.tolak', $baris, idPengguna: $idPengguna);

                return $baris;
            }

            $karyawan = Karyawan::query()->whereKey($baris->IdKaryawanPengaju)->firstOrFail();
            $this->PastikanBelumLewat($baris);
            $this->PastikanTidakCuti($karyawan, $baris);
            $tanggal = $baris->Tanggal->toDateString();
            $sudah = JadwalKerja::query()->where('IdKaryawan', $karyawan->Id)->where('IdOutlet', $baris->IdOutlet)->whereDate('Tanggal', $tanggal)->get();
            $petaShift = ShiftKerja::query()->whereKey(array_values(array_filter([...$sudah->pluck('IdShiftKerja')->all(), $baris->IdShiftKerja])))->pluck('Uuid', 'Id');
            $ambilUuid = fn (?int $id): ?string => $id === null ? null : ($petaShift[$id] ?? null);
            // Shift lama ikut dikirim tanpa perubahan jam supaya `SimpanJadwalMingguan` membiarkannya. Hanya yang baru ditulis.
            $daftar = [
                ...$sudah->map(fn (JadwalKerja $j): array => ['JamMulai' => $j->JamMulai, 'JamSelesai' => $j->JamSelesai, 'UuidShift' => $ambilUuid($j->IdShiftKerja)])->values()->all(),
                ['JamMulai' => $baris->JamMulai, 'JamSelesai' => $baris->JamSelesai, 'UuidShift' => $ambilUuid($baris->IdShiftKerja)],
            ];
            $senin = CarbonImmutable::parse($tanggal, 'UTC')->startOfWeek(CarbonImmutable::MONDAY);
            $this->simpan->Jalankan(new DataJadwalMingguan($baris->IdOutlet, $senin, [['UuidKaryawan' => $karyawan->Uuid, 'Tanggal' => $tanggal, 'Shift' => $daftar]], $idPengguna, false));
            $jadwal = JadwalKerja::query()->where('IdKaryawan', $karyawan->Id)->whereDate('Tanggal', $tanggal)->where('JamMulai', $baris->JamMulai)->first();
            $baris->forceFill([
                'Status' => StatusShiftTerbuka::Terisi,
                'IdJadwalKerja' => $jadwal?->Id,
                'DiputuskanOleh' => $idPengguna,
                'DiputuskanPada' => now(),
            ])->save();
            $this->audit->Catat('shift-terbuka.setujui', $baris, nilaiBaru: ['IdKaryawan' => $karyawan->Id], idPengguna: $idPengguna);

            return $baris;
        }, 3);
    }

    /** @param  list<int>|null  $idOutletBoleh */
    private function Cari(string $uuid, ?array $idOutletBoleh): ShiftTerbuka
    {
        $baris = ShiftTerbuka::query()->where('Uuid', $uuid)->lockForUpdate()->first();

        if (! $baris instanceof ShiftTerbuka || ($idOutletBoleh !== null && ! in_array($baris->IdOutlet, $idOutletBoleh, true))) {
            throw new PelanggaranAturanBisnis('ShiftTidakDitemukan', 'Shift kosong tidak ditemukan.', 'Umum');
        }

        return $baris;
    }

    private function PastikanBelumLewat(ShiftTerbuka $baris): void
    {
        if ($baris->Tanggal->toDateString() < $this->tanggalBisnis->HitungKalender($baris->IdOutlet)->toDateString()) {
            throw new PelanggaranAturanBisnis('ShiftSudahLewat', 'Shift ini sudah lewat.', 'Umum');
        }
    }

    private function PastikanTidakCuti(Karyawan $karyawan, ShiftTerbuka $baris): void
    {
        $tanggal = $baris->Tanggal->toDateString();

        if (isset($this->cuti->AmbilPerTanggal($tanggal, $tanggal, [$karyawan->Id])[$karyawan->Id][$tanggal])) {
            throw new PelanggaranAturanBisnis('SedangCuti', "{$karyawan->Nama} sedang cuti atau izin pada {$tanggal}.", 'Umum');
        }
    }
}
