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
use App\Domain\Karyawan\Kueri\JadwalSaya;
use App\Domain\Karyawan\Kueri\KalenderJadwalSaya;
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
    public function Tampilkan(Request $permintaan, AbsenSaya $saya, StatusAbsensiWeb $status, NamaTampilUsaha $nama, AksesPengguna $akses, PenutupAbsensiOtomatis $penutup, JadwalSaya $jadwalSaya, KalenderJadwalSaya $kalender): Response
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
        ]);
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
    public function AjukanTukarShift(Request $permintaan, AbsenSaya $saya, KelolaTukarShift $tukar): JsonResponse
    {
        $valid = $permintaan->validate([
            'UuidJadwal' => ['required', 'string', 'ulid'],
            'UuidRekan' => ['required', 'string', 'ulid'],
            'UuidJadwalRekan' => ['nullable', 'string', 'ulid'],
            'Alasan' => ['nullable', 'string', 'max:200'],
        ]);
        $baris = $tukar->Ajukan(
            $this->CariKaryawan($saya),
            (string) $valid['UuidJadwal'],
            (string) $valid['UuidRekan'],
            ($valid['UuidJadwalRekan'] ?? '') === '' ? null : (string) $valid['UuidJadwalRekan'],
            (string) ($valid['Alasan'] ?? ''),
        );

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value], 201);
    }

    public function TanggapiTukarShift(Request $permintaan, string $tukarShift, AbsenSaya $saya, KelolaTukarShift $tukar): JsonResponse
    {
        $valid = $permintaan->validate(['Terima' => ['required', 'boolean']]);
        $baris = $tukar->Tanggapi($this->CariKaryawan($saya), $tukarShift, (bool) $valid['Terima']);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
    }

    public function BatalkanTukarShift(string $tukarShift, AbsenSaya $saya, KelolaTukarShift $tukar): JsonResponse
    {
        $baris = $tukar->Batalkan($this->CariKaryawan($saya), $tukarShift);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
    }

    /** D-361: terima atau tolak (beralasan) shift terbit milik sendiri. */
    public function KonfirmasiJadwal(Request $permintaan, string $jadwal, AbsenSaya $saya, KonfirmasiJadwalKaryawan $konfirmasi): JsonResponse
    {
        $valid = $permintaan->validate([
            'Terima' => ['required', 'boolean'],
            'Alasan' => ['nullable', 'string', 'max:200'],
        ]);
        $baris = $konfirmasi->Jalankan(
            $this->CariKaryawan($saya),
            $jadwal,
            (bool) $valid['Terima'] ? KonfirmasiJadwal::Diterima : KonfirmasiJadwal::Ditolak,
            isset($valid['Alasan']) ? (string) $valid['Alasan'] : null,
        );

        return response()->json(['Uuid' => $baris->Uuid, 'Konfirmasi' => $baris->Konfirmasi?->value]);
    }

    /** D-361: ambil shift kosong di outlet pangkalan, menunggu persetujuan pengelola. */
    public function AmbilShiftTerbuka(string $shiftTerbuka, AbsenSaya $saya, KelolaShiftTerbuka $kelola): JsonResponse
    {
        $baris = $kelola->Ambil($this->CariKaryawan($saya), $shiftTerbuka);

        return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
    }

    /** D-361: waktu rutin mingguan saat tidak bisa bekerja (menggantikan daftar lama). */
    public function SimpanKetersediaan(Request $permintaan, AbsenSaya $saya, SimpanKetersediaanKaryawan $simpan): JsonResponse
    {
        $valid = $permintaan->validate([
            'Baris' => ['present', 'array', 'max:'.SimpanKetersediaanKaryawan::MAKS_BARIS],
            'Baris.*.HariKe' => ['required', 'integer', 'between:1,7'],
            'Baris.*.JamMulai' => ['nullable', 'string', 'size:5'],
            'Baris.*.JamSelesai' => ['nullable', 'string', 'size:5'],
            'Baris.*.Catatan' => ['nullable', 'string', 'max:120'],
        ]);
        /** @var list<array{HariKe: int|string, JamMulai?: string|null, JamSelesai?: string|null, Catatan?: string|null}> $baris */
        $baris = $valid['Baris'];
        $jumlah = $simpan->Jalankan($this->CariKaryawan($saya), array_values(array_map(fn (array $b): array => [
            'HariKe' => (int) $b['HariKe'],
            'JamMulai' => ($b['JamMulai'] ?? '') === '' ? null : (string) $b['JamMulai'],
            'JamSelesai' => ($b['JamSelesai'] ?? '') === '' ? null : (string) $b['JamSelesai'],
            'Catatan' => ($b['Catatan'] ?? '') === '' ? null : (string) $b['Catatan'],
        ], $baris)));

        return response()->json(['Jumlah' => $jumlah]);
    }

    /** Karyawan pengguna ini yang wajib absen; selain itu halaman dianggap tidak ada. */
    private function CariKaryawan(AbsenSaya $saya): Karyawan
    {
        $karyawan = $saya->Cari($this->Pelaku()->Id);
        abort_if($karyawan === null, 404);

        return $karyawan;
    }
}
