<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Data\DataKaryawan;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\DasarTunjangan;
use App\Domain\Karyawan\Enum\SatuanTarif;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\TunjanganKaryawan;
use App\Domain\Organisasi\Kueri\DaftarAnggota;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use Illuminate\Support\Facades\DB;

/**
 * Tambah/ubah karyawan (F-18, izin `karyawan.kelola`). Akun tertaut harus anggota aktif tenant dan hanya boleh
 * tertaut ke satu karyawan (`PenggunaSudahTertaut`); outlet utama opsional. Tunjangan tetap (maks 10, diganti utuh)
 * dan tanggal mulai/berhenti kerja dasar prorata rekap gaji (D-376). Audit `karyawan.tambah|ubah`.
 */
final class SimpanKaryawan
{
    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly DaftarAnggota $anggota,
        private readonly PetaUuidOutlet $outlet,
        private readonly PencatatAudit $audit,
    ) {}

    public function Jalankan(DataKaryawan $data, ?Karyawan $karyawan = null): Karyawan
    {
        $nama = trim($data->nama);

        if ($nama === '' || mb_strlen($nama) > 150) {
            throw new PelanggaranAturanBisnis('NamaTidakValid', 'Isi nama karyawan, paling panjang 150 karakter.', 'Nama');
        }

        $idPengguna = null;
        $profilAbsensi = null;

        if ($data->uuidPengguna !== null) {
            $cocok = array_values(array_filter($this->anggota->AmbilPilihanAktif($this->konteks->Wajib()), fn (array $a): bool => $a['Uuid'] === $data->uuidPengguna));

            if ($cocok === []) {
                throw new PelanggaranAturanBisnis('PenggunaTidakDitemukan', 'Akun yang dipilih bukan anggota aktif usaha ini.', 'UuidPengguna');
            }

            $idPengguna = $cocok[0]['Id'];
            $profilAbsensi = $this->anggota->AmbilProfilAbsensi($this->konteks->Wajib(), $idPengguna);
            // D-46: karyawan yang punya akun memakai nama akun (satu sumber nama, tidak diisi dua kali).
            $nama = mb_substr($cocok[0]['Nama'], 0, 150);
        }

        self::PastikanPersenWajar($data);

        $idOutlet = null;

        if ($data->uuidOutlet !== null) {
            $idOutlet = $this->outlet->AmbilIdDariUuid([$data->uuidOutlet])[$data->uuidOutlet] ?? null;

            if ($idOutlet === null) {
                throw new PelanggaranAturanBisnis('OutletTidakDitemukan', 'Outlet tidak ditemukan.', 'UuidOutlet');
            }
        }

        $isian = [
            'Nama' => $nama,
            'Jabatan' => self::Bersihkan($data->jabatan, 80),
            'LevelStaf' => self::Bersihkan($data->levelStaf, 40),
            'GajiPokok' => $data->gajiPokok?->KeString(),
            'TarifLemburPerJam' => $data->tarifLemburPerJam?->KeString(),
            'PotonganTerlambatPerMenit' => $data->potonganTerlambatPerMenit?->KeString(),
            'PotonganTidakMasukPerHari' => $data->potonganTidakMasukPerHari?->KeString(),
            'SatuanTarifLembur' => $data->satuanTarifLembur->value,
            'SatuanPotonganTerlambat' => $data->satuanPotonganTerlambat->value,
            'SatuanPotonganTidakMasuk' => $data->satuanPotonganTidakMasuk->value,
            'IdPengguna' => $idPengguna,
            'IdOutlet' => $idOutlet,
        ];

        // D-369: null = tidak diubah. Disimpan urut tanpa ganda, kosong = tanpa libur tetap.
        if ($data->hariLibur !== null) {
            $isian['HariLibur'] = self::RapikanHariLibur($data->hariLibur);
        }

        // D-376: tanggal mulai/berhenti kerja, null = tidak diubah.
        if ($data->tanggalKerja !== null) {
            [$mulai, $berhenti] = [$data->tanggalKerja['Mulai'], $data->tanggalKerja['Berhenti']];

            if ($mulai !== null && $berhenti !== null && $berhenti < $mulai) {
                throw new PelanggaranAturanBisnis('TanggalKerjaTidakValid', 'Tanggal berhenti kerja tidak boleh sebelum tanggal mulai kerja.', 'TanggalBerhentiKerja');
            }

            $isian['TanggalMulaiKerja'] = $mulai;
            $isian['TanggalBerhentiKerja'] = $berhenti;
        }

        $tunjangan = $data->tunjangan === null ? null : self::RapikanTunjangan($data->tunjangan);

        // D-380: null = tidak diubah (karyawan baru: ikut, berlaku hanya bila BPJS dinyalakan di Aturan gaji).
        if ($data->ikutBpjsKesehatan !== null) {
            $isian['IkutBpjsKesehatan'] = $data->ikutBpjsKesehatan;
        }

        if ($data->ikutBpjsKetenagakerjaan !== null) {
            $isian['IkutBpjsKetenagakerjaan'] = $data->ikutBpjsKetenagakerjaan;
        }

        // D-219: kosong = tidak diubah (karyawan baru memakai bawaan kolom: Bulanan/Tetap).
        if ($data->siklusGaji !== null) {
            $isian['SiklusGaji'] = $data->siklusGaji->value;
        }

        if ($data->dasarGaji !== null) {
            $isian['DasarGaji'] = $data->dasarGaji->value;
        }

        if (($data->dasarGaji ?? $karyawan?->DasarGaji) === DasarGaji::PerHariMasuk && ($isian['GajiPokok'] ?? null) === null) {
            throw new PelanggaranAturanBisnis('UpahHarianWajib', 'Isi upah per hari untuk karyawan berupah harian.', 'GajiPokok');
        }

        // D-180/D-198: karyawan absen lewat login (akun beremail) atau tautan absen pribadi, jadi ikut absensi butuh salah
        // satunya. Karyawan baru: bawaan menurut peran (tanpa akun beremail = tidak ikut). Ubah data lewat jalur yang
        // tidak menyebutnya tidak diam-diam menyalakan/mematikannya.
        $bisaAbsen = $profilAbsensi !== null && $profilAbsensi['PunyaEmail'];
        $punyaTautan = $karyawan !== null && $karyawan->HashTokenAbsen !== null;

        if ($data->ikutAbsensi === true && ! $bisaAbsen && ! $punyaTautan && ($karyawan === null || ! $karyawan->IkutAbsensi)) {
            throw new PelanggaranAturanBisnis('AbsensiButuhAkunEmail', 'Ikut absensi butuh akun masuk dengan email (Gmail) atau tautan absen pribadi. Buat akun dashboard atau tautan absen untuknya dulu.', 'IkutAbsensi');
        }

        if ($data->ikutAbsensi !== null) {
            $isian['IkutAbsensi'] = $data->ikutAbsensi;
        } elseif ($karyawan === null) {
            $isian['IkutAbsensi'] = $bisaAbsen && $profilAbsensi['IkutAbsensiBawaan'];
        }

        $idSendiri = $karyawan?->Id;

        return DB::transaction(function () use ($isian, $karyawan, $data, $idPengguna, $idSendiri, $tunjangan): Karyawan {
            if ($idPengguna !== null && Karyawan::query()->where('IdPengguna', $idPengguna)->when($idSendiri !== null, fn ($k) => $k->whereKeyNot($idSendiri))->lockForUpdate()->exists()) {
                throw new PelanggaranAturanBisnis('PenggunaSudahTertaut', 'Akun ini sudah tertaut ke karyawan lain.', 'UuidPengguna');
            }

            if ($karyawan === null) {
                $baru = Karyawan::query()->create([...$isian, 'DibuatOleh' => $data->idPengguna]);
                self::GantiTunjangan($baru->Id, $tunjangan);
                $this->audit->Catat('karyawan.tambah', $baru, nilaiBaru: self::UntukAudit($isian + ($tunjangan === null ? [] : ['Tunjangan' => count($tunjangan)])), idPengguna: $data->idPengguna);

                return $baru;
            }

            $terkunci = Karyawan::query()->whereKey($karyawan->Id)->lockForUpdate()->firstOrFail();
            $lama = $terkunci->only(array_keys($isian));
            $terkunci->fill($isian)->save();

            if ($tunjangan !== null) {
                $lama['Tunjangan'] = TunjanganKaryawan::query()->where('IdKaryawan', $terkunci->Id)->count();
                $isian['Tunjangan'] = count($tunjangan);
                self::GantiTunjangan($terkunci->Id, $tunjangan);
            }

            $this->audit->Catat('karyawan.ubah', $terkunci, self::UntukAudit($lama), self::UntukAudit($isian), idPengguna: $data->idPengguna);

            return $terkunci;
        }, 3);
    }

    /**
     * Gaji pokok dan tarif lembur/potongan kehadiran tidak ditulis ke log audit (data pribadi karyawan); hanya tanda terisi.
     *
     * @param  array<string, mixed>  $nilai
     * @return array<string, mixed>
     */
    private static function UntukAudit(array $nilai): array
    {
        foreach (['GajiPokok', 'TarifLemburPerJam', 'PotonganTerlambatPerMenit', 'PotonganTidakMasukPerHari'] as $kunci) {
            $nilai[$kunci] = ($nilai[$kunci] ?? null) === null ? null : 'diisi';
        }

        return $nilai;
    }

    /**
     * D-358: tarif persen dibatasi supaya salah ketik (misal 15000 dikira rupiah) tidak lolos. Lembur paling tinggi 1.000%
     * dari upah sejam, potongan paling tinggi 100% (sebesar upahnya sendiri).
     */
    private static function PastikanPersenWajar(DataKaryawan $data): void
    {
        $batas = [
            ['TarifLemburPerJam', $data->satuanTarifLembur, $data->tarifLemburPerJam, '1000', 'Tarif lembur paling tinggi 1.000% dari upah sejam.'],
            ['PotonganTerlambatPerMenit', $data->satuanPotonganTerlambat, $data->potonganTerlambatPerMenit, '100', 'Potongan terlambat paling tinggi 100% dari upah per menit.'],
            ['PotonganTidakMasukPerHari', $data->satuanPotonganTidakMasuk, $data->potonganTidakMasukPerHari, '100', 'Potongan tidak masuk paling tinggi 100% dari upah sehari.'],
        ];

        foreach ($batas as [$bidang, $satuan, $nilai, $maks, $pesan]) {
            if ($satuan === SatuanTarif::Persen && $nilai !== null && $nilai->Bandingkan(Uang::Dari($maks)) > 0) {
                throw new PelanggaranAturanBisnis('PersenTidakWajar', $pesan, $bidang);
            }
        }
    }

    public const MAKS_TUNJANGAN = 10;

    /**
     * @param  list<array{Nama: string, Dasar: DasarTunjangan, Jumlah: Uang}>  $tunjangan
     * @return list<array{Nama: string, Dasar: DasarTunjangan, Jumlah: Uang}>
     */
    private static function RapikanTunjangan(array $tunjangan): array
    {
        if (count($tunjangan) > self::MAKS_TUNJANGAN) {
            throw new PelanggaranAturanBisnis('TunjanganTerlaluBanyak', 'Paling banyak '.self::MAKS_TUNJANGAN.' tunjangan per karyawan.', 'Tunjangan');
        }

        $hasil = [];

        foreach ($tunjangan as $i => $t) {
            $nama = trim($t['Nama']);

            if ($nama === '' || mb_strlen($nama) > 80) {
                throw new PelanggaranAturanBisnis('NamaTunjanganTidakValid', 'Isi nama tunjangan, paling panjang 80 karakter.', "Tunjangan.{$i}.Nama");
            }

            if ($t['Jumlah']->BernilaiNegatif() || $t['Jumlah']->BernilaiNol()) {
                throw new PelanggaranAturanBisnis('JumlahTunjanganTidakValid', 'Jumlah tunjangan harus lebih dari 0.', "Tunjangan.{$i}.Jumlah");
            }

            $hasil[] = ['Nama' => $nama, 'Dasar' => $t['Dasar'], 'Jumlah' => $t['Jumlah']];
        }

        return $hasil;
    }

    /**
     * @param  list<array{Nama: string, Dasar: DasarTunjangan, Jumlah: Uang}>|null  $tunjangan
     */
    private static function GantiTunjangan(int $idKaryawan, ?array $tunjangan): void
    {
        if ($tunjangan === null) {
            return;
        }

        TunjanganKaryawan::query()->where('IdKaryawan', $idKaryawan)->delete();

        foreach ($tunjangan as $urutan => $t) {
            TunjanganKaryawan::query()->create(['IdKaryawan' => $idKaryawan, 'Nama' => $t['Nama'], 'Dasar' => $t['Dasar'], 'Jumlah' => $t['Jumlah']->KeString(), 'Urutan' => $urutan]);
        }
    }

    /**
     * @param  list<int>  $hari
     * @return list<int>|null
     */
    private static function RapikanHariLibur(array $hari): ?array
    {
        $hari = array_values(array_unique($hari));
        sort($hari);

        foreach ($hari as $h) {
            if ($h < 1 || $h > 7) {
                throw new PelanggaranAturanBisnis('HariLiburTidakValid', 'Pilih hari libur dari Senin sampai Minggu.', 'HariLibur');
            }
        }

        if (count($hari) > 6) {
            throw new PelanggaranAturanBisnis('HariLiburTidakValid', 'Paling banyak 6 hari libur tetap seminggu.', 'HariLibur');
        }

        return $hari === [] ? null : $hari;
    }

    private static function Bersihkan(?string $teks, int $maks): ?string
    {
        $teks = $teks === null ? '' : trim($teks);

        return $teks === '' ? null : mb_substr($teks, 0, $maks);
    }
}
