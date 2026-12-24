<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Akuntansi\Layanan\PenjagaKunciPeriode;
use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;
use App\Domain\Karyawan\Enum\SiklusGaji;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Rekap gaji satu periode (F-18 bagian 3, EMP-06; D-219): `Bulanan` = bulan kalender atau rentang tanggal bebas
 * sampai 31 hari (`Periode` `YYYY-MM` = bulan tanggal selesai, D-439), `Mingguan` = paling banyak tujuh hari (`Periode` =
 * tanggal mulai `YYYY-MM-DD`). Satu periode boleh punya beberapa rekap untuk karyawan berbeda (D-454). Total = Σ baris; dihitung ulang setiap baris
 * berubah.
 *
 * @property int $Id
 * @property string $Uuid
 * @property int $IdTenant
 * @property string $Periode
 * @property SiklusGaji $Siklus
 * @property Carbon $TanggalMulai
 * @property Carbon $TanggalSelesai
 * @property StatusRekapGaji $Status
 * @property bool $SemuaKaryawan D-454: false = rekap untuk karyawan pilihan
 * @property string $TotalKotor
 * @property string $TotalPotongan
 * @property string $TotalBersih
 * @property Carbon|null $TanggalBayar
 * @property int|null $IdAkunKasBank
 * @property int|null $IdAkunBeban
 * @property int|null $IdJurnal
 * @property int|null $DibuatOleh
 * @property int|null $DisetujuiOleh D-376: rekap wajib disetujui sebelum dibayar
 * @property Carbon|null $DisetujuiPada
 * @property int|null $DibayarOleh
 * @property Carbon|null $DibayarPada
 * @property Carbon|null $DibuatPada
 * @property Carbon|null $DiubahPada
 */
final class RekapGaji extends ModelDasar
{
    use MilikTenant;

    public const JENIS_DOKUMEN = 'RekapGaji';

    protected $table = 'RekapGaji';

    /** @var array<string, mixed> */
    protected $attributes = [
        'Siklus' => 'Bulanan',
        'SemuaKaryawan' => true,
        'TotalKotor' => '0.00',
        'TotalPotongan' => '0.00',
        'TotalBersih' => '0.00',
        'TanggalBayar' => null,
        'IdAkunKasBank' => null,
        'IdAkunBeban' => null,
        'IdJurnal' => null,
        'DibuatOleh' => null,
        'DisetujuiOleh' => null,
        'DisetujuiPada' => null,
        'DibayarOleh' => null,
        'DibayarPada' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['Status' => StatusRekapGaji::class, 'Siklus' => SiklusGaji::class, 'SemuaKaryawan' => 'boolean', 'TanggalMulai' => 'date', 'TanggalSelesai' => 'date', 'TanggalBayar' => 'date', 'DibayarPada' => 'datetime', 'DisetujuiPada' => 'datetime'];
    }

    /** Label untuk manusia: bulanan "September 2026", mingguan "19–25 Oktober 2026". */
    public function AmbilLabel(): string
    {
        $sebulanKalender = $this->TanggalMulai->toDateString() === $this->Periode.'-01' && $this->TanggalSelesai->isSameDay($this->TanggalMulai->copy()->endOfMonth());

        return $this->Siklus === SiklusGaji::Mingguan || ! $sebulanKalender
            ? PenjagaKunciPeriode::FormatRentang($this->TanggalMulai->toDateString(), $this->TanggalSelesai->toDateString())
            : PenjagaKunciPeriode::FormatPeriode($this->Periode);
    }

    /** Jumlah hari dalam rentang rekap (batas hari masuk upah harian). */
    public function HitungJumlahHari(): int
    {
        return (int) $this->TanggalMulai->diffInDays($this->TanggalSelesai) + 1;
    }

    /**
     * Pembagi gaji per hari (D-454): jumlah hari satu siklus penuh sejak tanggal mulai (sebulan atau tujuh hari). Rentang
     * yang sama atau lebih panjang dari itu (misal 19 November–19 Desember) dibagi jumlah harinya sendiri, jadi gajinya utuh.
     */
    public function HitungPembagiHari(): int
    {
        $mulai = CarbonImmutable::parse($this->TanggalMulai->toDateString());
        $sepenuh = $this->Siklus === SiklusGaji::Mingguan ? 7 : (int) $mulai->diffInDays($mulai->addMonthNoOverflow());

        return max($sepenuh, $this->HitungJumlahHari());
    }

    /** Rentang rekap mencakup satu siklus penuh (syarat iuran BPJS bulanan). */
    public function CekSiklusPenuh(): bool
    {
        return $this->HitungPembagiHari() === $this->HitungJumlahHari();
    }
}
