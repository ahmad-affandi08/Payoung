<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Mitra\Aksi;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Pengelola\Mitra\Layanan\SesiPortalMitra;
use App\Domain\Pengelola\Mitra\Surel\KodeMasukMitraSurel;
use App\Domain\Tenant\Enum\StatusMitra;
use App\Domain\Tenant\Model\KodeMasukMitra;
use App\Domain\Tenant\Model\Mitra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * PGL-23: kirim kode masuk 6 digit ke email mitra aktif. Jawabannya selalu sama, terdaftar atau tidak, supaya halaman
 * ini tidak bisa dipakai menebak siapa saja mitra Payoung. Batas: satu kode per mitra per 60 detik dan 5 per jam.
 * Kode lama langsung tidak berlaku begitu kode baru dibuat.
 */
final class MintaKodeMasukMitra
{
    public const MENIT_BERLAKU = 10;

    public const DETIK_JEDA = 60;

    public const BATAS_PER_JAM = 5;

    public function Jalankan(string $email): void
    {
        $mitra = Mitra::query()->where('Status', StatusMitra::Aktif->value)->whereRaw('LOWER(Email) = ?', [mb_strtolower(trim($email))])->orderBy('Id')->first();

        if ($mitra === null) {
            return;
        }

        $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sekarang = CarbonImmutable::now();

        DB::transaction(function () use ($mitra, $kode, $sekarang): void {
            $terakhir = KodeMasukMitra::query()->where('IdMitra', $mitra->Id)->orderByDesc('Id')->lockForUpdate()->first();

            if ($terakhir?->DibuatPada?->greaterThan($sekarang->subSeconds(self::DETIK_JEDA))) {
                throw new PelanggaranAturanBisnis('TungguSebentar', 'Kode baru saja dikirim. Coba lagi satu menit lagi.', 'Email', 429);
            }

            if (KodeMasukMitra::query()->where('IdMitra', $mitra->Id)->where('DibuatPada', '>=', $sekarang->subHour())->count() >= self::BATAS_PER_JAM) {
                throw new PelanggaranAturanBisnis('TerlaluBanyakKode', 'Terlalu banyak permintaan kode. Coba lagi satu jam lagi.', 'Email', 429);
            }

            KodeMasukMitra::query()->where('IdMitra', $mitra->Id)->whereNull('DipakaiPada')->where('KedaluwarsaPada', '>', $sekarang)->update(['KedaluwarsaPada' => $sekarang]);
            KodeMasukMitra::query()->create([
                'IdMitra' => $mitra->Id,
                'HashKode' => SesiPortalMitra::BuatHash($kode),
                'KedaluwarsaPada' => $sekarang->addMinutes(self::MENIT_BERLAKU),
            ]);
        });

        Mail::to((string) $mitra->Email)->send(new KodeMasukMitraSurel($mitra->Nama, $kode, self::MENIT_BERLAKU));
    }
}
