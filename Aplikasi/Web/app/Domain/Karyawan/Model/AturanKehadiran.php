<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Model;

use App\Domain\Bersama\Model\ModelDasar;
use App\Domain\Bersama\Tenant\MilikTenant;

/**
 * Aturan kehadiran tenant (F-18 bagian 5, D-44): bagaimana jadwal kerja dipakai oleh absensi. Satu baris per tenant;
 * tanpa baris = bawaan (tanpa penegakan, notifikasi mati).
 *
 * @property int $Id
 * @property int $IdTenant
 * @property bool $WajibJadwal
 * @property int $MasukPalingAwalMenit
 * @property int $ToleransiTerlambatMenit
 * @property int $ToleransiPulangCepatMenit
 * @property int $LemburSetelahMenit
 * @property bool $PengingatShiftAktif
 * @property int $PengingatShiftMenitSebelum
 * @property bool $PeringatanPengelolaAktif
 * @property int $PeringatanPengelolaSetelahMenit
 * @property bool $SimpanFotoBukti D-180: foto swafoto tiap absen disimpan sebagai bukti (wajah tetap selalu dicocokkan)
 * @property bool $TolakDiLuarRadius D-180: absen di luar radius outlet ditolak (bawaan: hanya ditandai perlu dicek)
 * @property bool $TerimaKeaslianRendah D-347: wajah cocok tetapi skor keaslian rendah diterima dan ditandai perlu dicek (mati = ditolak)
 * @property bool $TutupOtomatisAktif D-250: absensi yang lupa keluar ditutup otomatis sesuai jam selesai jadwal
 * @property int $TutupOtomatisSetelahMenit D-250: menunggu sekian menit setelah jam selesai sebelum ditutup (memberi ruang lembur)
 * @property int|null $BatasJamMingguan D-361: peringatan jadwal melewati jam kerja seminggu (null = tanpa batas)
 * @property int|null $JedaIstirahatMinimalJam D-361: peringatan jeda antar shift terlalu pendek (null = tanpa batas)
 * @property bool $JadwalPerluTerbit D-361: ubahan jadwal jadi draf dulu dan baru terlihat karyawan setelah diterbitkan
 * @property string|null $TargetPersenBiayaStaf D-361: target biaya staf terhadap penjualan (persen)
 * @property int|null $TransaksiPerStafPerJam D-361: berapa transaksi yang sanggup dilayani satu staf per jam (saran staf)
 * @property int|null $LiburMinimalPerMinggu D-369: paling sedikit hari libur seminggu (null = tidak dipakai)
 */
final class AturanKehadiran extends ModelDasar
{
    use MilikTenant;

    protected $table = 'AturanKehadiran';

    protected bool $pakaiUuid = false;

    /** @var array<string, mixed> */
    protected $attributes = [
        'WajibJadwal' => false,
        'MasukPalingAwalMenit' => 60,
        'ToleransiTerlambatMenit' => 5,
        'ToleransiPulangCepatMenit' => 5,
        'LemburSetelahMenit' => 30,
        'PengingatShiftAktif' => false,
        'PengingatShiftMenitSebelum' => 30,
        'PeringatanPengelolaAktif' => false,
        'PeringatanPengelolaSetelahMenit' => 15,
        'SimpanFotoBukti' => true,
        'TolakDiLuarRadius' => false,
        'TerimaKeaslianRendah' => true,
        'TutupOtomatisAktif' => true,
        'TutupOtomatisSetelahMenit' => 300,
        'BatasJamMingguan' => 40,
        'JedaIstirahatMinimalJam' => 8,
        'JadwalPerluTerbit' => false,
        'TargetPersenBiayaStaf' => null,
        'TransaksiPerStafPerJam' => null,
        'LiburMinimalPerMinggu' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'WajibJadwal' => 'boolean',
            'MasukPalingAwalMenit' => 'integer',
            'ToleransiTerlambatMenit' => 'integer',
            'ToleransiPulangCepatMenit' => 'integer',
            'LemburSetelahMenit' => 'integer',
            'PengingatShiftAktif' => 'boolean',
            'PengingatShiftMenitSebelum' => 'integer',
            'PeringatanPengelolaAktif' => 'boolean',
            'PeringatanPengelolaSetelahMenit' => 'integer',
            'SimpanFotoBukti' => 'boolean',
            'TolakDiLuarRadius' => 'boolean',
            'TerimaKeaslianRendah' => 'boolean',
            'TutupOtomatisAktif' => 'boolean',
            'TutupOtomatisSetelahMenit' => 'integer',
            'BatasJamMingguan' => 'integer',
            'JedaIstirahatMinimalJam' => 'integer',
            'JadwalPerluTerbit' => 'boolean',
            'TargetPersenBiayaStaf' => 'decimal:2',
            'TransaksiPerStafPerJam' => 'integer',
            'LiburMinimalPerMinggu' => 'integer',
        ];
    }
}
