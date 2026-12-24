<?php

declare(strict_types=1);

namespace App\Domain\Organisasi\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Organisasi\Enum\StatusKeanggotaan;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Layanan\PenjagaAnggota;
use App\Domain\Organisasi\Model\Pengguna;
use App\Domain\Organisasi\Model\TenantPengguna;
use App\Domain\Organisasi\Model\TokenAksesPengguna;
use App\Domain\Organisasi\Surel\KataSandiDiubah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * D-351: pengelola usaha (izin `pengguna.ubah`: Pemilik dan Admin) mengatur ulang kata sandi anggota lain yang lupa
 * kata sandinya, tanpa menunggu email atur ulang. Pelaku menetapkan kata sandi sementara dan memberitahukannya langsung,
 * seperti kata sandi awal "Tambah staf": anggota wajib menggantinya saat masuk (`WajibGantiKataSandi`). Kata sandi lama
 * tidak pernah terlihat. Sesi dan token Aplikasi Owner anggota itu berakhir.
 * - Kata sandi sendiri diganti lewat Keamanan akun (bukan di sini).
 * - Hanya Pemilik yang bisa mengatur ulang kata sandi Pemilik lain.
 * - Pelaku yang aksesnya terbatas outlet hanya untuk anggota yang semua outletnya ada di outlet pelaku.
 * - Anggota yang izinnya melebihi pelaku ditolak: pelaku tidak boleh memperoleh izin orang lain lewat kata sandinya.
 * - Akun tanpa email (kasir yang hanya memakai PIN) tidak punya kata sandi untuk diatur ulang.
 * - Akun yang juga anggota usaha lain ditolak: sandinya hanya bisa diganti pemiliknya (lupa kata sandi lewat email).
 */
final class AturUlangKataSandiAnggota
{
    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly AksesPengguna $akses,
        private readonly PenjagaAnggota $penjagaAnggota,
        private readonly PencatatAudit $audit,
    ) {}

    public function Jalankan(int $idPelaku, TenantPengguna $anggota, string $kataSandi): void
    {
        $idTenant = $this->konteks->Wajib();

        if ($anggota->IdPengguna === $idPelaku) {
            throw new PelanggaranAturanBisnis('UbahDiriSendiri', 'Ganti kata sandi Anda sendiri di menu Keamanan akun.', 'KataSandi');
        }

        if ($anggota->Status !== StatusKeanggotaan::Aktif) {
            throw new PelanggaranAturanBisnis('AnggotaNonaktif', 'Aktifkan kembali anggota ini sebelum mengatur kata sandinya.', 'KataSandi');
        }

        $pelaku = $this->akses->Ambil($idTenant, $idPelaku);

        if ($anggota->Pemilik && ($pelaku === null || ! $pelaku['Pemilik'])) {
            throw new PelanggaranAturanBisnis('HanyaPemilik', 'Hanya Pemilik yang bisa mengatur ulang kata sandi Pemilik lain.', 'KataSandi');
        }

        $this->penjagaAnggota->PastikanDalamOutlet($idPelaku, $anggota, 'Anda hanya bisa mengatur kata sandi anggota yang bertugas di outlet yang Anda kelola.', 'KataSandi');
        // Kata sandi sementara berarti bisa masuk sebagai orang itu, jadi aturannya sama dengan memberi peran.
        $this->penjagaAnggota->PastikanIzinTidakMelebihi($idPelaku, $anggota, 'Anggota ini punya izin yang tidak Anda miliki. Minta Pemilik mengatur ulang kata sandinya.', 'KataSandi');

        $diubah = DB::transaction(function () use ($idTenant, $anggota, $kataSandi): Pengguna {
            $pengguna = Pengguna::query()->lockForUpdate()->findOrFail($anggota->IdPengguna);

            // Satu akun dipakai untuk semua usahanya: mengganti sandinya dari sini berarti bisa masuk ke usaha lain itu.
            if (TenantPengguna::query()->where('IdPengguna', $pengguna->Id)->where('IdTenant', '!=', $idTenant)->exists()) {
                throw new PelanggaranAturanBisnis('AkunDipakaiUsahaLain', 'Akun ini juga terdaftar di usaha lain. Minta pemilik akun memakai "Lupa kata sandi" di halaman masuk.', 'KataSandi');
            }

            if ($pengguna->Email === null) {
                throw new PelanggaranAturanBisnis('TanpaEmail', 'Anggota ini masuk lewat PIN dan tidak punya kata sandi. Atur ulang PIN-nya saja.', 'KataSandi');
            }

            $pengguna->forceFill([
                'KataSandi' => $kataSandi,
                'WajibGantiKataSandi' => true,
                'KataSandiOtomatis' => false,
                'TokenIngat' => Str::random(60),
            ])->save();
            // Sama seperti atur ulang lewat tautan (OWN-01): token Aplikasi Owner anggota itu dicabut.
            TokenAksesPengguna::query()->where('IdPengguna', $pengguna->Id)->whereNull('DicabutPada')->update(['DicabutPada' => now()]);
            $this->audit->Catat('pengguna.kata-sandi.atur-ulang', $anggota, nilaiBaru: ['IdPengguna' => $pengguna->Id]);

            return $pengguna;
        });

        try {
            Mail::to($diubah->Email)->queue(new KataSandiDiubah($diubah->Nama));
        } catch (Throwable $galat) {
            // Kata sandi sudah terganti, pemberitahuan hanya tambahan.
            Log::error('Email pemberitahuan kata sandi diubah gagal dikirim.', ['Pesan' => $galat->getMessage()]);
        }
    }
}
