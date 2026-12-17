<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Mitra\Layanan;

use App\Domain\Tenant\Enum\StatusMitra;
use App\Domain\Tenant\Model\Mitra;
use App\Domain\Tenant\Model\SesiMitra;
use Carbon\CarbonImmutable;

/** Sesi masuk portal mitra (PGL-23): cookie berisi token acak, basis data hanya menyimpan HMAC-nya. */
final class SesiPortalMitra
{
    public const NAMA_COOKIE = 'sesi_mitra';

    public const HARI_BERLAKU = 7;

    public static function BuatHash(string $nilai): string
    {
        return hash_hmac('sha256', $nilai, (string) config('app.key'));
    }

    /** Buat sesi baru dan kembalikan tokennya (hanya sekali terlihat). */
    public function Buat(Mitra $mitra): string
    {
        $token = bin2hex(random_bytes(24));
        SesiMitra::query()->create([
            'IdMitra' => $mitra->Id,
            'HashToken' => self::BuatHash($token),
            'KedaluwarsaPada' => CarbonImmutable::now()->addDays(self::HARI_BERLAKU),
        ]);

        return $token;
    }

    /** Mitra pemilik sesi yang sah, atau null (sesi habis, dicabut, atau mitra ditangguhkan). */
    public function Cari(?string $token): ?Mitra
    {
        if ($token === null || $token === '') {
            return null;
        }

        $sesi = SesiMitra::query()->where('HashToken', self::BuatHash($token))->whereNull('DicabutPada')
            ->where('KedaluwarsaPada', '>', CarbonImmutable::now())->first();
        $mitra = $sesi === null ? null : Mitra::query()->find($sesi->IdMitra);

        return $mitra !== null && $mitra->Status === StatusMitra::Aktif ? $mitra : null;
    }

    public function Cabut(?string $token): void
    {
        if ($token !== null && $token !== '') {
            SesiMitra::query()->where('HashToken', self::BuatHash($token))->update(['DicabutPada' => CarbonImmutable::now()]);
        }
    }
}
