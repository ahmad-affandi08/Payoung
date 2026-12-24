<?php

declare(strict_types=1);

namespace App\Domain\Organisasi\Layanan;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Enum\StatusKeanggotaan;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Model\OutletPengguna;
use App\Domain\Organisasi\Model\TenantPengguna;

/**
 * Aturan bersama saat pelaku mengubah anggota lain (F-02):
 * - Tidak bisa mengubah akses atau status akun sendiri (mencegah terkunci & menaikkan hak sendiri).
 * - Hanya Pemilik yang bisa mengubah Pemilik lain.
 * - Pelaku yang aksesnya terbatas outlet hanya untuk anggota yang semua outletnya ada di outlet pelaku.
 * - Anti-eskalasi: mengubah peran atau mengatur ulang kata sandi/PIN tidak boleh membuka izin yang tidak dimiliki pelaku.
 * - Pemilik aktif terakhir tidak bisa diturunkan atau dinonaktifkan: usaha selalu punya minimal satu Pemilik.
 */
final class PenjagaAnggota
{
    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly AksesPengguna $akses,
    ) {}

    public function PastikanBolehMengubah(int $idPelaku, TenantPengguna $anggota): void
    {
        if ($anggota->IdPengguna === $idPelaku) {
            throw new PelanggaranAturanBisnis('UbahDiriSendiri', 'Anda tidak bisa mengubah akses atau status akun Anda sendiri. Minta Pemilik lain melakukannya.');
        }

        $pelaku = $this->akses->Ambil($this->konteks->Wajib(), $idPelaku);

        if ($anggota->Pemilik && ($pelaku === null || ! $pelaku['Pemilik'])) {
            throw new PelanggaranAturanBisnis('HanyaPemilik', 'Hanya Pemilik yang bisa mengubah akses atau status Pemilik lain.');
        }

        $this->PastikanDalamOutlet($idPelaku, $anggota, 'Anda hanya bisa mengubah anggota yang bertugas di outlet yang Anda kelola.', tanpaOutletBoleh: true);
    }

    /** `$tanpaOutletBoleh`: anggota yang belum ditugaskan ke outlet mana pun boleh diberi outlet, tetapi sandi dan PIN-nya tidak boleh disentuh. */
    public function PastikanDalamOutlet(int $idPelaku, TenantPengguna $anggota, string $pesan, string $bidang = 'Umum', bool $tanpaOutletBoleh = false): void
    {
        $outletPelaku = $this->akses->AmbilIdOutlet($this->konteks->Wajib(), $idPelaku);

        if ($outletPelaku === null) {
            return;
        }

        $outletAnggota = array_map('intval', OutletPengguna::query()->where('IdPengguna', $anggota->IdPengguna)->pluck('IdOutlet')->all());

        if ($anggota->Pemilik || $anggota->SemuaOutlet || ($outletAnggota === [] && ! $tanpaOutletBoleh) || array_diff($outletAnggota, $outletPelaku) !== []) {
            throw new PelanggaranAturanBisnis('DiLuarOutletAnda', $pesan, $bidang);
        }
    }

    /**
     * @param  list<IzinTenant>|null  $hanya  izin yang diperiksa; null = semua izin anggota
     */
    public function PastikanIzinTidakMelebihi(int $idPelaku, TenantPengguna $anggota, string $pesan, string $bidang = 'Umum', ?array $hanya = null): void
    {
        $pelaku = $this->akses->Ambil($this->konteks->Wajib(), $idPelaku);

        if ($pelaku !== null && $pelaku['Pemilik']) {
            return;
        }

        // Dibaca dari peran anggota, bukan `AksesPengguna::Ambil`: anggota nonaktif di sana dianggap tanpa izin.
        $izinAnggota = $this->akses->AmbilIzinBanyak([$anggota])[$anggota->IdPengguna] ?? [];

        if ($hanya !== null) {
            $izinAnggota = array_intersect($izinAnggota, array_map(fn (IzinTenant $izin): string => $izin->value, $hanya));
        }

        if (array_diff($izinAnggota, $pelaku['Izin'] ?? []) !== []) {
            throw new PelanggaranAturanBisnis('IzinMelebihiPelaku', $pesan, $bidang);
        }
    }

    public function PastikanBukanPemilikTerakhir(TenantPengguna $anggota): void
    {
        if (! $anggota->Pemilik) {
            return;
        }

        $jumlahPemilikAktif = TenantPengguna::query()
            ->where('IdTenant', $this->konteks->Wajib())
            ->where('Pemilik', true)
            ->where('Status', StatusKeanggotaan::Aktif->value)
            ->lockForUpdate()
            ->count();

        if ($jumlahPemilikAktif <= 1) {
            throw new PelanggaranAturanBisnis('PemilikTerakhir', 'Ini Pemilik aktif terakhir. Tunjuk Pemilik lain dulu sebelum mengubah atau menonaktifkannya.');
        }
    }
}
