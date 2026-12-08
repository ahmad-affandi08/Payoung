<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Data;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\DasarTunjangan;
use App\Domain\Karyawan\Enum\SatuanTarif;
use App\Domain\Karyawan\Enum\SiklusGaji;

/** Masukan `SimpanKaryawan` (F-18). Teks opsional kosong = null. `ikutAbsensi` null = tidak diubah (karyawan baru: ikut).
 * `siklusGaji`/`dasarGaji` null = tidak diubah (karyawan baru: Bulanan/Tetap), D-219. Satuan tarif: rupiah atau persen
 * dari upah (D-358). `hariLibur` hari libur tetap 1 = Senin … 7 = Minggu, null = tidak diubah (karyawan baru: tanpa
 * libur tetap), D-369. `tunjangan` daftar tunjangan tetap pengganti utuh, `tanggalKerja` mulai/berhenti kerja
 * `TTTT-BB-HH` (kosong = tanpa batas); keduanya null = tidak diubah, D-376. */
final readonly class DataKaryawan
{
    public function __construct(
        public string $nama,
        public ?string $jabatan,
        public ?string $levelStaf,
        public ?Uang $gajiPokok,
        public ?string $uuidPengguna,
        public ?string $uuidOutlet,
        public int $idPengguna,
        public ?Uang $tarifLemburPerJam = null,
        public ?Uang $potonganTerlambatPerMenit = null,
        public ?Uang $potonganTidakMasukPerHari = null,
        public ?bool $ikutAbsensi = null,
        public ?SiklusGaji $siklusGaji = null,
        public ?DasarGaji $dasarGaji = null,
        public SatuanTarif $satuanTarifLembur = SatuanTarif::Nominal,
        public SatuanTarif $satuanPotonganTerlambat = SatuanTarif::Nominal,
        public SatuanTarif $satuanPotonganTidakMasuk = SatuanTarif::Nominal,
        /** @var list<int>|null */
        public ?array $hariLibur = null,
        /** @var list<array{Nama: string, Dasar: DasarTunjangan, Jumlah: Uang}>|null */
        public ?array $tunjangan = null,
        /** @var array{Mulai: string|null, Berhenti: string|null}|null */
        public ?array $tanggalKerja = null,
        /** D-380: ikut BPJS Kesehatan / Ketenagakerjaan; null = tidak diubah (karyawan baru: ikut). */
        public ?bool $ikutBpjsKesehatan = null,
        public ?bool $ikutBpjsKetenagakerjaan = null,
    ) {}
}
