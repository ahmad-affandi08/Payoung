<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Absensi;

use App\Domain\Karyawan\Aksi\SimpanKetersediaanKaryawan;
use App\Domain\Karyawan\Data\DataAbsensiWeb;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;

/**
 * Validasi kiriman halaman Absen (F-18 bagian 4, D-37, D-180, D-198), dipakai bersama oleh halaman berlogin
 * `/kelola/absen` dan tautan pribadi `/{slug}/absen/{token}`: dua pintu masuk, satu aturan.
 */
final class PembacaKirimanAbsensi
{
    /** Pola derajat desimal (lintang & bujur) dari Geolocation API. */
    private const POLA_KOORDINAT = '/^-?\d{1,3}(\.\d{1,12})?$/';

    /** @return array{SidikWajah: list<list<int>>, Foto: list<string>, Persetujuan: bool} */
    public function BacaPendaftaranWajah(Request $permintaan): array
    {
        $valid = $permintaan->validate([
            'SidikWajah' => ['required', 'array', 'max:'.(int) config('karyawan.JumlahFotoDaftarWajah')],
            'SidikWajah.*' => ['array', 'max:1024'],
            'SidikWajah.*.*' => ['integer'],
            'Foto' => ['required', 'array', 'max:'.(int) config('karyawan.JumlahFotoDaftarWajah')],
            'Foto.*' => ['string', 'max:450000'],
            'Persetujuan' => ['required', 'boolean'],
        ]);

        return [
            'SidikWajah' => array_values((array) $valid['SidikWajah']),
            'Foto' => array_values((array) $valid['Foto']),
            'Persetujuan' => (bool) $valid['Persetujuan'],
        ];
    }

    /** @return list<int> */
    public function BacaSidikCekWajah(Request $permintaan): array
    {
        $valid = $permintaan->validate([
            'SidikWajah' => ['required', 'array', 'max:1024'],
            'SidikWajah.*' => ['integer'],
        ]);

        return array_values((array) $valid['SidikWajah']);
    }

    public function BacaDataAbsen(Request $permintaan): DataAbsensiWeb
    {
        $valid = $permintaan->validate([
            'Uuid' => ['required', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/'],
            'Lintang' => ['required', 'string', 'regex:'.self::POLA_KOORDINAT],
            'Bujur' => ['required', 'string', 'regex:'.self::POLA_KOORDINAT],
            'AkurasiMeter' => ['required', 'integer', 'min:0', 'max:100000'],
            'SidikWajah' => ['required', 'array', 'max:1024'],
            'SidikWajah.*' => ['integer'],
            // Hanya dikirim halaman bila aturan menyimpan foto bukti; server yang memastikan wajib-tidaknya.
            'Swafoto' => ['nullable', 'string', 'max:450000'],
            // D-347: skor keaslian wajah dari HP; server yang menilai ambangnya.
            'SkorAsli' => ['nullable', 'numeric', 'between:0,1'],
            'SkorHidup' => ['nullable', 'numeric', 'between:0,1'],
        ]);
        $lintang = BigDecimal::of((string) $valid['Lintang']);
        $bujur = BigDecimal::of((string) $valid['Bujur']);

        if ($lintang->abs()->isGreaterThan(90) || $bujur->abs()->isGreaterThan(180)) {
            abort(422, 'Koordinat di luar jangkauan.');
        }

        return new DataAbsensiWeb(
            uuid: (string) $valid['Uuid'],
            lintang: (string) $lintang->toScale(7, RoundingMode::HalfUp),
            bujur: (string) $bujur->toScale(7, RoundingMode::HalfUp),
            akurasiMeter: (int) $valid['AkurasiMeter'],
            sidikWajah: array_values((array) $valid['SidikWajah']),
            swafoto: is_string($valid['Swafoto'] ?? null) ? $valid['Swafoto'] : null,
            skorAsli: $this->BacaSkor($valid['SkorAsli'] ?? null),
            skorHidup: $this->BacaSkor($valid['SkorHidup'] ?? null),
        );
    }

    /** Skor keaslian 0–1 sebagai desimal teks 4 angka; kosong = tidak dikirim. */
    private function BacaSkor(mixed $nilai): ?string
    {
        return is_numeric($nilai) ? (string) BigDecimal::of((string) $nilai)->toScale(4, RoundingMode::HalfUp) : null;
    }

    /** @return array{Jenis: string, Alasan: string} */
    public function BacaPermintaanKoreksi(Request $permintaan): array
    {
        $valid = $permintaan->validate([
            'Jenis' => ['required', 'string', 'in:Masuk,Keluar'],
            'Alasan' => ['required', 'string', 'max:200'],
        ]);

        return ['Jenis' => (string) $valid['Jenis'], 'Alasan' => (string) $valid['Alasan']];
    }

    /**
     * D-251: ajukan tukar shift ke rekan.
     *
     * @return array{UuidJadwal: string, UuidRekan: string, UuidJadwalRekan: string|null, Alasan: string}
     */
    public function BacaTukarShift(Request $permintaan): array
    {
        $valid = $permintaan->validate([
            'UuidJadwal' => ['required', 'string', 'ulid'],
            'UuidRekan' => ['required', 'string', 'ulid'],
            'UuidJadwalRekan' => ['nullable', 'string', 'ulid'],
            'Alasan' => ['nullable', 'string', 'max:200'],
        ]);

        return [
            'UuidJadwal' => (string) $valid['UuidJadwal'],
            'UuidRekan' => (string) $valid['UuidRekan'],
            'UuidJadwalRekan' => ($valid['UuidJadwalRekan'] ?? '') === '' ? null : (string) $valid['UuidJadwalRekan'],
            'Alasan' => (string) ($valid['Alasan'] ?? ''),
        ];
    }

    /** D-251: rekan menerima atau menolak permintaan tukar. */
    public function BacaTanggapanTukar(Request $permintaan): bool
    {
        return (bool) $permintaan->validate(['Terima' => ['required', 'boolean']])['Terima'];
    }

    /**
     * D-361: terima atau tolak (beralasan) shift terbit milik sendiri.
     *
     * @return array{Terima: bool, Alasan: string|null}
     */
    public function BacaKonfirmasiJadwal(Request $permintaan): array
    {
        $valid = $permintaan->validate([
            'Terima' => ['required', 'boolean'],
            'Alasan' => ['nullable', 'string', 'max:200'],
        ]);

        return ['Terima' => (bool) $valid['Terima'], 'Alasan' => isset($valid['Alasan']) ? (string) $valid['Alasan'] : null];
    }

    /**
     * D-361: waktu rutin mingguan saat tidak bisa bekerja.
     *
     * @return list<array{HariKe: int, JamMulai: string|null, JamSelesai: string|null, Catatan: string|null}>
     */
    public function BacaKetersediaan(Request $permintaan): array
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

        return array_values(array_map(fn (array $b): array => [
            'HariKe' => (int) $b['HariKe'],
            'JamMulai' => ($b['JamMulai'] ?? '') === '' ? null : (string) $b['JamMulai'],
            'JamSelesai' => ($b['JamSelesai'] ?? '') === '' ? null : (string) $b['JamSelesai'],
            'Catatan' => ($b['Catatan'] ?? '') === '' ? null : (string) $b['Catatan'],
        ], $baris));
    }
}
