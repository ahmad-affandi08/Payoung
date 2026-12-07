<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Karyawan\Aksi\IsiMassalJadwal;
use App\Domain\Karyawan\Aksi\IsiMassalJadwalSebulan;
use App\Domain\Karyawan\Aksi\KelolaShiftTerbuka;
use App\Domain\Karyawan\Aksi\SalinJadwalMingguLalu;
use App\Domain\Karyawan\Aksi\SimpanJadwalMingguan;
use App\Domain\Karyawan\Aksi\SimpanKebutuhanStaf;
use App\Domain\Karyawan\Aksi\SusunJadwalOtomatis;
use App\Domain\Karyawan\Aksi\TerbitkanJadwalMingguan;
use App\Domain\Karyawan\Aksi\UmumkanJadwalMingguan;
use App\Domain\Karyawan\Data\DataJadwalMingguan;
use App\Domain\Karyawan\Kueri\AturanKehadiranTenant;
use App\Domain\Karyawan\Kueri\JadwalMingguan;
use App\Domain\Karyawan\Layanan\PenyusunSaranStaf;
use App\Domain\Laporan\Kueri\LaporanPenjualan;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use App\Domain\Organisasi\Kueri\TanggalBisnisOutlet;
use App\Domain\Penjualan\Data\DataSaringLaporanPenjualan;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Jadwal kerja mingguan per outlet (F-18, EMP-02, `/kelola/karyawan/jadwal?outlet=&minggu=`): isian Senin–Minggu per
 * karyawan, simpan, dan salin minggu lalu. Lihat `karyawan.lihat`; ubah `karyawan.kelola`. Outlet di luar akses = 404.
 *
 * D-361: terbitkan draf (opsional langsung dikirim lewat WhatsApp), susun otomatis sebagai draf, shift kosong, dan
 * data pembanding: perkiraan penjualan per hari + saran staf per jam dari penjualan 4 minggu terakhir (hanya bagi yang
 * boleh melihat laporan penjualan) dan upah sejam untuk perkiraan biaya staf (hanya bagi yang boleh mengelola gaji).
 */
final class JadwalKerjaKontroler extends DasarKelolaKontroler
{
    public function Tampil(Request $permintaan, JadwalMingguan $jadwal, PetaUuidOutlet $peta): Response
    {
        $opsi = $peta->AmbilRingkas($this->IdOutletBoleh(), true);
        $uuid = $permintaan->query('outlet');
        $outlet = is_string($uuid) && $uuid !== '' ? $this->CariOutlet($uuid) : null;
        $idOutlet = $outlet === null ? ($opsi[0]['Id'] ?? null) : $outlet->Id;
        $senin = self::AmbilSenin($permintaan->query('minggu'), $idOutlet);
        $akses = app(AksesPengguna::class);
        $izinGaji = $akses->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::KaryawanGajiKelola);
        $izinPenjualan = $akses->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::LaporanPenjualanLihat);

        return Inertia::render('Kelola/Karyawan/Jadwal', [
            'OpsiOutlet' => array_map(fn (array $o): array => ['Uuid' => $o['Uuid'], 'Nama' => $o['Nama']], $opsi),
            'UuidOutlet' => $outlet === null ? ($opsi[0]['Uuid'] ?? null) : $outlet->Uuid,
            'Senin' => $senin->toDateString(),
            'HariIni' => ($idOutlet === null ? app(TanggalBisnisOutlet::class)->Hitung(null) : app(TanggalBisnisOutlet::class)->HitungKalender($idOutlet))->toDateString(),
            'Jadwal' => $idOutlet === null ? null : $jadwal->Ambil($idOutlet, $senin, $izinGaji),
            'Penjualan' => $idOutlet === null || ! $izinPenjualan ? null : self::SusunSaran($idOutlet),
            'Izin' => [
                'Kelola' => $akses->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::KaryawanKelola),
                'Gaji' => $izinGaji,
                'Penjualan' => $izinPenjualan,
            ],
        ]);
    }

    public function Simpan(Request $permintaan, SimpanJadwalMingguan $simpan): RedirectResponse
    {
        $valid = $permintaan->validate([
            'UuidOutlet' => ['required', 'string', 'ulid'],
            'Senin' => ['required', 'date_format:Y-m-d'],
            'Sel' => ['present', 'array', 'max:700'],
            'Sel.*.UuidKaryawan' => ['required', 'string', 'ulid'],
            'Sel.*.Tanggal' => ['required', 'date_format:Y-m-d'],
            // Bentuk lama (satu shift per hari): JamMulai/JamSelesai, kosong = hapus.
            'Sel.*.JamMulai' => ['nullable', 'string', 'size:5'],
            'Sel.*.JamSelesai' => ['nullable', 'string', 'size:5'],
            // D-251: daftar shift per hari, daftar kosong = hapus.
            'Sel.*.Shift' => ['sometimes', 'array', 'max:6'],
            'Sel.*.Shift.*.JamMulai' => ['required', 'string', 'size:5'],
            'Sel.*.Shift.*.JamSelesai' => ['required', 'string', 'size:5'],
            'Sel.*.Shift.*.UuidShift' => ['nullable', 'string', 'ulid'],
        ], attributes: ['UuidOutlet' => 'outlet', 'Senin' => 'minggu']);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $senin = self::AmbilSenin($valid['Senin'], $outlet->Id);
        /** @var list<array{UuidKaryawan: string, Tanggal: string, JamMulai?: string|null, JamSelesai?: string|null, Shift?: list<array{JamMulai: string, JamSelesai: string, UuidShift?: string|null}>}> $sel */
        $sel = $valid['Sel'];
        $jumlah = $simpan->Jalankan(new DataJadwalMingguan(
            $outlet->Id,
            $senin,
            array_map(function (array $s): array {
                if (array_key_exists('Shift', $s)) {
                    $shift = array_map(fn (array $x): array => ['JamMulai' => $x['JamMulai'], 'JamSelesai' => $x['JamSelesai'], 'UuidShift' => ($x['UuidShift'] ?? '') === '' ? null : $x['UuidShift']], $s['Shift']);
                } else {
                    $shift = ($s['JamMulai'] ?? '') === '' ? [] : [['JamMulai' => (string) $s['JamMulai'], 'JamSelesai' => (string) ($s['JamSelesai'] ?? ''), 'UuidShift' => null]];
                }

                return ['UuidKaryawan' => $s['UuidKaryawan'], 'Tanggal' => $s['Tanggal'], 'Shift' => $shift];
            }, $sel),
            $this->Pelaku()->Id,
        ));

        return back()->with('Kilat', $jumlah === 0 ? 'Tidak ada perubahan jadwal.' : "Jadwal {$outlet->Nama} disimpan ({$jumlah} hari berubah).");
    }

    /**
     * D-251: satu shift bernama diterapkan ke banyak karyawan dan hari sekaligus (hanya hari yang masih kosong).
     * D-343: dengan `Bulan` + `HariPekan`, isian berlaku untuk seluruh bulan mulai hari ini (bukan hanya satu minggu).
     */
    public function IsiMassal(Request $permintaan, IsiMassalJadwal $isi, IsiMassalJadwalSebulan $isiSebulan): RedirectResponse
    {
        $valid = $permintaan->validate([
            'UuidOutlet' => ['required', 'string', 'ulid'],
            'Senin' => ['required_without:Bulan', 'date_format:Y-m-d'],
            'Bulan' => ['nullable', 'date_format:Y-m'],
            'UuidShift' => ['required', 'string', 'ulid'],
            'UuidKaryawan' => ['required', 'array', 'min:1', 'max:200'],
            'UuidKaryawan.*' => ['required', 'string', 'ulid'],
            'Tanggal' => ['required_without:Bulan', 'array', 'min:1', 'max:7'],
            'Tanggal.*' => ['required', 'date_format:Y-m-d'],
            'HariPekan' => ['required_with:Bulan', 'array', 'min:1', 'max:7'],
            'HariPekan.*' => ['required', 'integer', 'between:1,7'],
        ], attributes: ['UuidShift' => 'shift', 'UuidKaryawan' => 'karyawan', 'Tanggal' => 'hari', 'HariPekan' => 'hari', 'Bulan' => 'bulan']);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $hasil = isset($valid['Bulan'])
            ? $isiSebulan->Jalankan(
                $outlet->Id,
                (string) $valid['Bulan'],
                array_values(array_map('intval', $valid['HariPekan'])),
                (string) $valid['UuidShift'],
                array_values($valid['UuidKaryawan']),
                app(TanggalBisnisOutlet::class)->HitungKalender($outlet->Id),
                $this->Pelaku()->Id,
            )
            : $isi->Jalankan($outlet->Id, self::AmbilSenin($valid['Senin'], $outlet->Id), (string) $valid['UuidShift'], array_values($valid['UuidKaryawan']), array_values($valid['Tanggal']), $this->Pelaku()->Id);

        return back()->with('Kilat', $hasil['Terisi'] === 0
            ? 'Tidak ada hari kosong yang bisa diisi.'
            : "{$hasil['Terisi']} jadwal terisi".($hasil['Dilewati'] > 0 ? ", {$hasil['Dilewati']} hari dilewati karena sudah berjadwal, bertumpuk, atau hari libur tetap." : '.'));
    }

    public function SimpanKebutuhan(Request $permintaan, SimpanKebutuhanStaf $simpan): RedirectResponse
    {
        $valid = $permintaan->validate([
            'UuidOutlet' => ['required', 'string', 'ulid'],
            'Baris' => ['present', 'array', 'max:70'],
            'Baris.*.HariKe' => ['required', 'integer', 'between:1,7'],
            'Baris.*.JamMulai' => ['required', 'string', 'size:5'],
            'Baris.*.JamSelesai' => ['required', 'string', 'size:5'],
            'Baris.*.Minimal' => ['required', 'integer', 'between:1,99'],
        ]);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $jumlah = $simpan->Jalankan($outlet->Id, array_values(array_map(fn (array $b): array => [
            'HariKe' => (int) $b['HariKe'],
            'JamMulai' => (string) $b['JamMulai'],
            'JamSelesai' => (string) $b['JamSelesai'],
            'Minimal' => (int) $b['Minimal'],
        ], $valid['Baris'])), $this->Pelaku()->Id);

        return back()->with('Kilat', $jumlah === 0 ? 'Kebutuhan staf dihapus.' : "Kebutuhan staf disimpan ({$jumlah} aturan).");
    }

    public function Umumkan(Request $permintaan, UmumkanJadwalMingguan $umumkan): RedirectResponse
    {
        $valid = $permintaan->validate(['UuidOutlet' => ['required', 'string', 'ulid'], 'Senin' => ['required', 'date_format:Y-m-d']]);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);

        try {
            $jumlah = $umumkan->Jalankan($outlet->Id, self::AmbilSenin($valid['Senin'], $outlet->Id), $this->Pelaku()->Id);
        } catch (PelanggaranAturanBisnis $galat) {
            return back()->withErrors(['Umum' => $galat->getMessage()]);
        }

        return back()->with('Kilat', "Jadwal sedang dikirim lewat WhatsApp ke {$jumlah} karyawan.");
    }

    public function Salin(Request $permintaan, SalinJadwalMingguLalu $salin): RedirectResponse
    {
        $valid = $permintaan->validate(['UuidOutlet' => ['required', 'string', 'ulid'], 'Senin' => ['required', 'date_format:Y-m-d']]);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $jumlah = $salin->Jalankan($outlet->Id, self::AmbilSenin($valid['Senin'], $outlet->Id), $this->Pelaku()->Id);

        return back()->with('Kilat', $jumlah === 0 ? 'Tidak ada jadwal minggu lalu yang bisa disalin.' : "Jadwal {$jumlah} hari disalin dari minggu lalu.");
    }

    /** D-361: terbitkan draf minggu ini, opsional langsung dikirim ke karyawan lewat WhatsApp. */
    public function Terbitkan(Request $permintaan, TerbitkanJadwalMingguan $terbitkan, UmumkanJadwalMingguan $umumkan): RedirectResponse
    {
        $valid = $permintaan->validate([
            'UuidOutlet' => ['required', 'string', 'ulid'],
            'Senin' => ['required', 'date_format:Y-m-d'],
            'Kirim' => ['sometimes', 'boolean'],
        ]);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $senin = self::AmbilSenin($valid['Senin'], $outlet->Id);
        $jumlah = $terbitkan->Jalankan($outlet->Id, $senin, $this->Pelaku()->Id);

        if ($jumlah === 0) {
            return back()->with('Kilat', 'Tidak ada draf yang perlu diterbitkan.');
        }

        if (! (bool) ($valid['Kirim'] ?? false)) {
            return back()->with('Kilat', "{$jumlah} shift diterbitkan. Karyawan sudah bisa melihatnya di halaman Absen.");
        }

        try {
            $penerima = $umumkan->Jalankan($outlet->Id, $senin, $this->Pelaku()->Id);
        } catch (PelanggaranAturanBisnis $galat) {
            return back()->with('Kilat', "{$jumlah} shift diterbitkan, tetapi belum terkirim lewat WhatsApp: {$galat->getMessage()}");
        }

        return back()->with('Kilat', "{$jumlah} shift diterbitkan dan sedang dikirim lewat WhatsApp ke {$penerima} karyawan.");
    }

    /** D-361: susun jadwal minggu ini otomatis dari kebutuhan staf (atau saran dari penjualan) sebagai draf. */
    public function SusunOtomatis(Request $permintaan, SusunJadwalOtomatis $susun, AturanKehadiranTenant $aturan): RedirectResponse
    {
        $valid = $permintaan->validate(['UuidOutlet' => ['required', 'string', 'ulid'], 'Senin' => ['required', 'date_format:Y-m-d']]);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $senin = self::AmbilSenin($valid['Senin'], $outlet->Id);
        $saran = $aturan->Ambil()['TransaksiPerStafPerJam'] === null ? [] : PenyusunSaranStaf::SusunKebutuhan(self::SusunSaran($outlet->Id)['SaranPerJam']);

        try {
            $hasil = $susun->Jalankan($outlet->Id, $senin, app(TanggalBisnisOutlet::class)->HitungKalender($outlet->Id), $saran, $this->Pelaku()->Id);
        } catch (PelanggaranAturanBisnis $galat) {
            return back()->withErrors(['Umum' => $galat->getMessage()]);
        }

        $pesan = $hasil['Terisi'] === 0 ? 'Tidak ada shift yang bisa ditambahkan.' : "{$hasil['Terisi']} shift disusun sebagai draf. Periksa lalu terbitkan.";

        return back()->with('Kilat', $pesan.($hasil['TidakTerpenuhi'] > 0 ? " {$hasil['TidakTerpenuhi']} kebutuhan staf belum terpenuhi karena tidak ada karyawan yang bisa." : ''));
    }

    /** D-361: buat shift kosong yang bisa diambil karyawan outlet ini. */
    public function BuatShiftTerbuka(Request $permintaan, KelolaShiftTerbuka $kelola): RedirectResponse
    {
        $valid = $permintaan->validate([
            'UuidOutlet' => ['required', 'string', 'ulid'],
            'Tanggal' => ['required', 'date_format:Y-m-d'],
            'JamMulai' => ['required', 'string', 'size:5'],
            'JamSelesai' => ['required', 'string', 'size:5'],
            'UuidShift' => ['nullable', 'string', 'ulid'],
            'Jumlah' => ['required', 'integer', 'between:1,'.KelolaShiftTerbuka::MAKS_SEKALI_BUAT],
            'Catatan' => ['nullable', 'string', 'max:200'],
        ], attributes: ['Tanggal' => 'tanggal', 'JamMulai' => 'jam mulai', 'JamSelesai' => 'jam selesai', 'Jumlah' => 'jumlah']);
        $outlet = $this->CariOutlet((string) $valid['UuidOutlet']);
        $jumlah = $kelola->Buat(
            $outlet->Id,
            (string) $valid['Tanggal'],
            (string) $valid['JamMulai'],
            (string) $valid['JamSelesai'],
            ($valid['UuidShift'] ?? '') === '' ? null : (string) $valid['UuidShift'],
            (int) $valid['Jumlah'],
            isset($valid['Catatan']) ? (string) $valid['Catatan'] : null,
            $this->Pelaku()->Id,
        );

        return back()->with('Kilat', "{$jumlah} shift kosong dibuat. Karyawan {$outlet->Nama} bisa mengambilnya dari halaman Absen.");
    }

    public function BatalkanShiftTerbuka(string $shiftTerbuka, KelolaShiftTerbuka $kelola): RedirectResponse
    {
        $kelola->Batalkan($shiftTerbuka, $this->Pelaku()->Id, $this->IdOutletBoleh());

        return back()->with('Kilat', 'Shift kosong dibatalkan.');
    }

    public function PutuskanShiftTerbuka(Request $permintaan, string $shiftTerbuka, KelolaShiftTerbuka $kelola): RedirectResponse
    {
        $setuju = (bool) $permintaan->validate(['Setuju' => ['required', 'boolean']])['Setuju'];
        $kelola->Putuskan($shiftTerbuka, $setuju, $this->Pelaku()->Id, $this->IdOutletBoleh());

        return back()->with('Kilat', $setuju ? 'Shift kosong diberikan dan sudah masuk jadwal karyawan.' : 'Pengambilan shift kosong ditolak. Shift kembali bisa diambil.');
    }

    /**
     * Perkiraan penjualan per hari dan saran staf per jam dari penjualan 4 minggu terakhir (sampai kemarin) outlet ini.
     *
     * @return array{PerkiraanHarian: array<int, string>, SaranPerJam: list<array{HariKe: int, Jam: int, RataTransaksi: string, Saran: int}>, TransaksiPerStafPerJam: int|null}
     */
    private static function SusunSaran(int $idOutlet): array
    {
        $hariIni = CarbonImmutable::parse(app(TanggalBisnisOutlet::class)->HitungKalender($idOutlet)->toDateString(), 'UTC');
        $minggu = 4;
        $sel = app(LaporanPenjualan::class)->PerJam(new DataSaringLaporanPenjualan($hariIni->subDays($minggu * 7), $hariIni->subDay(), [$idOutlet]))['Sel'];
        $perStaf = app(AturanKehadiranTenant::class)->Ambil()['TransaksiPerStafPerJam'];

        return [...PenyusunSaranStaf::Susun($sel, $minggu, $perStaf), 'TransaksiPerStafPerJam' => $perStaf];
    }

    /** Senin dari tanggal `YYYY-MM-DD` (atau minggu ini menurut tanggal bisnis outlet). */
    private static function AmbilSenin(mixed $tanggal, ?int $idOutlet): CarbonImmutable
    {
        $dasar = is_string($tanggal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $tanggal, 'UTC')
            : null;
        $dasar = $dasar instanceof CarbonImmutable ? $dasar : CarbonImmutable::parse(app(TanggalBisnisOutlet::class)->Hitung($idOutlet)->toDateString(), 'UTC');

        return $dasar->startOfWeek(CarbonImmutable::MONDAY);
    }
}
