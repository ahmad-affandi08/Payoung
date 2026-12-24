<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Kueri;

use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Akuntansi\Kueri\JurnalSumberAktif;
use App\Domain\Akuntansi\Layanan\PenjagaKunciPeriode;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Bersama\Tabel\Layanan\PenerapKueriTabel;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Enum\SiklusGaji;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Layanan\PenghitungGajiProrata;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Organisasi\Kueri\DaftarAnggota;
use App\Domain\Tenant\Kueri\ProfilTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Rekap gaji (F-18 bagian 3): daftar periode (`TabelData` mode server, saring status) dan rincian satu rekap (baris per
 * karyawan + sisa kasbon aktif untuk batas potongan).
 */
final class DaftarRekapGaji
{
    public const KOLOM_URUT = ['TanggalMulai', 'TotalBersih'];

    public const KOLOM_SARING = ['Status', 'Siklus'];

    public const URUT_BAWAAN = '-TanggalMulai';

    public function __construct(
        private readonly DaftarKasbon $kasbon,
        private readonly DaftarAkunPilihan $akun,
        private readonly JurnalSumberAktif $jurnalAktif,
        private readonly KonteksTenant $konteks,
        private readonly ProfilTenant $profil,
        private readonly DaftarAnggota $anggota,
    ) {}

    /**
     * Usulan rekap gaji mingguan (D-219): tanggal mulai berikutnya (sehari setelah rekap mingguan terakhir; tanpa rekap
     * sebelumnya, Senin pekan ini), jumlah karyawan aktif bersiklus mingguan, dan apakah rentang usulan sudah lewat
     * (sudah bisa dibuat penuh). Dipakai formulir "Buat rekap" dan pengingat Kotak Tindakan.
     *
     * @return array{Usulan: string, UsulanSelesai: string, LabelUsulan: string, JumlahKaryawan: int, SudahLewat: bool}
     */
    public function AmbilUsulanMingguan(): array
    {
        $hariIni = CarbonImmutable::parse(CarbonImmutable::now($this->profil->Ambil($this->konteks->Wajib())['ZonaWaktu'])->toDateString());
        $terakhir = RekapGaji::query()->where('Siklus', SiklusGaji::Mingguan->value)->where('SemuaKaryawan', true)->orderByDesc('TanggalMulai')->first();
        $mulai = $terakhir === null ? $hariIni->startOfWeek() : CarbonImmutable::parse($terakhir->TanggalSelesai->toDateString())->addDay();
        $selesai = $mulai->addDays(6);

        return [
            'Usulan' => $mulai->toDateString(),
            'UsulanSelesai' => $selesai->toDateString(),
            'LabelUsulan' => PenjagaKunciPeriode::FormatRentang($mulai->toDateString(), $selesai->toDateString()),
            'JumlahKaryawan' => Karyawan::query()->where('SiklusGaji', SiklusGaji::Mingguan->value)->where('Status', StatusKaryawan::Aktif->value)->count(),
            'SudahLewat' => $selesai < $hariIni,
        ];
    }

    /**
     * Usulan periode gaji bulanan: sehari setelah rekap bulanan terakhir selama sebulan (jadi tanggal gajian yang dipakai
     * sebelumnya terbawa), tanpa rekap sebelumnya bulan kalender berjalan. Rekap untuk karyawan pilihan tidak dihitung (D-454).
     *
     * @return array{Dari: string, Sampai: string}
     */
    public function AmbilUsulanBulanan(): array
    {
        $terakhir = RekapGaji::query()->where('Siklus', SiklusGaji::Bulanan->value)->where('SemuaKaryawan', true)->orderByDesc('TanggalSelesai')->first();
        $dari = $terakhir === null
            ? CarbonImmutable::parse(CarbonImmutable::now($this->profil->Ambil($this->konteks->Wajib())['ZonaWaktu'])->startOfMonth()->toDateString())
            : CarbonImmutable::parse($terakhir->TanggalSelesai->toDateString())->addDay();

        return ['Dari' => $dari->toDateString(), 'Sampai' => $dari->addMonthNoOverflow()->subDay()->toDateString()];
    }

    /**
     * @return array{Data: list<array<string, mixed>>, Meta: array{Halaman: int, PerHalaman: int, Total: int, JumlahHalaman: int}}
     */
    public function Ambil(DataPermintaanTabel $p): array
    {
        $status = $p->AmbilDaftar('Status', array_map(fn (StatusRekapGaji $s): string => $s->value, StatusRekapGaji::cases()));
        $siklus = $p->AmbilDaftar('Siklus', array_map(fn (SiklusGaji $s): string => $s->value, SiklusGaji::cases()));
        $kueri = RekapGaji::query()
            ->when($status !== [], fn (Builder $k) => $k->whereIn('Status', $status))
            ->when($siklus !== [], fn (Builder $k) => $k->whereIn('Siklus', $siklus))
            ->when($p->cari !== '', fn (Builder $k) => $k->where('Periode', 'like', PenerapKueriTabel::PolaCari($p->cari)));

        return PenerapKueriTabel::Terapkan($kueri, $p, ['TanggalMulai' => 'TanggalMulai', 'TotalBersih' => 'TotalBersih'], function (Collection $baris): array {
            $nama = $this->AmbilNamaPilihan($baris);

            return array_values($baris->map(fn (RekapGaji $r): array => $this->PetakanRingkas($r) + ['LabelKaryawan' => $nama[$r->Id] ?? 'Semua karyawan'])->all());
        });
    }

    /**
     * Pilihan karyawan di formulir "Buat rekap" (D-454): yang aktif, ditambah yang berhenti dalam setahun terakhir (gaji
     * terakhirnya mungkin belum dibuat). Layar menyaringnya menurut siklus dan tanggal mulai.
     *
     * @return list<array{Uuid: string, Nama: string, Siklus: string, TanggalBerhenti: string|null}>
     */
    public function AmbilOpsiKaryawan(): array
    {
        return array_values(Karyawan::query()
            ->where(fn (Builder $k) => $k->where('Status', StatusKaryawan::Aktif->value)->orWhere('TanggalBerhentiKerja', '>=', CarbonImmutable::now()->subYear()->toDateString()))
            ->orderBy('Nama')
            ->get(['Uuid', 'Nama', 'SiklusGaji', 'TanggalBerhentiKerja'])
            ->map(fn (Karyawan $k): array => ['Uuid' => $k->Uuid, 'Nama' => $k->Nama, 'Siklus' => $k->SiklusGaji->value, 'TanggalBerhenti' => $k->TanggalBerhentiKerja?->toDateString()])
            ->all());
    }

    /**
     * Nama karyawan di rekap untuk karyawan pilihan (D-454), paling banyak dua nama lalu jumlah sisanya.
     *
     * @param  Collection<int, RekapGaji>  $rekap
     * @return array<int, string>
     */
    private function AmbilNamaPilihan(Collection $rekap): array
    {
        $baris = RekapGajiBaris::query()->whereIn('IdRekapGaji', $rekap->where('SemuaKaryawan', false)->pluck('Id')->all())->get(['IdRekapGaji', 'IdKaryawan']);
        $karyawan = Karyawan::query()->whereKey($baris->pluck('IdKaryawan')->unique()->all())->orderBy('Nama')->pluck('Nama', 'Id');
        $hasil = [];

        foreach ($baris->groupBy('IdRekapGaji') as $id => $b) {
            $nama = $karyawan->only($b->pluck('IdKaryawan')->all())->values();
            $hasil[(int) $id] = $nama->take(2)->implode(', ').($nama->count() > 2 ? ' dan '.($nama->count() - 2).' lainnya' : '');
        }

        return $hasil;
    }

    /**
     * @return array{Rekap: array<string, mixed>, Baris: list<array<string, mixed>>}
     */
    public function AmbilDetail(RekapGaji $rekap): array
    {
        $baris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->get();
        $karyawan = Karyawan::query()->whereKey($baris->pluck('IdKaryawan')->all())->get(['Id', 'Uuid', 'Nama', 'Jabatan', 'TanggalMulaiKerja', 'TanggalBerhentiKerja'])->keyBy('Id');
        $sisa = [];

        foreach ($this->kasbon->AmbilAktifPerKaryawan(array_values(array_map('intval', $baris->pluck('IdKaryawan')->all()))) as $id => $daftar) {
            $sisa[$id] = array_reduce($daftar, fn (Uang $t, $k): Uang => $t->Tambah(Uang::Dari($k->Sisa)), Uang::Nol())->KeString();
        }

        $akun = $this->akun->AmbilBanyak(array_values(array_filter([$rekap->IdAkunKasBank, $rekap->IdAkunBeban])));
        $jurnal = $rekap->Status === StatusRekapGaji::Dibayar ? $this->jurnalAktif->AmbilRingkas(JenisSumberJurnal::RekapGaji, $rekap->Id) : null;
        $namaAkun = fn (?int $id): ?string => $id !== null && isset($akun[$id]) ? $akun[$id]['Kode'].' '.$akun[$id]['Nama'] : null;

        $hasil = $baris->map(fn (RekapGajiBaris $b): array => [
            'UuidKaryawan' => $karyawan->get($b->IdKaryawan)->Uuid ?? '',
            'Nama' => $karyawan->get($b->IdKaryawan)->Nama ?? '',
            'Jabatan' => $karyawan->get($b->IdKaryawan)->Jabatan ?? null,
            'LabelPeriode' => self::AmbilLabelPeriode($rekap, $b, $karyawan->get($b->IdKaryawan)),
            'GajiPokok' => $b->GajiPokok,
            'UpahHarian' => $b->UpahHarian,
            'HariMasuk' => $b->HariMasuk,
            'HariProrata' => $b->HariProrata,
            'Tunjangan' => $b->Tunjangan,
            'RincianTunjangan' => $b->RincianTunjangan ?? [],
            'BpjsPekerja' => $b->BpjsPekerja,
            'BpjsPemberiKerja' => $b->BpjsPemberiKerja,
            'RincianBpjs' => $b->RincianBpjs ?? [],
            'Komisi' => $b->Komisi,
            'Tambahan' => $b->Tambahan,
            'LemburMenit' => $b->LemburMenit,
            'Lembur' => $b->Lembur,
            'TerlambatMenit' => $b->TerlambatMenit,
            'PotonganTerlambat' => $b->PotonganTerlambat,
            'HariTidakMasuk' => $b->HariTidakMasuk,
            'PotonganTidakMasuk' => $b->PotonganTidakMasuk,
            'Kotor' => $b->HitungKotor()->KeString(),
            'PotonganKasbon' => $b->PotonganKasbon,
            'PotonganLain' => $b->PotonganLain,
            'Bersih' => $b->Bersih,
            'Catatan' => $b->Catatan,
            // Sisa kasbon aktif saat ini (batas potongan kasbon selama draf).
            'SisaKasbon' => $sisa[$b->IdKaryawan] ?? '0.00',
        ])->sortBy('Nama', SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'Rekap' => $this->PetakanRingkas($rekap) + [
                'AkunKasBank' => $namaAkun($rekap->IdAkunKasBank),
                'AkunBeban' => $namaAkun($rekap->IdAkunBeban),
                'Jurnal' => $jurnal === null ? null : ['Uuid' => $jurnal['Uuid'], 'Nomor' => $jurnal['Nomor']],
                'DisetujuiOleh' => $rekap->DisetujuiOleh === null ? null : ($this->anggota->AmbilNamaPengguna($rekap->IdTenant, [$rekap->DisetujuiOleh])[$rekap->DisetujuiOleh] ?? null),
                'DisetujuiPada' => $rekap->DisetujuiPada?->toIso8601String(),
            ],
            'Baris' => array_values($hasil->all()),
        ];
    }

    /**
     * Periode di slip satu karyawan (D-450): yang mulai atau berhenti kerja di tengah rekap memakai masa kerjanya, bukan
     * rentang rekap, tanpa tanggal yang sudah digaji di rekap lain (D-454). Tanggal kerja yang diubah setelah rekap dibuat (hari prorata tidak cocok lagi) = rentang rekap.
     */
    public static function AmbilLabelPeriode(RekapGaji $rekap, RekapGajiBaris $baris, ?Karyawan $karyawan): string
    {
        $rentang = $baris->AmbilRentang($rekap);

        if ($karyawan === null || $baris->HariProrata === null
            || $baris->HariProrata !== PenghitungGajiProrata::HitungHariKerjaRentang($karyawan->TanggalMulaiKerja, $karyawan->TanggalBerhentiKerja, $rentang)) {
            return $rekap->AmbilLabel();
        }

        $label = [];

        foreach ($rentang as $r) {
            $dari = max($r['Dari'], $karyawan->TanggalMulaiKerja?->toDateString() ?? $r['Dari']);
            $sampai = min($r['Sampai'], $karyawan->TanggalBerhentiKerja?->toDateString() ?? $r['Sampai']);

            if ($dari <= $sampai) {
                $label[] = PenjagaKunciPeriode::FormatRentang($dari, $sampai);
            }
        }

        return $label === [] ? $rekap->AmbilLabel() : implode(' dan ', $label);
    }

    /**
     * @return array<string, mixed>
     */
    private function PetakanRingkas(RekapGaji $r): array
    {
        return [
            'Uuid' => $r->Uuid,
            'Periode' => $r->Periode,
            'LabelPeriode' => $r->AmbilLabel(),
            'Siklus' => $r->Siklus->value,
            'LabelSiklus' => $r->Siklus->AmbilLabel(),
            'TanggalMulai' => $r->TanggalMulai->toDateString(),
            'TanggalSelesai' => $r->TanggalSelesai->toDateString(),
            'JumlahHari' => $r->HitungJumlahHari(),
            'Status' => $r->Status->value,
            'LabelStatus' => $r->Status->AmbilLabel(),
            'TotalKotor' => $r->TotalKotor,
            'TotalPotongan' => $r->TotalPotongan,
            'TotalBersih' => $r->TotalBersih,
            'TanggalBayar' => $r->TanggalBayar?->toDateString(),
        ];
    }
}
