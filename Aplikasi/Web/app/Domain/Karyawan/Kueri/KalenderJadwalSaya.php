<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusCuti;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusShiftTerbuka;
use App\Domain\Karyawan\Layanan\PemilihShiftAbsensi;
use App\Domain\Karyawan\Layanan\PenilaiKehadiran;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\CutiKaryawan;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\ShiftKerja;
use App\Domain\Karyawan\Model\ShiftTerbuka;
use App\Domain\Organisasi\Kueri\LokasiAbsensiOutlet;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use App\Domain\Organisasi\Kueri\ZonaWaktuOutlet;
use Carbon\CarbonImmutable;

/**
 * Kalender jadwal sebulan di halaman Absen (D-371, F-18): per tanggal shift terbit milik karyawan (nama shift, outlet,
 * jawaban, rekan satu shift), absen yang tercatat (jam dinding outlet, terlambat menurut `AturanKehadiran`), libur tetap
 * (D-369), cuti/sakit/izin aktif, dan shift kosong di outlet pangkalan. Status hari: Hadir, Terlambat, atau TidakHadir
 * (shift yang sudah lewat tanpa absen dan tanpa cuti). Bulan yang bisa dibuka: 12 bulan ke belakang sampai 3 bulan ke
 * depan. Rekan hanya nama.
 */
final class KalenderJadwalSaya
{
    public const BULAN_KE_BELAKANG = 12;

    public const BULAN_KE_DEPAN = 3;

    public function __construct(
        private readonly TanggalBisnisOutlet $tanggalBisnis,
        private readonly LokasiAbsensiOutlet $lokasi,
        private readonly ZonaWaktuOutlet $zona,
        private readonly AturanKehadiranTenant $aturan,
        private readonly PenilaiKehadiran $penilai,
    ) {}

    /**
     * @return array{
     *     Bulan: string, BulanMin: string, BulanMaks: string, HariIni: string,
     *     Hari: list<array{
     *         Tanggal: string, LiburTetap: bool, Cuti: string|null, Status: string|null,
     *         Shift: list<array{Uuid: string, Nama: string|null, JamMulai: string, JamSelesai: string, NamaOutlet: string|null, Konfirmasi: string|null, AlasanTolak: string|null, Rekan: list<string>}>,
     *         Absen: list<array{JamMasuk: string, JamKeluar: string|null, TerlambatMenit: int, DurasiMenit: int|null, KeluarOtomatis: bool}>,
     *         ShiftKosong: list<array{Uuid: string, JamMulai: string, JamSelesai: string, NamaOutlet: string|null, Status: string, Label: string}>
     *     }>
     * }
     */
    public function Ambil(Karyawan $karyawan, ?string $bulan): array
    {
        $hariIni = $this->tanggalBisnis->HitungKalender($karyawan->IdOutlet ?? 0)->toDateString();
        $bulanIni = CarbonImmutable::parse($hariIni, 'UTC')->startOfMonth();
        $min = $bulanIni->subMonths(self::BULAN_KE_BELAKANG);
        $maks = $bulanIni->addMonths(self::BULAN_KE_DEPAN);
        $awal = $bulanIni;

        if ($bulan !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan) === 1) {
            $diminta = CarbonImmutable::parse("{$bulan}-01", 'UTC');
            $awal = $diminta->lessThan($min) || $diminta->greaterThan($maks) ? $bulanIni : $diminta;
        }

        $akhir = $awal->endOfMonth()->startOfDay();
        [$dari, $sampai] = [$awal->toDateString(), $akhir->toDateString()];

        $jadwal = JadwalKerja::query()->terbit()->where('IdKaryawan', $karyawan->Id)->whereBetween('Tanggal', [$dari, $sampai])->orderBy('Tanggal')->orderBy('JamMulai')->get();
        $namaShift = ShiftKerja::query()->whereKey($jadwal->pluck('IdShiftKerja')->filter()->unique()->all())->pluck('Nama', 'Id');
        $idOutlet = $jadwal->pluck('IdOutlet')->unique()->values()->all();
        $jadwalRekan = $idOutlet === [] ? collect() : JadwalKerja::query()->terbit()
            ->where('IdKaryawan', '!=', $karyawan->Id)
            ->whereIn('IdOutlet', $idOutlet)
            ->whereBetween('Tanggal', [$dari, $sampai])
            ->whereIn('IdKaryawan', Karyawan::query()->where('Status', StatusKaryawan::Aktif->value)->select('Id'))
            ->get();
        $namaRekan = Karyawan::query()->whereKey($jadwalRekan->pluck('IdKaryawan')->unique()->all())->pluck('Nama', 'Id');
        $absensi = Absensi::query()->where('IdKaryawan', $karyawan->Id)->whereBetween('TanggalBisnis', [$dari, $sampai])->orderBy('MasukPada')->get();
        $selisih = $this->zona->AmbilSelisihDetik(array_values(array_unique(array_map('intval', $absensi->pluck('IdOutlet')->all()))));
        $cuti = CutiKaryawan::query()->where('IdKaryawan', $karyawan->Id)->where('Status', StatusCuti::Aktif->value)
            ->where('TanggalMulai', '<=', $sampai)->where('TanggalSelesai', '>=', $dari)->get();
        $kosong = $karyawan->IdOutlet === null ? collect() : ShiftTerbuka::query()
            ->where('IdOutlet', $karyawan->IdOutlet)
            ->whereBetween('Tanggal', [max($dari, $hariIni), $sampai])
            ->where(fn ($q) => $q->where('Status', StatusShiftTerbuka::Terbuka->value)->orWhere(fn ($x) => $x->where('Status', StatusShiftTerbuka::Diajukan->value)->where('IdKaryawanPengaju', $karyawan->Id)))
            ->orderBy('JamMulai')
            ->get();
        $aturan = $this->aturan->Ambil();
        $libur = $karyawan->HariLibur ?? [];
        $hari = [];

        for ($t = $awal; $t->lessThanOrEqualTo($akhir); $t = $t->addDay()) {
            $tanggal = $t->toDateString();
            $shiftHari = $jadwal->filter(fn (JadwalKerja $j): bool => $j->Tanggal->toDateString() === $tanggal)->values();
            $absen = [];
            $terlambat = false;

            foreach ($absensi->filter(fn (Absensi $a): bool => $a->TanggalBisnis->toDateString() === $tanggal) as $a) {
                $detik = $selisih[$a->IdOutlet] ?? 25200;
                $masuk = CarbonImmutable::instance($a->MasukPada)->utc()->addSeconds($detik);
                $keluar = $a->KeluarPada === null ? null : CarbonImmutable::instance($a->KeluarPada)->utc()->addSeconds($detik);
                $j = PemilihShiftAbsensi::Pilih($shiftHari, $masuk);
                $menitTerlambat = $j === null ? 0 : $this->penilai->Nilai($tanggal, $j->JamMulai, $j->JamSelesai, $masuk, $keluar, $aturan['ToleransiTerlambatMenit'], $aturan['ToleransiPulangCepatMenit'], $aturan['LemburSetelahMenit'])['TerlambatMenit'];
                $terlambat = $terlambat || $menitTerlambat > 0;
                $absen[] = [
                    'JamMasuk' => $masuk->format('H:i'),
                    'JamKeluar' => $keluar?->format('H:i'),
                    'TerlambatMenit' => $menitTerlambat,
                    'DurasiMenit' => $keluar === null ? null : intdiv($keluar->getTimestamp() - $masuk->getTimestamp(), 60),
                    'KeluarOtomatis' => $a->KeluarOtomatis,
                ];
            }

            $cutiHari = $cuti->first(fn (CutiKaryawan $c): bool => $c->TanggalMulai->toDateString() <= $tanggal && $c->TanggalSelesai->toDateString() >= $tanggal);
            $status = match (true) {
                $absen !== [] => $terlambat ? 'Terlambat' : 'Hadir',
                $shiftHari->isNotEmpty() && $tanggal < $hariIni && $cutiHari === null => 'TidakHadir',
                default => null,
            };

            $hari[] = [
                'Tanggal' => $tanggal,
                'LiburTetap' => in_array($t->dayOfWeekIso, $libur, true),
                'Cuti' => $cutiHari?->Jenis->AmbilLabel(),
                'Status' => $status,
                'Shift' => array_values($shiftHari->map(fn (JadwalKerja $j): array => [
                    'Uuid' => $j->Uuid,
                    'Nama' => $j->IdShiftKerja === null ? null : ($namaShift[$j->IdShiftKerja] ?? null),
                    'JamMulai' => $j->JamMulai,
                    'JamSelesai' => $j->JamSelesai,
                    'NamaOutlet' => $this->lokasi->AmbilNama($j->IdOutlet),
                    'Konfirmasi' => $j->Konfirmasi?->value,
                    'AlasanTolak' => $j->AlasanTolak,
                    'Rekan' => array_values($jadwalRekan
                        ->filter(fn (JadwalKerja $r): bool => $r->IdOutlet === $j->IdOutlet && $r->Tanggal->toDateString() === $tanggal && $r->JamMulai === $j->JamMulai && $r->JamSelesai === $j->JamSelesai)
                        ->map(fn (JadwalKerja $r): string => (string) ($namaRekan[$r->IdKaryawan] ?? ''))
                        ->filter()->unique()->sort()->values()->all()),
                ])->all()),
                'Absen' => $absen,
                'ShiftKosong' => array_values($kosong->filter(fn (ShiftTerbuka $k): bool => $k->Tanggal->toDateString() === $tanggal)->map(fn (ShiftTerbuka $k): array => [
                    'Uuid' => $k->Uuid,
                    'JamMulai' => $k->JamMulai,
                    'JamSelesai' => $k->JamSelesai,
                    'NamaOutlet' => $this->lokasi->AmbilNama($k->IdOutlet),
                    'Status' => $k->Status->value,
                    'Label' => $k->Status->AmbilLabel(),
                ])->all()),
            ];
        }

        return [
            'Bulan' => $awal->format('Y-m'),
            'BulanMin' => $min->format('Y-m'),
            'BulanMaks' => $maks->format('Y-m'),
            'HariIni' => $hariIni,
            'Hari' => $hari,
        ];
    }
}
