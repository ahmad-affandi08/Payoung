<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Mitra\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Pengelola\Mitra\Layanan\SesiPortalMitra;
use App\Domain\Tenant\Enum\StatusMitra;
use App\Domain\Tenant\Model\KodeMasukMitra;
use App\Domain\Tenant\Model\Mitra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PGL-23: periksa kode masuk dan buka sesi. Hanya kode terbaru yang belum dipakai, belum lewat 10 menit, dan belum salah
 * 5 kali yang sah. Percobaan salah tersimpan walau permintaannya ditolak. Mengembalikan token sesi (untuk cookie).
 */
final class VerifikasiKodeMasukMitra
{
    public const BATAS_PERCOBAAN = 5;

    public function __construct(private readonly SesiPortalMitra $sesi) {}

    public function Jalankan(string $email, string $kode): string
    {
        $mitra = Mitra::query()->where('Status', StatusMitra::Aktif->value)->whereRaw('LOWER(Email) = ?', [mb_strtolower(trim($email))])->orderBy('Id')->first();
        $sekarang = CarbonImmutable::now();

        [$hasil, $sisa] = $mitra === null ? [null, 0] : DB::transaction(function () use ($mitra, $kode, $sekarang): array {
            $baris = KodeMasukMitra::query()->where('IdMitra', $mitra->Id)->whereNull('DipakaiPada')
                ->where('KedaluwarsaPada', '>', $sekarang)->where('Percobaan', '<', self::BATAS_PERCOBAAN)
                ->orderByDesc('Id')->lockForUpdate()->first();

            if ($baris === null) {
                return [null, 0];
            }

            if (preg_match('/^\d{6}$/', $kode) === 1 && hash_equals($baris->HashKode, SesiPortalMitra::BuatHash($kode))) {
                $baris->forceFill(['DipakaiPada' => $sekarang])->save();

                return [true, 0];
            }

            $percobaan = $baris->Percobaan + 1;
            $baris->forceFill(['Percobaan' => $percobaan, ...($percobaan >= self::BATAS_PERCOBAAN ? ['KedaluwarsaPada' => $sekarang] : [])])->save();

            return [false, self::BATAS_PERCOBAAN - $percobaan];
        });

        if ($hasil === null || ($hasil === false && $sisa === 0)) {
            throw new PelanggaranAturanBisnis('KodeTidakBerlaku', 'Kode tidak berlaku. Minta kode baru.', 'Kode');
        }

        if ($hasil === false) {
            throw new PelanggaranAturanBisnis('KodeSalah', "Kode salah. Sisa {$sisa} kali percobaan.", 'Kode');
        }

        return $this->sesi->Buat($mitra ?? throw new PelanggaranAturanBisnis('KodeTidakBerlaku', 'Kode tidak berlaku. Minta kode baru.', 'Kode'));
    }
}
