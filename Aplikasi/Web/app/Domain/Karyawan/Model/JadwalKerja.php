<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use App\Domain\Karyawan\Enum\KonfirmasiJadwal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Satu shift kerja satu karyawan pada satu tanggal di satu outlet (F-18, EMP-02). `JamMulai`/`JamSelesai` `HH:mm`
 * waktu outlet; `JamSelesai` ≤ `JamMulai` = shift melewati tengah malam. Sejak D-251 satu karyawan boleh punya lebih dari
 * satu shift per hari asalkan tidak saling tumpang tindih (kunci unik karyawan + tanggal + jam mulai).
 *
 * @property int $Id
 * @property int $IdTenant
 * @property int $IdKaryawan
 * @property int $IdOutlet
 * @property string $Uuid
 * @property int|null $IdShiftKerja D-251: shift asal baris ini (kosong = jam diketik sendiri)
 * @property Carbon $Tanggal
 * @property string $JamMulai
 * @property string $JamSelesai
 * @property bool $Draf D-361: belum diterbitkan, hanya terlihat pengelola (tidak dipakai absensi, gaji, dan notifikasi)
 * @property KonfirmasiJadwal|null $Konfirmasi D-361: jawaban karyawan atas shift yang sudah terbit
 * @property string|null $AlasanTolak
 * @property Carbon|null $DikonfirmasiPada
 */
final class JadwalKerja extends ModelDasar
{
    use MilikTenant;

    protected $table = 'JadwalKerja';

    /** @var array<string, mixed> */
    protected $attributes = ['Draf' => false, 'Konfirmasi' => null, 'AlasanTolak' => null, 'DikonfirmasiPada' => null];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['Tanggal' => 'date', 'Draf' => 'boolean', 'Konfirmasi' => KonfirmasiJadwal::class, 'DikonfirmasiPada' => 'datetime'];
    }

    /**
     * D-361: hanya jadwal yang sudah terbit. Semua yang dilihat karyawan atau dipakai absensi, gaji, dan notifikasi memakai
     * ini, sedangkan halaman jadwal pengelola membaca semuanya.
     *
     * @param  Builder<self>  $kueri
     * @return Builder<self>
     */
    public function scopeTerbit(Builder $kueri): Builder
    {
        return $kueri->where('Draf', false);
    }
}
