<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Karyawan\Kueri\SlipGajiSaya;
use App\Domain\Karyawan\Model\Karyawan;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Slip gaji milik sendiri dari menu akun (F-18, D-379): untuk karyawan berakun yang tidak memakai halaman Absen (Manajer,
 * Supervisor, atau yang tidak ikut absensi). Tanpa izin back-office: syaratnya akun ini tertaut ke data karyawan
 * (selain itu 404). Hanya rekap yang sudah dibayar dan baris milik karyawan itu sendiri, sama dengan slip di halaman Absen.
 */
final class SlipGajiSayaKontroler extends DasarKelolaKontroler
{
    public function Daftar(SlipGajiSaya $slip): Response
    {
        $karyawan = $this->CariKaryawan($slip);

        return Inertia::render('Kelola/SlipGaji/Saya', [
            'NamaKaryawan' => $karyawan->Nama,
            'Slip' => $slip->Daftar($karyawan),
        ]);
    }

    public function Detail(string $rekap, SlipGajiSaya $slip): Response
    {
        $props = $slip->Ambil($this->CariKaryawan($slip), $rekap);
        abort_if($props === null, 404);

        return Inertia::render('Kelola/Absen/Slip', $props + ['AlamatKembali' => '/kelola/slip-gaji', 'LabelKembali' => 'Kembali ke slip gaji saya']);
    }

    private function CariKaryawan(SlipGajiSaya $slip): Karyawan
    {
        $karyawan = $slip->CariMilikPengguna($this->Pelaku()->Id);
        abort_if($karyawan === null, 404);

        return $karyawan;
    }
}
