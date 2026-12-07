<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Karyawan\Aksi\SimpanAturanKehadiran;
use App\Domain\Karyawan\Kueri\AturanKehadiranTenant;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Tenant\Layanan\PemeriksaFiturTenant;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aturan kehadiran tenant (F-18 bagian 5, D-44), `/kelola/karyawan/aturan-kehadiran`: bagaimana jadwal kerja dipakai
 * absensi (wajib berjadwal, batas masuk awal, toleransi, ambang lembur) dan notifikasi WhatsApp (pengingat shift,
 * peringatan terlambat/belum masuk). Lihat `karyawan.lihat`; ubah `karyawan.kelola`.
 */
final class AturanKehadiranKontroler extends DasarKelolaKontroler
{
    public function Tampil(AturanKehadiranTenant $aturan, PemeriksaFiturTenant $fitur): Response
    {
        return Inertia::render('Kelola/Karyawan/AturanKehadiran', [
            'Aturan' => $aturan->Ambil(),
            'WhatsappAktif' => $fitur->CekAktif($this->IdTenant(), PemeriksaFiturTenant::KUNCI_WHATSAPP),
            'Izin' => ['Kelola' => app(AksesPengguna::class)->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::KaryawanKelola)],
        ]);
    }

    public function Simpan(Request $permintaan, SimpanAturanKehadiran $simpan, AturanKehadiranTenant $aturan): RedirectResponse
    {
        $saatIni = $aturan->Ambil();
        $data = $permintaan->validate([
            'WajibJadwal' => ['required', 'boolean'],
            'MasukPalingAwalMenit' => ['required', 'integer'],
            'ToleransiTerlambatMenit' => ['required', 'integer'],
            'ToleransiPulangCepatMenit' => ['required', 'integer'],
            'LemburSetelahMenit' => ['required', 'integer'],
            'PengingatShiftAktif' => ['required', 'boolean'],
            'PengingatShiftMenitSebelum' => ['required', 'integer'],
            'PeringatanPengelolaAktif' => ['required', 'boolean'],
            'PeringatanPengelolaSetelahMenit' => ['required', 'integer'],
            // D-180: tidak dikirim = nilai tersimpan tidak berubah.
            'SimpanFotoBukti' => ['sometimes', 'boolean'],
            'TolakDiLuarRadius' => ['sometimes', 'boolean'],
            // D-347: tidak dikirim = nilai tersimpan tidak berubah.
            'TerimaKeaslianRendah' => ['sometimes', 'boolean'],
            // D-250: tidak dikirim = nilai tersimpan tidak berubah.
            'TutupOtomatisAktif' => ['sometimes', 'boolean'],
            'TutupOtomatisSetelahMenit' => ['sometimes', 'integer'],
            // D-361: tidak dikirim = nilai tersimpan tidak berubah, null = tidak dipakai.
            'BatasJamMingguan' => ['sometimes', 'nullable', 'integer'],
            'JedaIstirahatMinimalJam' => ['sometimes', 'nullable', 'integer'],
            'JadwalPerluTerbit' => ['sometimes', 'boolean'],
            'TargetPersenBiayaStaf' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'TransaksiPerStafPerJam' => ['sometimes', 'nullable', 'integer'],
            // D-369: tidak dikirim = nilai tersimpan tidak berubah, null = tidak dipakai.
            'LiburMinimalPerMinggu' => ['sometimes', 'nullable', 'integer'],
        ], [
            'TargetPersenBiayaStaf.regex' => 'Isi persen dengan angka, misal 25 atau 22.5.',
            '*.required' => 'Lengkapi isian ini.',
            '*.integer' => 'Isi dengan bilangan bulat (menit).',
        ]);
        $simpan->Jalankan([
            'WajibJadwal' => (bool) $data['WajibJadwal'],
            'MasukPalingAwalMenit' => (int) $data['MasukPalingAwalMenit'],
            'ToleransiTerlambatMenit' => (int) $data['ToleransiTerlambatMenit'],
            'ToleransiPulangCepatMenit' => (int) $data['ToleransiPulangCepatMenit'],
            'LemburSetelahMenit' => (int) $data['LemburSetelahMenit'],
            'PengingatShiftAktif' => (bool) $data['PengingatShiftAktif'],
            'PengingatShiftMenitSebelum' => (int) $data['PengingatShiftMenitSebelum'],
            'PeringatanPengelolaAktif' => (bool) $data['PeringatanPengelolaAktif'],
            'PeringatanPengelolaSetelahMenit' => (int) $data['PeringatanPengelolaSetelahMenit'],
            'SimpanFotoBukti' => (bool) ($data['SimpanFotoBukti'] ?? $saatIni['SimpanFotoBukti']),
            'TolakDiLuarRadius' => (bool) ($data['TolakDiLuarRadius'] ?? $saatIni['TolakDiLuarRadius']),
            'TerimaKeaslianRendah' => (bool) ($data['TerimaKeaslianRendah'] ?? $saatIni['TerimaKeaslianRendah']),
            'TutupOtomatisAktif' => (bool) ($data['TutupOtomatisAktif'] ?? $saatIni['TutupOtomatisAktif']),
            'TutupOtomatisSetelahMenit' => (int) ($data['TutupOtomatisSetelahMenit'] ?? $saatIni['TutupOtomatisSetelahMenit']),
            'BatasJamMingguan' => array_key_exists('BatasJamMingguan', $data) ? self::BulatAtauKosong($data['BatasJamMingguan']) : $saatIni['BatasJamMingguan'],
            'JedaIstirahatMinimalJam' => array_key_exists('JedaIstirahatMinimalJam', $data) ? self::BulatAtauKosong($data['JedaIstirahatMinimalJam']) : $saatIni['JedaIstirahatMinimalJam'],
            'JadwalPerluTerbit' => (bool) ($data['JadwalPerluTerbit'] ?? $saatIni['JadwalPerluTerbit']),
            'TargetPersenBiayaStaf' => array_key_exists('TargetPersenBiayaStaf', $data) ? (($data['TargetPersenBiayaStaf'] ?? '') === '' ? null : (string) BigDecimal::of((string) $data['TargetPersenBiayaStaf'])->toScale(2)) : $saatIni['TargetPersenBiayaStaf'],
            'TransaksiPerStafPerJam' => array_key_exists('TransaksiPerStafPerJam', $data) ? self::BulatAtauKosong($data['TransaksiPerStafPerJam']) : $saatIni['TransaksiPerStafPerJam'],
            'LiburMinimalPerMinggu' => array_key_exists('LiburMinimalPerMinggu', $data) ? self::BulatAtauKosong($data['LiburMinimalPerMinggu']) : $saatIni['LiburMinimalPerMinggu'],
        ], $this->Pelaku()->Id);

        return back()->with('Kilat', 'Aturan kehadiran disimpan.');
    }

    private static function BulatAtauKosong(mixed $nilai): ?int
    {
        return $nilai === null || $nilai === '' ? null : (int) $nilai;
    }
}
