<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Karyawan\Enum\StatusWajahKaryawan;
use App\Domain\Karyawan\Layanan\PenutupAbsensiOtomatis;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\JadwalKerja;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\WajahKaryawan;
use App\Domain\Organisasi\Kueri\LokasiAbsensiOutlet;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use Carbon\CarbonImmutable;

/**
 * Isi halaman Absen berlogin (F-18 bagian 4, D-37, D-180): status wajah, absensi yang masih terbuka, aturan foto bukti,
 * dan beberapa absensi terakhir. Tanpa sidik wajah dan tanpa koordinat karyawan; foto hanya berupa tanda ada/tidak (isinya
 * lewat `FotoAbsenSaya`). D-459: `LokasiToko` = titik outlet tempat karyawan ini boleh absen, untuk peta. D-349: `PulangSusulan` ada bila absensi terakhir
 * baru ditutup otomatis dan jendela susulannya masih terbuka (karyawan yang ternyata masih bekerja bisa absen pulang).
 * D-370: shift terbit hari ini dan berikutnya, plus ringkasan minggu ini (Senin–Minggu tanggal kalender outlet: menit
 * kerja, tanggal hadir, tanggal berjadwal, hari libur tetap) untuk kartu shift, cincin progres, dan strip Minggu ini.
 */
final class StatusAbsensiWeb
{
    public function __construct(
        private readonly LokasiAbsensiOutlet $lokasi,
        private readonly AturanKehadiranTenant $aturan,
        private readonly TanggalBisnisOutlet $tanggal,
    ) {}

    /**
     * @return array{Wajah: array{Status: string, Label: string, AlasanTolak: string|null}|null, AbsensiTerbuka: array{Uuid: string, MasukPada: string, NamaOutlet: string|null}|null, PulangSusulan: array{Uuid: string, MasukPada: string, KeluarPada: string, SampaiPada: string, NamaOutlet: string|null}|null, Riwayat: list<array{MasukPada: string, KeluarPada: string|null, NamaOutlet: string|null, PerluDicek: bool, KeluarOtomatis: bool, Uuid: string, FotoMasuk: bool, FotoKeluar: bool}>, LokasiToko: list<array{Nama: string, Lintang: string, Bujur: string, RadiusMeter: int}>, JumlahFotoDaftar: int, SimpanFoto: bool, HariIni: string, ShiftHariIni: list<array{JamMulai: string, JamSelesai: string, NamaOutlet: string|null}>, ShiftBerikutnya: array{Tanggal: string, JamMulai: string, JamSelesai: string, NamaOutlet: string|null}|null, MingguIni: array{Senin: string, Menit: int, Hadir: list<string>, Terjadwal: list<string>, Libur: list<int>}}
     */
    public function Ambil(Karyawan $karyawan): array
    {
        $wajah = WajahKaryawan::query()->where('IdKaryawan', $karyawan->Id)->latest('Id')->first();
        $terbuka = Absensi::query()->where('IdKaryawan', $karyawan->Id)->whereNull('KeluarPada')->latest('MasukPada')->first();
        $riwayat = Absensi::query()->where('IdKaryawan', $karyawan->Id)->latest('MasukPada')->limit(10)->get();
        $sekarang = CarbonImmutable::now();
        $hariIni = ($karyawan->IdOutlet === null ? $this->tanggal->Hitung(null, $sekarang) : $this->tanggal->HitungKalender($karyawan->IdOutlet, $sekarang))->toDateString();
        $senin = CarbonImmutable::parse($hariIni, 'UTC')->startOfWeek(CarbonImmutable::MONDAY);
        $minggu = Absensi::query()->where('IdKaryawan', $karyawan->Id)->whereBetween('TanggalBisnis', [$senin->toDateString(), $senin->addDays(6)->toDateString()])->get();
        $jadwal = JadwalKerja::query()->terbit()->where('IdKaryawan', $karyawan->Id)->where('Tanggal', '>=', $senin->toDateString())->orderBy('Tanggal')->orderBy('JamMulai')->get();
        $berikutnya = $jadwal->first(fn (JadwalKerja $j): bool => $j->Tanggal->toDateString() > $hariIni);
        $susulan = $terbuka === null
            ? Absensi::query()->where('IdKaryawan', $karyawan->Id)->where('KeluarOtomatis', true)->whereNotNull('DitutupOtomatisPada')->latest('MasukPada')->first()
            : null;
        $susulan = $susulan !== null && PenutupAbsensiOtomatis::CekBolehPulangSusulan($susulan, $sekarang) ? $susulan : null;

        return [
            'Wajah' => $wajah === null ? null : [
                'Status' => $wajah->Status->value,
                'Label' => $wajah->Status->AmbilLabel(),
                'AlasanTolak' => $wajah->Status === StatusWajahKaryawan::Ditolak ? $wajah->AlasanTolak : null,
            ],
            'AbsensiTerbuka' => $terbuka === null ? null : [
                'Uuid' => $terbuka->Uuid,
                'MasukPada' => $terbuka->MasukPada->toIso8601String(),
                'NamaOutlet' => $this->lokasi->AmbilNama($terbuka->IdOutlet),
            ],
            'PulangSusulan' => $susulan === null || $susulan->KeluarPada === null || $susulan->DitutupOtomatisPada === null ? null : [
                'Uuid' => $susulan->Uuid,
                'MasukPada' => $susulan->MasukPada->toIso8601String(),
                'KeluarPada' => $susulan->KeluarPada->toIso8601String(),
                'SampaiPada' => $susulan->DitutupOtomatisPada->copy()->addHours((int) config('karyawan.JendelaPulangSusulanJam'))->toIso8601String(),
                'NamaOutlet' => $this->lokasi->AmbilNama($susulan->IdOutlet),
            ],
            'Riwayat' => array_values($riwayat->map(fn (Absensi $a): array => [
                'MasukPada' => $a->MasukPada->toIso8601String(),
                'KeluarPada' => $a->KeluarPada?->toIso8601String(),
                'NamaOutlet' => $this->lokasi->AmbilNama($a->IdOutlet),
                'PerluDicek' => $a->PerluDicek,
                'KeluarOtomatis' => $a->KeluarOtomatis,
                'Uuid' => $a->Uuid,
                'FotoMasuk' => $a->PathSwafotoMasuk !== null,
                'FotoKeluar' => $a->PathSwafotoKeluar !== null,
            ])->all()),
            'LokasiToko' => $this->AmbilLokasiToko($karyawan, $terbuka, $jadwal->filter(fn (JadwalKerja $j): bool => $j->Tanggal->toDateString() === $hariIni)->pluck('IdOutlet')->all()),
            'HariIni' => $hariIni,
            'ShiftHariIni' => array_values($jadwal->filter(fn (JadwalKerja $j): bool => $j->Tanggal->toDateString() === $hariIni)->map(fn (JadwalKerja $j): array => [
                'JamMulai' => $j->JamMulai,
                'JamSelesai' => $j->JamSelesai,
                'NamaOutlet' => $this->lokasi->AmbilNama($j->IdOutlet),
            ])->all()),
            'ShiftBerikutnya' => $berikutnya === null ? null : [
                'Tanggal' => $berikutnya->Tanggal->toDateString(),
                'JamMulai' => $berikutnya->JamMulai,
                'JamSelesai' => $berikutnya->JamSelesai,
                'NamaOutlet' => $this->lokasi->AmbilNama($berikutnya->IdOutlet),
            ],
            'MingguIni' => [
                'Senin' => $senin->toDateString(),
                // Absensi yang masih terbuka dihitung sampai sekarang supaya angka minggu ini ikut berjalan.
                'Menit' => (int) $minggu->sum(fn (Absensi $a): int => max(0, (int) $a->MasukPada->diffInMinutes($a->KeluarPada ?? $sekarang))),
                'Hadir' => array_values($minggu->map(fn (Absensi $a): string => $a->TanggalBisnis->toDateString())->unique()->sort()->values()->all()),
                'Terjadwal' => array_values($jadwal->filter(fn (JadwalKerja $j): bool => $j->Tanggal->toDateString() <= $senin->addDays(6)->toDateString())->map(fn (JadwalKerja $j): string => $j->Tanggal->toDateString())->unique()->values()->all()),
                'Libur' => $karyawan->HariLibur ?? [],
            ],
            'JumlahFotoDaftar' => (int) config('karyawan.JumlahFotoDaftarWajah'),
            // Foto hanya dikirim dari halaman bila aturan menyimpannya (wajah tetap dicocokkan lewat sidik di perangkat).
            'SimpanFoto' => $this->aturan->Ambil()['SimpanFotoBukti'],
        ];
    }

    /**
     * Outlet untuk peta (D-459), yang paling relevan lebih dulu: outlet absensi yang masih terbuka saja, atau outlet jadwal
     * hari ini lalu outlet utama. Karyawan tanpa outlet utama boleh absen di semua outlet. Outlet tanpa titik lokasi tidak ikut.
     *
     * @param  array<array-key, mixed>  $idJadwal
     * @return list<array{Nama: string, Lintang: string, Bujur: string, RadiusMeter: int}>
     */
    private function AmbilLokasiToko(Karyawan $karyawan, ?Absensi $terbuka, array $idJadwal): array
    {
        $urut = $terbuka !== null
            ? [$terbuka->IdOutlet]
            : array_values(array_unique(array_filter([...array_map('intval', $idJadwal), (int) $karyawan->IdOutlet])));
        $lokasi = $this->lokasi->Ambil($terbuka === null && $karyawan->IdOutlet === null ? null : $urut);
        $peringkat = array_flip($urut);
        usort($lokasi, fn (array $a, array $b): int => ($peringkat[$a['Id']] ?? PHP_INT_MAX) <=> ($peringkat[$b['Id']] ?? PHP_INT_MAX));

        return array_map(fn (array $l): array => ['Nama' => $l['Nama'], 'Lintang' => $l['Lintang'], 'Bujur' => $l['Bujur'], 'RadiusMeter' => $l['RadiusMeter']], $lokasi);
    }
}
