<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Publik;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Aksi\AjukanKoreksiAbsensi;
use App\Domain\Karyawan\Aksi\AturTautanAbsen;
use App\Domain\Karyawan\Aksi\CatatAbsensiWeb;
use App\Domain\Karyawan\Aksi\DaftarkanWajahKaryawan;
use App\Domain\Karyawan\Aksi\KelolaShiftTerbuka;
use App\Domain\Karyawan\Aksi\KelolaTukarShift;
use App\Domain\Karyawan\Aksi\KonfirmasiJadwalKaryawan;
use App\Domain\Karyawan\Aksi\SimpanKetersediaanKaryawan;
use App\Domain\Karyawan\Enum\KonfirmasiJadwal;
use App\Domain\Karyawan\Kueri\CekKecocokanWajah;
use App\Domain\Karyawan\Kueri\FotoAbsenSaya;
use App\Domain\Karyawan\Kueri\JadwalSaya;
use App\Domain\Karyawan\Kueri\KalenderJadwalSaya;
use App\Domain\Karyawan\Kueri\SlipGajiSaya;
use App\Domain\Karyawan\Kueri\StatusAbsensiWeb;
use App\Domain\Karyawan\Layanan\PenutupAbsensiOtomatis;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Organisasi\Kueri\NamaTampilUsaha;
use App\Domain\Tenant\Kueri\ProfilTenant;
use App\Http\Kontroler\Kontroler;
use App\Http\Permintaan\Absensi\PembacaKirimanAbsensi;
use App\Http\Respons\ResponsPwaAbsensi;
use App\Http\Respons\ResponsSlipGaji;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Absen lewat tautan pribadi `/{slugTenant}/absen/{token}` (F-18 bagian 4, D-37, D-198): jalan masuk kedua ke halaman Absen,
 * tanpa login, untuk staf yang tidak punya akun dashboard. Pengelola membuat tautan per karyawan dan membagikannya (WhatsApp).
 * Setelah tautan terbukti sah, semuanya sama dengan halaman berlogin `/kelola/absen`: wajah didaftarkan sekali lalu tiap
 * absen mencocokkan wajah + lokasi, lewat aksi dan aturan yang sama. Tautan tak dikenal, dicabut, karyawan nonaktif, atau
 * yang tidak lagi ikut absensi = 404 yang sama. Isi kiriman baru divalidasi setelah tautan terbukti sah.
 *
 * D-372: jadwal pribadi juga sama dengan halaman berlogin (kalender sebulan, jawab Bisa / Tidak bisa, tukar shift, ambil
 * shift kosong, waktu tidak bisa), lewat aksi yang sama. Pemegang tautan dianggap karyawan itu sendiri.
 */
final class AbsenTautanKontroler extends Kontroler
{
    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly ProfilTenant $profil,
        private readonly PencatatAudit $audit,
        private readonly PembacaKirimanAbsensi $pembaca,
    ) {}

    public function Tampilkan(Request $permintaan, string $slugTenant, string $tokenAbsen, StatusAbsensiWeb $status, PenutupAbsensiOtomatis $penutup, JadwalSaya $jadwalSaya, KalenderJadwalSaya $kalender, SlipGajiSaya $slip): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, fn (Karyawan $karyawan, int $idTenant): SymfonyResponse => $this->TampilkanHalaman($permintaan, $slugTenant, $tokenAbsen, $karyawan, $idTenant, $status, $penutup, $jadwalSaya, $kalender, $slip));
    }

    private function TampilkanHalaman(Request $permintaan, string $slugTenant, string $tokenAbsen, Karyawan $karyawan, int $idTenant, StatusAbsensiWeb $status, PenutupAbsensiOtomatis $penutup, JadwalSaya $jadwalSaya, KalenderJadwalSaya $kalender, SlipGajiSaya $slip): SymfonyResponse
    {
        // D-250: catatan yang lupa keluar ditutup dulu sesuai jam selesai jadwal.
        $penutup->TutupYangLewat(CarbonImmutable::now(), $karyawan->Id);

        return Inertia::render('Publik/Absensi', [
            'NamaToko' => app(NamaTampilUsaha::class)->UntukTenant($idTenant),
            'NamaKaryawan' => $karyawan->Nama,
            'AlamatDasar' => url("/{$slugTenant}/absen/{$tokenAbsen}"),
            'AlamatModelWajah' => asset('model-wajah'),
            'Berlogin' => false,
            'BisaDashboard' => false,
            ...$status->Ambil($karyawan),
            // D-372: jadwal pribadi & kalender sama dengan halaman berlogin. Dihitung di dalam konteks tenant tautan.
            'JadwalSaya' => $jadwalSaya->Ambil($karyawan),
            'KalenderJadwal' => $kalender->Ambil($karyawan, $permintaan->string('bulan')->toString() ?: null),
            // D-376: slip gaji yang sudah dibayar, sama dengan halaman berlogin.
            'SlipGaji' => $slip->Daftar($karyawan),
        ])->toResponse($permintaan);
    }

    /** D-376: slip gaji pemegang tautan untuk satu rekap yang sudah dibayar; selain itu 404. */
    public function Slip(Request $permintaan, string $slugTenant, string $tokenAbsen, string $rekap, SlipGajiSaya $slip): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $slugTenant, $tokenAbsen, $rekap, $slip): SymfonyResponse {
            $props = $slip->Ambil($karyawan, $rekap);
            abort_if($props === null, 404);

            return ResponsSlipGaji::Kirim($permintaan, 'Publik/SlipGaji', $props + ['AlamatKembali' => url("/{$slugTenant}/absen/{$tokenAbsen}")]);
        });
    }

    /** D-459: swafoto absen milik pemegang tautan untuk Riwayat. */
    public function Foto(string $slugTenant, string $tokenAbsen, string $absensi, string $jenis, FotoAbsenSaya $foto): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, fn (Karyawan $karyawan): SymfonyResponse => $foto->Unduh($karyawan, $absensi, $jenis));
    }

    /** PWA (D-211): manifest per tautan pribadi, supaya halaman Absen bisa dipasang ke layar utama HP. */
    public function Manifest(string $slugTenant, string $tokenAbsen): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, fn (Karyawan $karyawan, int $idTenant): SymfonyResponse => ResponsPwaAbsensi::Manifest(
            "/{$slugTenant}/absen/{$tokenAbsen}",
            app(NamaTampilUsaha::class)->UntukTenant($idTenant),
            $karyawan->Nama,
        ));
    }

    /** Service worker di jalur tautan sendiri, jadi cakupannya hanya halaman Absen ini. */
    public function PekerjaLayanan(string $slugTenant, string $tokenAbsen): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, fn (): SymfonyResponse => ResponsPwaAbsensi::PekerjaLayanan("/{$slugTenant}/absen/{$tokenAbsen}"));
    }

    public function DaftarWajah(Request $permintaan, string $slugTenant, string $tokenAbsen, DaftarkanWajahKaryawan $daftar): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $daftar): JsonResponse {
            $valid = $this->pembaca->BacaPendaftaranWajah($permintaan);
            $wajah = $daftar->Jalankan($karyawan, $valid['SidikWajah'], $valid['Foto'], $valid['Persetujuan']);

            return response()->json(['Status' => $wajah->Status->value, 'Pesan' => 'Wajah terdaftar. Anda sudah bisa absen.'], 201);
        });
    }

    /** Umpan balik langsung saat kamera menyala (D-186): hanya cocok atau tidak. */
    public function CekWajah(Request $permintaan, string $slugTenant, string $tokenAbsen, CekKecocokanWajah $cek): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, fn (Karyawan $karyawan): JsonResponse => response()->json([
            'Cocok' => $cek->Jalankan($karyawan, $this->pembaca->BacaSidikCekWajah($permintaan)),
        ]));
    }

    public function Masuk(Request $permintaan, string $slugTenant, string $tokenAbsen, CatatAbsensiWeb $catat): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $catat): JsonResponse {
            $absensi = $catat->Masuk($karyawan, $this->pembaca->BacaDataAbsen($permintaan));

            return response()->json(['Uuid' => $absensi->Uuid, 'MasukPada' => $absensi->MasukPada->toIso8601String(), 'JarakMeter' => $absensi->JarakMasukMeter, 'PerluDicek' => $absensi->PerluDicek]);
        });
    }

    public function Keluar(Request $permintaan, string $slugTenant, string $tokenAbsen, CatatAbsensiWeb $catat): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $catat): JsonResponse {
            $absensi = $catat->Keluar($karyawan, $this->pembaca->BacaDataAbsen($permintaan));

            return response()->json(['Uuid' => $absensi->Uuid, 'KeluarPada' => $absensi->KeluarPada?->toIso8601String(), 'JarakMeter' => $absensi->JarakKeluarMeter, 'PerluDicek' => $absensi->PerluDicek]);
        });
    }

    public function MintaKoreksi(Request $permintaan, string $slugTenant, string $tokenAbsen, AjukanKoreksiAbsensi $ajukan): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $ajukan): JsonResponse {
            $valid = $this->pembaca->BacaPermintaanKoreksi($permintaan);
            $baris = $ajukan->Jalankan($karyawan, $valid['Jenis'], $valid['Alasan']);

            return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value], 201);
        });
    }

    /** D-251: ajukan tukar shift ke rekan. Jadwal baru berubah setelah rekan menerima dan pengelola menyetujui. */
    public function AjukanTukarShift(Request $permintaan, string $slugTenant, string $tokenAbsen, KelolaTukarShift $tukar): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $tukar): JsonResponse {
            $valid = $this->pembaca->BacaTukarShift($permintaan);
            $baris = $tukar->Ajukan($karyawan, $valid['UuidJadwal'], $valid['UuidRekan'], $valid['UuidJadwalRekan'], $valid['Alasan']);

            return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value], 201);
        });
    }

    public function TanggapiTukarShift(Request $permintaan, string $slugTenant, string $tokenAbsen, string $tukarShift, KelolaTukarShift $tukar): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $tukarShift, $tukar): JsonResponse {
            $baris = $tukar->Tanggapi($karyawan, $tukarShift, $this->pembaca->BacaTanggapanTukar($permintaan));

            return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
        });
    }

    public function BatalkanTukarShift(string $slugTenant, string $tokenAbsen, string $tukarShift, KelolaTukarShift $tukar): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($tukarShift, $tukar): JsonResponse {
            $baris = $tukar->Batalkan($karyawan, $tukarShift);

            return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
        });
    }

    /** D-361: terima atau tolak (beralasan) shift terbit milik sendiri. */
    public function KonfirmasiJadwal(Request $permintaan, string $slugTenant, string $tokenAbsen, string $jadwal, KonfirmasiJadwalKaryawan $konfirmasi): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($permintaan, $jadwal, $konfirmasi): JsonResponse {
            $valid = $this->pembaca->BacaKonfirmasiJadwal($permintaan);
            $baris = $konfirmasi->Jalankan($karyawan, $jadwal, $valid['Terima'] ? KonfirmasiJadwal::Diterima : KonfirmasiJadwal::Ditolak, $valid['Alasan']);

            return response()->json(['Uuid' => $baris->Uuid, 'Konfirmasi' => $baris->Konfirmasi?->value]);
        });
    }

    /** D-361: ambil shift kosong di outlet pangkalan, menunggu persetujuan pengelola. */
    public function AmbilShiftTerbuka(string $slugTenant, string $tokenAbsen, string $shiftTerbuka, KelolaShiftTerbuka $kelola): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, function (Karyawan $karyawan) use ($shiftTerbuka, $kelola): JsonResponse {
            $baris = $kelola->Ambil($karyawan, $shiftTerbuka);

            return response()->json(['Uuid' => $baris->Uuid, 'Status' => $baris->Status->value]);
        });
    }

    /** D-361: waktu rutin mingguan saat tidak bisa bekerja. */
    public function SimpanKetersediaan(Request $permintaan, string $slugTenant, string $tokenAbsen, SimpanKetersediaanKaryawan $simpan): SymfonyResponse
    {
        return $this->DenganKaryawan($slugTenant, $tokenAbsen, fn (Karyawan $karyawan): JsonResponse => response()->json([
            'Jumlah' => $simpan->Jalankan($karyawan, $this->pembaca->BacaKetersediaan($permintaan)),
        ]));
    }

    /** @param Closure(Karyawan, int): SymfonyResponse $kerja */
    private function DenganKaryawan(string $slugTenant, string $tokenAbsen, Closure $kerja): SymfonyResponse
    {
        $idTenant = $this->profil->CariIdDariSlug($slugTenant);
        abort_if($idTenant === null || strlen($tokenAbsen) !== AturTautanAbsen::PANJANG_TOKEN, 404);
        $this->konteks->Atur($idTenant);
        // Halaman publik tanpa perantara audit: jejak percobaan (di luar radius, wajah tidak cocok) tetap ber-IP.
        $this->audit->AturKonteks(null, request()->ip(), request()->userAgent());

        try {
            $karyawan = Karyawan::query()->wajibAbsen()->where('HashTokenAbsen', AturTautanAbsen::Hash($tokenAbsen))->first();
            abort_if(! $karyawan instanceof Karyawan, 404);

            return $kerja($karyawan, $idTenant);
        } finally {
            $this->konteks->Kosongkan();
        }
    }
}
