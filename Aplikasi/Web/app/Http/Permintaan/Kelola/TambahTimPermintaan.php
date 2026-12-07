<?php

declare(strict_types=1);

namespace App\Http\Permintaan\Kelola;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Data\DataKaryawan;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\SatuanTarif;
use App\Domain\Karyawan\Enum\SiklusGaji;
use Illuminate\Validation\Rule;

/**
 * D-101: satu formulir "Tambah anggota tim". `Akses` memilih apa yang dibuat:
 * - `Kasir`: akun masuk aplikasi kasir dengan PIN (tanpa email);
 * - `Dashboard`: akun dengan email + kata sandi awal untuk dashboard (PIN opsional);
 * - `Tanpa`: hanya data karyawan (dijadwalkan & digaji, tanpa akun masuk).
 * Untuk dua yang pertama, aturan peran/outlet/PIN/kata sandi sama dengan tambah pengguna (D-22).
 */
final class TambahTimPermintaan extends TambahPenggunaPermintaan
{
    private const ANGKA = ['nullable', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'];

    protected function prepareForValidation(): void
    {
        // Kasir = tanpa email, apa pun yang sempat diketik sebelum pindah jenis.
        if ($this->input('Akses') === 'Kasir') {
            $this->merge(['Email' => null, 'KataSandi' => null]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $karyawan = [
            'LevelStaf' => ['nullable', 'string', 'max:40'],
            'GajiPokok' => self::ANGKA,
            'SiklusGaji' => ['nullable', 'string', Rule::enum(SiklusGaji::class)],
            'DasarGaji' => ['nullable', 'string', Rule::enum(DasarGaji::class)],
            'TarifLemburPerJam' => self::ANGKA,
            'PotonganTerlambatPerMenit' => self::ANGKA,
            'PotonganTidakMasukPerHari' => self::ANGKA,
            // D-358: kosong = rupiah.
            'SatuanTarifLembur' => ['nullable', 'string', Rule::enum(SatuanTarif::class)],
            'SatuanPotonganTerlambat' => ['nullable', 'string', Rule::enum(SatuanTarif::class)],
            'SatuanPotonganTidakMasuk' => ['nullable', 'string', Rule::enum(SatuanTarif::class)],
            // D-369: hari libur tetap, 1 = Senin … 7 = Minggu. Tidak dikirim = tidak diubah, daftar kosong = tanpa libur tetap.
            'HariLibur' => ['sometimes', 'nullable', 'array', 'max:6'],
            'HariLibur.*' => ['integer', 'between:1,7', 'distinct'],
            // D-180: kosong = bawaan menurut peran; hanya berlaku untuk akses Dashboard (butuh email).
            'IkutAbsensi' => ['nullable', 'boolean'],
        ];
        $akses = ['Akses' => ['required', 'string', 'in:Kasir,Dashboard,Tanpa']];

        if ($this->input('Akses') === 'Tanpa') {
            return $akses + $karyawan + [
                'Nama' => ['required', 'string', 'max:150'],
                'Jabatan' => ['nullable', 'string', 'max:80'],
                'UuidOutlet' => ['nullable', 'string', 'ulid'],
            ];
        }

        $akun = parent::rules();
        $akun['Email'] = $this->input('Akses') === 'Dashboard'
            ? ['required', 'string', 'email:rfc', 'max:191']
            : ['nullable'];

        return $akses + $karyawan + $akun;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'Akses.required' => 'Pilih apakah ia masuk lewat kasir, dashboard, atau tanpa akun.',
            'Akses.in' => 'Pilih apakah ia masuk lewat kasir, dashboard, atau tanpa akun.',
            'Email.required' => 'Isi email untuk masuk dashboard.',
            'HariLibur.max' => 'Paling banyak 6 hari libur tetap seminggu.',
            'HariLibur.*' => 'Pilih hari libur dari Senin sampai Minggu.',
            'GajiPokok.regex' => 'Gaji pokok harus angka dengan pemisah desimal titik (maks. 2 desimal).',
            'TarifLemburPerJam.regex' => 'Tarif lembur harus angka dengan pemisah desimal titik (maks. 2 desimal).',
            'PotonganTerlambatPerMenit.regex' => 'Potongan terlambat harus angka dengan pemisah desimal titik (maks. 2 desimal).',
            'PotonganTidakMasukPerHari.regex' => 'Potongan tidak masuk harus angka dengan pemisah desimal titik (maks. 2 desimal).',
        ];
    }

    /** D-180: null = bawaan menurut peran. Selain akses Dashboard (beremail) tidak ada yang bisa absen, jadi selalu tidak ikut. */
    public function AmbilIkutAbsensi(): ?bool
    {
        if ($this->input('Akses') !== 'Dashboard') {
            return false;
        }

        return $this->filled('IkutAbsensi') ? $this->boolean('IkutAbsensi') : null;
    }

    public function AmbilJenisAkses(): string
    {
        return (string) $this->input('Akses');
    }

    public function AmbilUuidOutlet(): ?string
    {
        $uuid = trim((string) $this->input('UuidOutlet', ''));

        return $uuid === '' ? null : strtoupper($uuid);
    }

    /** Rincian gaji & komisi; nama, akun, dan outlet ditentukan oleh jalur yang memakainya. */
    public function AmbilRincianKaryawan(int $idPelaku): DataKaryawan
    {
        $teks = fn (string $kunci): ?string => ($nilai = trim((string) $this->input($kunci, ''))) === '' ? null : $nilai;
        $uang = fn (string $kunci): ?Uang => ($nilai = $teks($kunci)) === null ? null : Uang::Dari($nilai);

        return new DataKaryawan(
            nama: (string) $teks('Nama'),
            jabatan: $teks('Jabatan'),
            levelStaf: $teks('LevelStaf'),
            gajiPokok: $uang('GajiPokok'),
            uuidPengguna: null,
            uuidOutlet: $this->AmbilUuidOutlet(),
            idPengguna: $idPelaku,
            tarifLemburPerJam: $uang('TarifLemburPerJam'),
            potonganTerlambatPerMenit: $uang('PotonganTerlambatPerMenit'),
            potonganTidakMasukPerHari: $uang('PotonganTidakMasukPerHari'),
            ikutAbsensi: $this->AmbilIkutAbsensi(),
            siklusGaji: $teks('SiklusGaji') === null ? null : SiklusGaji::from((string) $teks('SiklusGaji')),
            dasarGaji: $teks('DasarGaji') === null ? null : DasarGaji::from((string) $teks('DasarGaji')),
            satuanTarifLembur: SatuanTarif::tryFrom((string) $teks('SatuanTarifLembur')) ?? SatuanTarif::Nominal,
            satuanPotonganTerlambat: SatuanTarif::tryFrom((string) $teks('SatuanPotonganTerlambat')) ?? SatuanTarif::Nominal,
            satuanPotonganTidakMasuk: SatuanTarif::tryFrom((string) $teks('SatuanPotonganTidakMasuk')) ?? SatuanTarif::Nominal,
            hariLibur: $this->AmbilHariLibur(),
        );
    }

    /**
     * D-369: null = tidak dikirim (tidak diubah).
     *
     * @return list<int>|null
     */
    public function AmbilHariLibur(): ?array
    {
        if (! $this->has('HariLibur')) {
            return null;
        }

        $daftar = $this->input('HariLibur');

        return is_array($daftar) ? array_values(array_map('intval', $daftar)) : [];
    }
}
