<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Karyawan\Aksi\AjukanKoreksiAbsensi;
use App\Domain\Karyawan\Aksi\CatatAbsensiWeb;
use App\Domain\Karyawan\Aksi\DaftarkanWajahKaryawan;
use App\Domain\Karyawan\Aksi\KelolaShiftTerbuka;
use App\Domain\Karyawan\Aksi\KelolaTukarShift;
use App\Domain\Karyawan\Aksi\KonfirmasiJadwalKaryawan;
use App\Domain\Karyawan\Aksi\SimpanKetersediaanKaryawan;
use App\Domain\Karyawan\Enum\KonfirmasiJadwal;
use App\Domain\Karyawan\Kueri\AbsenSaya;
use App\Domain\Karyawan\Kueri\CekKecocokanWajah;
use App\Domain\Karyawan\Kueri\FotoAbsenSaya;
use App\Domain\Karyawan\Kueri\JadwalSaya;
use App\Domain\Karyawan\Kueri\KalenderJadwalSaya;
use App\Domain\Karyawan\Kueri\SlipGajiSaya;
use App\Domain\Karyawan\Kueri\StatusAbsensiWeb;
use App\Domain\Karyawan\Layanan\PenutupAbsensiOtomatis;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Kueri\NamaTampilUsaha;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use App\Http\Permintaan\Absensi\PembacaKirimanAbsensi;
use App\Http\Respons\ResponsPwaAbsensi;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Halaman Absen berlogin (F-18 bagian 4, D-37, D-180) `/kelola/absen`: karyawan masuk dengan akunnya (email + kata sandi
 * atau Google), mendaftarkan wajah sekali, lalu absen masuk/keluar dengan satu tombol (lokasi GPS + pindai wajah).
 * Mobile-first. Tanpa izin back-office: yang dibutuhkan hanya karyawan aktif yang ikut absensi dan tertaut ke akunnya
 * (selain itu 404, sama seperti halaman yang tidak ada). Kiriman berbentuk JSON dari halaman; galat memakai format
 * galat seragam.
 */
final class AbsenSayaKontroler extends DasarKelolaKontroler
{
    public function Tampilkan(Request $permintaan, AbsenSaya $saya, StatusAbsensiWeb $status, NamaTampilUsaha $nama, AksesPengguna $akses, PenutupAbsensiOtomatis $penutup, JadwalSaya $jadwalSaya, KalenderJadwalSaya $kalender, SlipGajiSaya $slip): Response
    {
        $karyawan = $this->CariKaryawan($saya);
        // D-250: catatan yang lupa keluar ditutup dulu, supaya halaman tidak menampilkan "Sedang bekerja" berhari-hari.
        $penutup->TutupYangLewat(CarbonImmutable::now(), $karyawan->Id);
        $izin = $akses->Ambil($this->IdTenant(), $this->Pelaku()->Id);

        return Inertia::render('Kelola/Absen/Saya', [
            'NamaToko' => $nama->UntukTenant($this->IdTenant()),
            'NamaKaryawan' => $karyawan->Nama,
            'AlamatModelWajah' => asset('model-wajah'),
            'AlamatDasar' => '/kelola/absen',
            'Berlogin' => true,
            // Staf yang hanya bisa absen tidak punya menu lain; yang punya akses dashboard diberi jalan ke sana.
            'BisaDashboard' => $izin !== null && ($izin['Pemilik'] || $izin['Izin'] !== []),
            ...$status->Ambil($karyawan),
            // D-251: jadwal pribadi + tukar shift (hanya di halaman berlogin, bukan tautan pribadi).
            'JadwalSaya' => $jadwalSaya->Ambil($karyawan),
            // D-371: kalender jadwal sebulan; `?bulan=TTTT-BB` dibaca ulang sendiri saat karyawan pindah bulan.
            'KalenderJadwal' => fn (): array => $kalender->Ambil($karyawan, $permintaan->string('bulan')->toString() ?: null),
            // D-376: slip gaji yang sudah dibayar, milik karyawan ini saja.
            'SlipGaji' => $slip->Daftar($karyawan),
        ]);
    }

    /** D-376: slip gaji karyawan ini untuk satu rekap yang sudah dibayar; selain itu 404. */
    public function Slip(string $rekap, AbsenSaya $saya, SlipGajiSaya $slip): Response
    {
        $props = $slip->Ambil($this->CariKaryawan($saya), $rekap);
        abort_if($props === null, 404);

        return Inertia::render('Kelola/Absen/Slip', $props + ['AlamatKembali' => '/kelola/absen']);
    }

    /** D-459: swafoto absen milik sendiri untuk Riwayat. */
    public function Foto(string $absensi, string $jenis, AbsenSaya $saya, FotoAbsenSaya $foto): SymfonyResponse
    {
        return $foto->Unduh($this->CariKaryawan($saya), $absensi, $jenis);
    }

    /** PWA (D-211): manifest halaman Absen berlogin, supaya bisa dipasang ke layar utama HP. */
    public function Manifest(AbsenSaya $saya, NamaTampilUsaha $nama): JsonResponse
    {
        return ResponsPwaAbsensi::Manifest('/kelola/absen', $nama->UntukTenant($this->IdTenant()), $this->CariKaryawan($saya)->Nama);
    }

    public function PekerjaLayanan(): SymfonyResponse
    {
        return ResponsPwaAbsensi::PekerjaLayanan('/kelola/absen');
    }

    public function DaftarWajah(Request $permintaan, AbsenSaya $saya, DaftarkanWajahKaryawan $daftar, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $karyawan = $this->CariKaryawan($saya);
        $valid = $pembaca->BacaPendaftaranWajah($permintaan);
        $wajah = $daftar->Jalankan($karyawan, $valid['SidikWajah'], $valid['Foto'], $valid['Persetujuan']);

        return response()->json(['Status' => $wajah->Status->value, 'Pesan' => 'Wajah terdaftar. Anda sudah bisa absen.'], 201);
    }

    /**
     * Umpan balik langsung saat kamera menyala (D-186): cocok atau tidak dengan wajah terdaftar. Hanya ya/tidak.
     * Bukan keputusan absen; itu tetap diambil di Masuk/Keluar.
     */
    public function CekWajah(Request $permintaan, AbsenSaya $saya, CekKecocokanWajah $cek, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        return response()->json(['Cocok' => $cek->Jalankan($this->CariKaryawan($saya), $pembaca->BacaSidikCekWajah($permintaan))]);
    }

    public function Masuk(Request $permintaan, AbsenSaya $saya, CatatAbsensiWeb $catat, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $absensi = $catat->Masuk($this->CariKaryawan($saya), $pembaca->BacaDataAbsen($permintaan));

        return response()->json(['Uuid' => $absensi->Uuid, 'MasukPada' => $absensi->MasukPada->toIso8601String(), 'JarakMeter' => $absensi->JarakMasukMeter, 'PerluDicek' => $absensi->PerluDicek]);
    }

    public function Keluar(Request $permintaan, AbsenSaya $saya, CatatAbsensiWeb $catat, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $absensi = $catat->Keluar($this->CariKaryawan($saya), $pembaca->BacaDataAbsen($permintaan));

        return response()->json(['Uuid' => $absensi->Uuid, 'KeluarPada' => $absensi->KeluarPada?->toIso8601String(), 'JarakMeter' => $absensi->JarakKeluarMeter, 'PerluDicek' => $absensi->PerluDicek]);
    }

    /** "Minta koreksi ke manajer": absen terus gagal, karyawan menulis alasannya; manajer yang mencatat jamnya. */
    public function MintaKoreksi(Request $permintaan, AbsenSaya $saya, AjukanKoreksiAbsensi $ajukan, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $valid = $pembaca->BacaPermintaanKoreksi($permintaan);
        $baris = $ajukan->Jalankan($this->CariKaryawan($saya), $valid['Jenis'], $valid['Alasan']);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value], 201);
    }

    /** D-251: ajukan tukar shift ke rekan. Jadwal baru berubah setelah rekan menerima dan pengelola menyetujui. */
    public function AjukanTukarShift(Request $permintaan, AbsenSaya $saya, KelolaTukarShift $tukar, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $valid = $pembaca->BacaTukarShift($permintaan);
        $baris = $tukar->Ajukan($this->CariKaryawan($saya), $valid['UuidJadwal'], $valid['UuidRekan'], $valid['UuidJadwalRekan'], $valid['Alasan']);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value], 201);
    }

    public function TanggapiTukarShift(Request $permintaan, string $tukarShift, AbsenSaya $saya, KelolaTukarShift $tukar, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $baris = $tukar->Tanggapi($this->CariKaryawan($saya), $tukarShift, $pembaca->BacaTanggapanTukar($permintaan));

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
    }

    public function BatalkanTukarShift(string $tukarShift, AbsenSaya $saya, KelolaTukarShift $tukar): JsonResponse
    {
        $baris = $tukar->Batalkan($this->CariKaryawan($saya), $tukarShift);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
    }

    /** D-361: terima atau tolak (beralasan) shift terbit milik sendiri. */
    public function KonfirmasiJadwal(Request $permintaan, string $jadwal, AbsenSaya $saya, KonfirmasiJadwalKaryawan $konfirmasi, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        $valid = $pembaca->BacaKonfirmasiJadwal($permintaan);
        $baris = $konfirmasi->Jalankan($this->CariKaryawan($saya), $jadwal, $valid['Terima'] ? KonfirmasiJadwal::Diterima : KonfirmasiJadwal::Ditolak, $valid['Alasan']);

        return response()->json(['Uuid' => $baris->Uuid, 'Konfirmasi' => $baris->Konfirmasi?->value]);
    }

    /** D-361: ambil shift kosong di outlet pangkalan, menunggu persetujuan pengelola. */
    public function AmbilShiftTerbuka(string $shiftTerbuka, AbsenSaya $saya, KelolaShiftTerbuka $kelola): JsonResponse
    {
        $baris = $kelola->Ambil($this->CariKaryawan($saya), $shiftTerbuka);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
    }

    /** D-361: waktu rutin mingguan saat tidak bisa bekerja (menggantikan daftar lama). */
    public function SimpanKetersediaan(Request $permintaan, AbsenSaya $saya, SimpanKetersediaanKaryawan $simpan, PembacaKirimanAbsensi $pembaca): JsonResponse
    {
        return response()->json(['Jumlah' => $simpan->Jalankan($this->CariKaryawan($saya), $pembaca->BacaKetersediaan($permintaan))]);
    }

    /** Karyawan pengguna ini yang wajib absen; selain itu halaman dianggap tidak ada. */
    private function CariKaryawan(AbsenSaya $saya): Karyawan
    {
        $karyawan = $saya->Cari($this->Pelaku()->Id);
        abort_if($karyawan === null, 404);

        return $karyawan;
    }
}
