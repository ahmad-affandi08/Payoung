<?php

declare(strict_types=1);

namespace App\Domain\Akuntansi\Layanan;

use App\Domain\Akuntansi\Enum\PeranAkun;
use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Akuntansi\Model\PemetaanAkun;
use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Layanan publik Akuntansi: peran akun yang ditambahkan setelah tenant menerapkan template sektor (misal
 * `PiutangKlaimPemasok`, F-16c bagian 4d) dipastikan punya akun & pemetaan tingkat tenant sebelum dipakai jurnal.
 * Hanya bila peran belum dipetakan sama sekali: akun dengan kode bawaan dipakai bila ada dan bertipe sesuai, selain itu
 * akun sistem baru dibuat. Pemetaan yang sudah ada (termasuk yang salah tipe) tidak disentuh; `PenentuAkun` tetap
 * menolaknya dengan `PemetaanAkunBelumAda`. Audit `akun.tambah-template`.
 *
 * Dua transaksi pertama yang bersamaan dijaga indeks unik (tenant, kode), tanpa kunci Tenant: layanan ini dipanggil di
 * tengah transaksi penjualan, dan mengunci Tenant di sana melanggar urutan kunci. Yang kalah dilempar sebagai tabrakan
 * konkurensi, karena akun buatan yang menang belum terlihat di snapshot transaksinya. Sinkron POS mengulang itemnya.
 */
final class PenyediaAkunPeran
{
    public function __construct(
        private readonly PenentuAkun $penentu,
        private readonly PencatatAudit $audit,
    ) {}

    public function Pastikan(PeranAkun $peran, string $kode, string $nama, ?int $idOutlet = null): int
    {
        $ada = $this->penentu->CariIdAkun($peran, $idOutlet);

        if ($ada !== null) {
            return $ada;
        }

        if (PemetaanAkun::query()->where('Kunci', $peran->value)->exists()) {
            return $this->penentu->AmbilIdAkun($peran, $idOutlet);
        }

        $tipe = $peran->AmbilTipeAkun();
        $akun = Akun::query()->where('Kode', $kode)->first();
        $kodeBaru = [];

        if (! $akun instanceof Akun || $akun->Jenis !== $tipe) {
            try {
                $akun = Akun::query()->create([
                    'Kode' => $akun instanceof Akun ? $this->CariKodeKosong($kode) : $kode,
                    'Nama' => $nama,
                    'Jenis' => $tipe,
                    // Peran kontra (misal akumulasi penyusutan) memakai saldo normal kebalikan tipenya.
                    'SaldoNormal' => $peran->CekWajibKontra() ? $tipe->AmbilSaldoNormal()->AmbilKebalikan() : $tipe->AmbilSaldoNormal(),
                    'Sistem' => true,
                ]);
            } catch (UniqueConstraintViolationException $galat) {
                throw new DeadlockException("Akun {$kode} sedang dibuat transaksi lain.", 40001, $galat);
            }

            $kodeBaru[] = $akun->Kode;
        }

        PemetaanAkun::query()->create(['Kunci' => $peran->value, 'IdAkun' => $akun->Id, 'IdOutlet' => null]);
        $this->audit->Catat('akun.tambah-template', nilaiBaru: ['Kode' => $kodeBaru, 'Pemetaan' => [$peran->value]]);

        return $akun->Id;
    }

    /** Kode bawaan dipakai akun lain bertipe berbeda: nomor berikutnya yang kosong (1-1460 → 1-1461, ...). */
    private function CariKodeKosong(string $kode): string
    {
        [$awalan, $nomor] = explode('-', $kode, 2) + [1 => '0'];
        $n = (int) $nomor;

        do {
            $n++;
            $calon = $awalan.'-'.str_pad((string) $n, strlen($nomor), '0', STR_PAD_LEFT);
        } while (Akun::query()->where('Kode', $calon)->exists());

        return $calon;
    }
}
