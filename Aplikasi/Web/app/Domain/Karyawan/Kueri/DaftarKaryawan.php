<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\TunjanganKaryawan;
use App\Domain\Karyawan\Model\WajahKaryawan;
use App\Domain\Organisasi\Kueri\DaftarAnggota;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use Illuminate\Support\Collection;

/**
 * Karyawan back-office (F-18, `TabelData` mode server): cari nama/jabatan, saring status & outlet utama. Gaji pokok
 * hanya dikirim bila pelihat ber-izin `karyawan.kelola`.
 */
final class DaftarKaryawan
{
    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly DaftarAnggota $anggota,
        private readonly PetaUuidOutlet $outlet,
    ) {}

    /**
     * D-101: semua karyawan tenant dalam bentuk baris daftar (untuk halaman Tim yang menggabungkan akun & karyawan).
     * D-328: `$idOutletBoleh` (null = semua outlet) membatasi ke karyawan beroutlet utama di dalam cakupan pelihat.
     *
     * @param  list<int>|null  $idOutletBoleh
     * @return list<array<string, mixed>>
     */
    public function AmbilSemua(bool $lihatGaji, ?array $idOutletBoleh = null): array
    {
        return $this->Petakan(Karyawan::query()->when($idOutletBoleh !== null, fn ($k) => $k->whereIn('IdOutlet', $idOutletBoleh))->orderBy('Nama')->get(), $lihatGaji);
    }

    /**
     * Karyawan aktif (pilihan saring & jadwal). `$idOutletBoleh` null = semua outlet (D-328).
     *
     * @param  list<int>|null  $idOutletBoleh
     * @return list<array{Uuid: string, Nama: string}>
     */
    public function AmbilPilihan(?array $idOutletBoleh = null): array
    {
        return array_values(Karyawan::query()->where('Status', StatusKaryawan::Aktif->value)->when($idOutletBoleh !== null, fn ($k) => $k->whereIn('IdOutlet', $idOutletBoleh))->orderBy('Nama')->get(['Uuid', 'Nama'])
            ->map(fn (Karyawan $k): array => ['Uuid' => $k->Uuid, 'Nama' => $k->Nama])->all());
    }

    /**
     * @param  Collection<int, Karyawan>  $baris
     * @return list<array<string, mixed>>
     */
    private function Petakan(Collection $baris, bool $lihatGaji): array
    {
        $pengguna = [];

        foreach ($this->anggota->AmbilPilihanAktif($this->konteks->Wajib()) as $a) {
            $pengguna[$a['Id']] = $a;
        }

        // F-18 bagian 4 (D-37): status absen HP per karyawan (tautan ada? wajah terakhir).
        $wajah = WajahKaryawan::query()
            ->whereIn('IdKaryawan', $baris->pluck('Id')->all())
            ->orderBy('Id')
            ->get(['IdKaryawan', 'Status'])
            ->keyBy('IdKaryawan');
        // D-376: tunjangan tetap ikut rahasia gaji (null = tidak boleh melihat gaji, formulir tidak mengirimnya).
        $tunjangan = $lihatGaji ? TunjanganKaryawan::query()->whereIn('IdKaryawan', $baris->pluck('Id')->all())->orderBy('Urutan')->orderBy('Id')->get()->groupBy('IdKaryawan') : collect();
        $outlet = [];

        foreach ($this->outlet->AmbilRingkas() as $o) {
            $outlet[$o['Id']] = $o;
        }

        return array_values($baris->map(fn (Karyawan $k): array => [
            'Uuid' => $k->Uuid,
            'Nama' => $k->Nama,
            'Jabatan' => $k->Jabatan,
            'LevelStaf' => $k->LevelStaf,
            'SiklusGaji' => $k->SiklusGaji->value,
            'DasarGaji' => $k->DasarGaji->value,
            'GajiPokok' => $lihatGaji && $k->GajiPokok !== null ? (string) $k->GajiPokok : null,
            'TarifLemburPerJam' => $lihatGaji && $k->TarifLemburPerJam !== null ? (string) $k->TarifLemburPerJam : null,
            'PotonganTerlambatPerMenit' => $lihatGaji && $k->PotonganTerlambatPerMenit !== null ? (string) $k->PotonganTerlambatPerMenit : null,
            'PotonganTidakMasukPerHari' => $lihatGaji && $k->PotonganTidakMasukPerHari !== null ? (string) $k->PotonganTidakMasukPerHari : null,
            'SatuanTarifLembur' => $k->SatuanTarifLembur->value,
            'SatuanPotonganTerlambat' => $k->SatuanPotonganTerlambat->value,
            'SatuanPotonganTidakMasuk' => $k->SatuanPotonganTidakMasuk->value,
            'UuidPengguna' => $k->IdPengguna === null ? null : ($pengguna[$k->IdPengguna]['Uuid'] ?? null),
            'NamaPengguna' => $k->IdPengguna === null ? null : ($pengguna[$k->IdPengguna]['Nama'] ?? 'Akun nonaktif'),
            'UuidOutlet' => $k->IdOutlet === null ? null : ($outlet[$k->IdOutlet]['Uuid'] ?? null),
            'NamaOutlet' => $k->IdOutlet === null ? null : ($outlet[$k->IdOutlet]['Nama'] ?? null),
            'Status' => $k->Status->value,
            'LabelStatus' => $k->Status->AmbilLabel(),
            'IkutAbsensi' => $k->IkutAbsensi,
            'HariLibur' => $k->HariLibur ?? [],
            'TanggalMulaiKerja' => $k->TanggalMulaiKerja?->toDateString(),
            'IkutBpjsKesehatan' => $k->IkutBpjsKesehatan,
            'IkutBpjsKetenagakerjaan' => $k->IkutBpjsKetenagakerjaan,
            'TanggalBerhentiKerja' => $k->TanggalBerhentiKerja?->toDateString(),
            'Tunjangan' => $lihatGaji ? array_values(($tunjangan[$k->Id] ?? collect())->map(fn (TunjanganKaryawan $t): array => ['Nama' => $t->Nama, 'Dasar' => $t->Dasar->value, 'Jumlah' => (string) $t->Jumlah])->all()) : null,
            'StatusWajah' => $wajah->get($k->Id)?->Status->value,
        ])->all());
    }
}
