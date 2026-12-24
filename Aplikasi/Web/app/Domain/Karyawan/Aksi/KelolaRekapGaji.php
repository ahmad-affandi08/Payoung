<?php

declare(strict_types=1);

namespace App\Domain\Karyawan\Aksi;

use App\Domain\Akuntansi\Aksi\PostingJurnal;
use App\Domain\Akuntansi\Data\DataBarisJurnal;
use App\Domain\Akuntansi\Data\DataJurnal;
use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Akuntansi\Enum\PeranAkun;
use App\Domain\Akuntansi\Enum\TipeAkun;
use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Akuntansi\Kueri\JurnalSumber;
use App\Domain\Akuntansi\Layanan\PenyediaAkunPeran;
use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Karyawan\Enum\DasarGaji;
use App\Domain\Karyawan\Enum\DasarTunjangan;
use App\Domain\Karyawan\Enum\ProgramBpjs;
use App\Domain\Karyawan\Enum\SiklusGaji;
use App\Domain\Karyawan\Enum\StatusKaryawan;
use App\Domain\Karyawan\Enum\StatusRekapGaji;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use App\Domain\Karyawan\Kueri\AturanGajiTenant;
use App\Domain\Karyawan\Kueri\DaftarKasbon;
use App\Domain\Karyawan\Kueri\LaporanKomisi;
use App\Domain\Karyawan\Kueri\RekapKehadiranPeriode;
use App\Domain\Karyawan\Kueri\TarifBpjsBerlaku;
use App\Domain\Karyawan\Layanan\PenghitungGajiProrata;
use App\Domain\Karyawan\Layanan\PenghitungIuranBpjs;
use App\Domain\Karyawan\Layanan\PenghitungTarifKehadiran;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\RekapGaji;
use App\Domain\Karyawan\Model\RekapGajiBaris;
use App\Domain\Karyawan\Model\TunjanganKaryawan;
use App\Domain\Tenant\Kueri\ProfilTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * F-18 bagian 3 rekap gaji (EMP-06), bulanan atau mingguan (D-219):
 * - **Buat** draf `Bulanan` (bulan kalender `YYYY-MM`, atau tanggal Dari–Sampai bebas sampai 31 hari, `Periode` = bulan
 *   tanggal Sampai, D-439) atau `Mingguan` (tujuh hari sejak `YYYY-MM-DD`, atau Dari–Sampai bebas sampai tujuh hari). Tidak
 *   mulai setelah hari ini. Baris untuk karyawan aktif **bersiklus sama** yang punya gaji pokok atau komisi di rentang itu,
 *   atau hanya karyawan yang dipilih (D-454). Tanggal yang sudah ada di rekap lain (draf, disetujui, atau dibayar, siklus apa
 *   pun) dilewati **per karyawan**, jadi satu tanggal tidak pernah digaji dua kali, dan karyawan yang seluruh tanggalnya
 *   sudah digaji tidak masuk draf. Rentang kurang dari satu siklus digaji per hari kalender. Karyawan
 *   berdasar `PerHariMasuk` digaji upah per hari × hari masuk (absensi + cuti berbayar berjadwal, bisa diubah selama
 *   draf) dan tidak kena potongan tidak masuk. Komisi = komisi bersih (komisi − dibatalkan) tanggal bisnis periode.
 *   Potongan kasbon awal = min(sisa kasbon aktif, gaji kotor). Audit `rekap-gaji.buat`.
 * - **Ubah baris** (draf): tambahan (lembur/tunjangan), potongan kasbon (≤ sisa kasbon aktif), potongan lain, catatan;
 *   gaji bersih tidak boleh minus. Audit `rekap-gaji.ubah`.
 * - **Isi dari absensi** (draf, D-448): hitung ulang hari masuk, lembur, terlambat, dan tidak masuk. Audit
 *   `rekap-gaji.isi-dari-absensi`.
 * - **Hapus** draf. Audit `rekap-gaji.hapus`.
 * - **Bayar**: satu jurnal seimbang per outlet utama karyawan: Dr akun beban (bawaan 6-1000 Beban Gaji & Komisi) Σ
 *   kotor, Cr Piutang Karyawan Σ potongan kasbon, Cr Pendapatan Lain Σ potongan lain, Cr kas/bank Σ bersih. Potongan
 *   kasbon dicatat sebagai pelunasan kasbon terlama dulu. Status Dibayar (append-only). Audit `rekap-gaji.bayar`.
 * - **Lembur & potongan kehadiran (F-18 bagian 5, D-44):** saat draf dibuat, `RekapKehadiranPeriode` menghitung menit
 *   lembur, menit terlambat, dan hari tidak masuk dari absensi vs jadwal; dikalikan tarif di `Karyawan` (lembur per jam,
 *   potongan per menit terlambat, potongan per hari tidak masuk; rupiah atau persen dari upah lewat
 *   `PenghitungTarifKehadiran`, D-358; tarif kosong = tidak dihitung). Lembur menambah gaji
 *   kotor; potongan kehadiran dibatasi sampai gaji kotor dan, seperti potongan lain, dikreditkan ke Pendapatan Lain di
 *   J-18.2. Semua nilai bisa disesuaikan pengelola selama draf.
 * - **Tunjangan tetap & prorata (D-376):** tunjangan per karyawan (`TunjanganKaryawan`) disalin ke baris saat draf dibuat.
 *   Karyawan bergaji tetap yang mulai atau berhenti kerja di tengah rentang digaji pokok × hari kerja ÷ hari kalender;
 *   tunjangan `Tetap` ikut prorata, tunjangan `PerHariMasuk` × hari masuk. Karyawan nonaktif yang berhenti di rentang
 *   itu tetap masuk rekap.
 * - **Iuran BPJS (D-380, hanya rekap bulanan):** bila dinyalakan di Aturan gaji dan rentangnya sebulan penuh, karyawan yang ikut dihitung iurannya
 *   dari upah sebulan (gaji pokok tetap tanpa prorata, atau upah harian × hari masuk, ditambah tunjangan tetap) dengan
 *   tarif `TarifBpjsBerlaku` pada awal periode. Bagian pekerja memotong gaji bersih lebih dulu dari kasbon; bila gaji
 *   tidak cukup, kekurangannya ditanggung usaha (`DitanggungUsaha` di rincian). Bagian usaha jadi beban. J-18.2: Dr
 *   Beban BPJS Σ bagian usaha, Cr Utang BPJS Σ seluruh iuran.
 * - **Persetujuan (D-376):** rekap dibayar hanya setelah `Disetujui` (`SetujuiRekapGaji`); yang disetujui terkunci.
 * Komisi yang dibatalkan setelah gaji dibayar (retur bulan berikutnya) tidak dipotong otomatis.
 */
final class KelolaRekapGaji
{
    /** @var array<string, array{Hadir: array<int, array{TerlambatMenit: int, LemburMenit: int, HariTidakMasuk: int, HariBerjadwal: int}>, HariMasuk: array<int, int>}> */
    private array $kehadiranRentang = [];

    /** @var array<string, array<int, string>> komisi bersih seluruh karyawan per rentang */
    private array $komisiRentang = [];

    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly ProfilTenant $profil,
        private readonly LaporanKomisi $komisi,
        private readonly RekapKehadiranPeriode $kehadiran,
        private readonly DaftarKasbon $kasbon,
        private readonly KelolaKasbon $kelolaKasbon,
        private readonly DaftarAkunPilihan $akun,
        private readonly PostingJurnal $posting,
        private readonly JurnalSumber $jurnalSumber,
        private readonly PencatatAudit $audit,
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly AturanGajiTenant $aturanGaji,
        private readonly TarifBpjsBerlaku $tarifBpjs,
        private readonly PenyediaAkunPeran $akunPeran,
    ) {}

    /**
     * @param  list<string>  $uuidKaryawan  D-454: karyawan pilihan, kosong = semua karyawan bersiklus sama
     */
    public function Buat(string $periode, int $idPengguna, SiklusGaji $siklus = SiklusGaji::Bulanan, ?string $dari = null, ?string $sampai = null, array $uuidKaryawan = []): RekapGaji
    {
        $uuidKaryawan = array_values(array_unique($uuidKaryawan));
        $this->kehadiranRentang = [];
        $this->komisiRentang = [];

        if ($dari !== null && $sampai !== null) {
            [$awal, $akhir] = $this->TentukanRentangBebas($dari, $sampai, $siklus);
            $periode = $siklus === SiklusGaji::Bulanan ? $akhir->format('Y-m') : $awal->toDateString();
        } else {
            [$awal, $akhir] = $this->TentukanRentang($periode, $siklus);
        }

        return DB::transaction(function () use ($periode, $awal, $akhir, $idPengguna, $siklus, $uuidKaryawan): RekapGaji {
            $komisi = $this->komisi->AmbilBersihPerKaryawan($awal->toDateString(), $akhir->toDateString());
            $karyawan = Karyawan::query()
                ->where('SiklusGaji', $siklus->value)
                ->when($uuidKaryawan !== [], fn ($k) => $k->whereIn('Uuid', $uuidKaryawan))
                ->when($uuidKaryawan === [], fn ($k) => $k->where(fn ($k) => $k->where('Status', StatusKaryawan::Aktif->value)->orWhereIn('Id', array_keys($komisi))
                    ->orWhereBetween('TanggalBerhentiKerja', [$awal->toDateString(), $akhir->toDateString()])))
                ->orderBy('Id')
                // Satu gembok per karyawan, urut Id: dua rekap yang dibuat bersamaan tidak bisa menggaji tanggal yang sama.
                ->lockForUpdate()
                ->get()
                ->sortBy('Nama', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            if ($uuidKaryawan !== [] && $karyawan->count() !== count($uuidKaryawan)) {
                throw new PelanggaranAturanBisnis('KaryawanTidakDikenal', 'Sebagian karyawan yang dipilih tidak ada di siklus gaji ini. Muat ulang halaman.', 'Karyawan');
            }

            $terpakai = $this->AmbilRentangTerpakai(array_values(array_map('intval', $karyawan->pluck('Id')->all())), $awal, $akhir);
            $lewat = $karyawan->filter(fn (Karyawan $k): bool => PenghitungGajiProrata::KurangiRentang($awal, $akhir, $terpakai[$k->Id]['Rentang'] ?? []) === []);

            // Karyawan yang dipilih sendiri tidak boleh hilang diam-diam dari draf.
            if ($uuidKaryawan !== [] && $lewat->isNotEmpty()) {
                throw new PelanggaranAturanBisnis('SudahDigaji', $lewat->pluck('Nama')->implode(', ').' sudah masuk rekap gaji lain untuk seluruh tanggal ini.', 'Karyawan');
            }

            $tunjangan = TunjanganKaryawan::query()->whereIn('IdKaryawan', $karyawan->pluck('Id')->all())->orderBy('Urutan')->orderBy('Id')->get()->groupBy('IdKaryawan');
            $sisaKasbon = $this->HitungSisaKasbon(array_values(array_map('intval', $karyawan->pluck('Id')->all())));
            $rekap = RekapGaji::query()->create([
                'Periode' => $periode,
                'Siklus' => $siklus,
                'TanggalMulai' => $awal->toDateString(),
                'TanggalSelesai' => $akhir->toDateString(),
                'Status' => StatusRekapGaji::Draf,
                'SemuaKaryawan' => $uuidKaryawan === [],
                'DibuatOleh' => $idPengguna,
            ]);
            $jumlahHari = $rekap->HitungJumlahHari();
            $pembagi = $rekap->HitungPembagiHari();
            $bpjs = $siklus === SiklusGaji::Bulanan && $rekap->CekSiklusPenuh() ? $this->SiapkanBpjs($awal->toDateString()) : null;
            $jumlahBaris = 0;

            foreach ($karyawan as $k) {
                $rentang = PenghitungGajiProrata::KurangiRentang($awal, $akhir, $terpakai[$k->Id]['Rentang'] ?? []);

                if ($rentang === []) {
                    continue;
                }

                // D-440: hari masuk dihitung untuk semua karyawan supaya tampil juga bagi yang digaji tetap.
                ['Hadir' => $hadir, 'HariMasuk' => $hariMasuk] = $this->AmbilKehadiran($rentang);
                $terpotong = ($terpakai[$k->Id]['Rentang'] ?? []) !== [];
                $pokok = Uang::Dari($k->GajiPokok ?? '0');
                $upahHarian = null;
                $hari = null;
                $hariHadir = isset($hariMasuk[$k->Id]) ? min($hariMasuk[$k->Id], $jumlahHari) : null;
                $hariKerja = PenghitungGajiProrata::HitungHariKerjaRentang($k->TanggalMulaiKerja, $k->TanggalBerhentiKerja, $rentang);
                $masuk = min($hariMasuk[$k->Id] ?? 0, $jumlahHari);

                if ($k->DasarGaji === DasarGaji::PerHariMasuk) {
                    $upahHarian = $pokok;
                    $hari = $masuk;
                    $pokok = $upahHarian->Kali($hari);
                } else {
                    $pokok = PenghitungGajiProrata::Prorata($pokok, $hariKerja, $pembagi);
                }

                $tunj = PenghitungGajiProrata::HitungTunjangan(
                    array_values(($tunjangan[$k->Id] ?? collect())->map(fn (TunjanganKaryawan $t): array => ['Nama' => $t->Nama, 'Dasar' => $t->Dasar->value, 'Nilai' => (string) $t->Jumlah])->all()),
                    $hariKerja,
                    $pembagi,
                    $masuk,
                );

                $nilaiKomisi = $terpotong ? $this->HitungKomisi($k->Id, $rentang) : Uang::Dari($komisi[$k->Id] ?? '0');
                $h = $hadir[$k->Id] ?? ['TerlambatMenit' => 0, 'LemburMenit' => 0, 'HariTidakMasuk' => 0, 'HariBerjadwal' => 0];
                $lembur = PenghitungTarifKehadiran::HitungLembur($k, $h['LemburMenit']);

                // Berupah harian tetap masuk rekap walau hari masuknya 0 (belum ada absensi): pengelola mengisi hari masuk selama draf.
                if ($pokok->BernilaiNol() && $tunj['Total']->BernilaiNol() && $nilaiKomisi->BernilaiNol() && $lembur->BernilaiNol() && ($upahHarian === null || $upahHarian->BernilaiNol())) {
                    continue;
                }

                $kotor = $pokok->Tambah($tunj['Total'])->Tambah($nilaiKomisi)->Tambah($lembur);
                $potTerlambat = PenghitungTarifKehadiran::HitungPotonganTerlambat($k, $h['TerlambatMenit']);
                $potTidakMasuk = PenghitungTarifKehadiran::HitungPotonganTidakMasuk($k, $h['HariTidakMasuk'], $h['HariBerjadwal'], $pokok);
                // Potongan kehadiran tidak boleh membuat gaji minus: terlambat dulu, lalu tidak masuk, sampai sebatas gaji kotor.
                $potTerlambat = $potTerlambat->Bandingkan($kotor) > 0 ? $kotor : $potTerlambat;
                $potTidakMasuk = $potTerlambat->Tambah($potTidakMasuk)->Bandingkan($kotor) > 0 ? $kotor->Kurangi($potTerlambat) : $potTidakMasuk;
                $sisaKotor = $kotor->Kurangi($potTerlambat)->Kurangi($potTidakMasuk);
                // D-380: iuran BPJS bagian pekerja dipotong sebelum kasbon; tunjangan tetap dihitung penuh (tanpa prorata).
                $iuran = ['Pekerja' => Uang::Nol(), 'PemberiKerja' => Uang::Nol(), 'Rincian' => null];

                // Iuran sebulan hanya sekali: rekap lain yang beririsan dan sudah memuat iurannya tidak dihitung ulang (D-454).
                if ($bpjs !== null && ! ($terpakai[$k->Id]['AdaBpjs'] ?? false)) {
                    $upahBpjs = ($k->DasarGaji === DasarGaji::PerHariMasuk ? $pokok : Uang::Dari($k->GajiPokok ?? '0'))->Tambah(self::JumlahTunjanganTetap($tunj['Rincian']));
                    $iuran = self::BatasiIuran(PenghitungIuranBpjs::Hitung($upahBpjs, $bpjs['Tarif'], self::ProgramBpjsKaryawan($bpjs['Aturan'], $k)), $sisaKotor);
                    $sisaKotor = $sisaKotor->Kurangi($iuran['Pekerja']);
                }

                $sisa = $sisaKasbon[$k->Id] ?? Uang::Nol();
                $potong = $sisa->Bandingkan($sisaKotor) > 0 ? $sisaKotor : $sisa;
                RekapGajiBaris::query()->create([
                    'IdRekapGaji' => $rekap->Id,
                    'IdKaryawan' => $k->Id,
                    'GajiPokok' => $pokok->KeString(),
                    'UpahHarian' => $upahHarian?->KeString(),
                    'HariMasuk' => $hari ?? $hariHadir,
                    'HariProrata' => $hariKerja < $pembagi ? $hariKerja : null,
                    'RentangDihitung' => $terpotong ? $rentang : null,
                    'Tunjangan' => $tunj['Total']->KeString(),
                    'RincianTunjangan' => $tunj['Rincian'] === [] ? null : $tunj['Rincian'],
                    'Komisi' => $nilaiKomisi->KeString(),
                    'Tambahan' => '0.00',
                    'LemburMenit' => $h['LemburMenit'],
                    'Lembur' => $lembur->KeString(),
                    'TerlambatMenit' => $h['TerlambatMenit'],
                    'PotonganTerlambat' => $potTerlambat->KeString(),
                    'HariTidakMasuk' => $h['HariTidakMasuk'],
                    'PotonganTidakMasuk' => $potTidakMasuk->KeString(),
                    'PotonganKasbon' => $potong->KeString(),
                    'PotonganLain' => '0.00',
                    'BpjsPekerja' => $iuran['Pekerja']->KeString(),
                    'BpjsPemberiKerja' => $iuran['PemberiKerja']->KeString(),
                    'RincianBpjs' => $iuran['Rincian'],
                    'Bersih' => $sisaKotor->Kurangi($potong)->KeString(),
                ]);
                $jumlahBaris++;
            }

            if ($jumlahBaris === 0 && $lewat->isNotEmpty()) {
                throw new PelanggaranAturanBisnis('RentangBertabrakan', 'Semua karyawan sudah masuk rekap gaji lain untuk tanggal ini. Pilih tanggal lain.', 'Periode');
            }

            if ($jumlahBaris === 0 && $uuidKaryawan !== []) {
                throw new PelanggaranAturanBisnis('GajiKosong', 'Tidak ada gaji yang bisa dihitung untuk karyawan dan tanggal ini. Periksa gaji pokok dan tanggal kerjanya.', 'Karyawan');
            }

            $this->HitungTotal($rekap);
            $this->audit->Catat('rekap-gaji.buat', $rekap, nilaiBaru: ['Periode' => $periode, 'Siklus' => $siklus->value, 'Rentang' => $rekap->AmbilLabel(), 'Karyawan' => $uuidKaryawan === [] ? 'Semua' : $karyawan->pluck('Nama')->implode(', ')]);

            return $rekap;
        });
    }

    public function UbahBaris(RekapGaji $rekap, string $uuidKaryawan, Uang $tambahan, Uang $potonganKasbon, Uang $potonganLain, ?string $catatan, ?Uang $lembur = null, ?Uang $potonganTerlambat = null, ?Uang $potonganTidakMasuk = null, ?int $hariMasuk = null, ?int $lemburMenit = null): RekapGajiBaris
    {
        foreach (['Tambahan' => $tambahan, 'PotonganKasbon' => $potonganKasbon, 'PotonganLain' => $potonganLain, 'Lembur' => $lembur, 'PotonganTerlambat' => $potonganTerlambat, 'PotonganTidakMasuk' => $potonganTidakMasuk] as $bidang => $nilai) {
            if ($nilai?->BernilaiNegatif() === true) {
                throw new PelanggaranAturanBisnis('JumlahTidakValid', 'Jumlah tidak boleh minus.', $bidang);
            }
        }

        return DB::transaction(function () use ($rekap, $uuidKaryawan, $tambahan, $potonganKasbon, $potonganLain, $catatan, $lembur, $potonganTerlambat, $potonganTidakMasuk, $hariMasuk, $lemburMenit): RekapGajiBaris {
            $rekap = $this->KunciDraf($rekap);
            $idKaryawan = Karyawan::query()->where('Uuid', $uuidKaryawan)->value('Id');
            $baris = $idKaryawan === null ? null : RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->where('IdKaryawan', $idKaryawan)->first();

            if ($baris === null) {
                throw new PelanggaranAturanBisnis('BarisTidakDikenal', 'Karyawan ini tidak ada di rekap gaji.');
            }

            $sisa = $this->HitungSisaKasbon([$baris->IdKaryawan])[$baris->IdKaryawan] ?? Uang::Nol();
            $this->TerapkanBaris($rekap, $baris, $sisa, $tambahan, $potonganKasbon, $potonganLain, $catatan, $lembur, $potonganTerlambat, $potonganTidakMasuk, $hariMasuk, $lemburMenit);
            $this->HitungTotal($rekap);

            return $baris;
        });
    }

    /** Isi [UbahBaris] untuk satu baris dari rekap yang sudah dikunci. Total rekap dihitung pemanggil setelah semua baris selesai. */
    private function TerapkanBaris(RekapGaji $rekap, RekapGajiBaris $baris, Uang $sisa, Uang $tambahan, Uang $potonganKasbon, Uang $potonganLain, ?string $catatan, ?Uang $lembur = null, ?Uang $potonganTerlambat = null, ?Uang $potonganTidakMasuk = null, ?int $hariMasuk = null, ?int $lemburMenit = null): void
    {
        if ($potonganKasbon->Bandingkan($sisa) > 0) {
            throw new PelanggaranAturanBisnis('MelebihiSisaKasbon', 'Potongan kasbon melebihi sisa kasbon '.$sisa->FormatRupiah().'.', 'PotonganKasbon');
        }

        $kolomAudit = ['HariMasuk', 'Tambahan', 'LemburMenit', 'Lembur', 'PotonganKasbon', 'PotonganLain', 'PotonganTerlambat', 'PotonganTidakMasuk', 'Catatan'];
        $lama = $baris->only($kolomAudit);
        $baris->fill([
            'Tambahan' => $tambahan->KeString(),
            'Lembur' => ($lembur ?? Uang::Dari($baris->Lembur))->KeString(),
            'PotonganKasbon' => $potonganKasbon->KeString(),
            'PotonganLain' => $potonganLain->KeString(),
            'PotonganTerlambat' => ($potonganTerlambat ?? Uang::Dari($baris->PotonganTerlambat))->KeString(),
            'PotonganTidakMasuk' => ($potonganTidakMasuk ?? Uang::Dari($baris->PotonganTidakMasuk))->KeString(),
            'Catatan' => $catatan,
        ]);

        // D-440: jam lembur yang diubah menghitung ulang uang lemburnya dari tarif; tanpa tarif, nominal isian dipakai.
        if ($lemburMenit !== null && $lemburMenit !== $baris->LemburMenit) {
            $baris->LemburMenit = $lemburMenit;
            $karyawan = Karyawan::query()->findOrFail($baris->IdKaryawan);

            if ($karyawan->TarifLemburPerJam !== null) {
                $baris->Lembur = PenghitungTarifKehadiran::HitungLembur($karyawan, $lemburMenit)->KeString();
            }
        }

        if ($hariMasuk !== null) {
            if ($baris->UpahHarian === null) {
                throw new PelanggaranAturanBisnis('BukanUpahHarian', 'Karyawan ini digaji tetap, jadi tidak punya hari masuk.', 'HariMasuk');
            }

            if ($hariMasuk < 0 || $hariMasuk > $rekap->HitungJumlahHari()) {
                throw new PelanggaranAturanBisnis('HariMasukTidakValid', 'Hari masuk harus antara 0 dan '.$rekap->HitungJumlahHari().'.', 'HariMasuk');
            }

            $baris->HariMasuk = $hariMasuk;
            $baris->GajiPokok = Uang::Dari($baris->UpahHarian)->Kali($hariMasuk)->KeString();

            // D-376: tunjangan per hari masuk mengikuti hari masuk yang dikoreksi.
            if ($baris->RincianTunjangan !== null) {
                $tunj = PenghitungGajiProrata::HitungTunjangan($baris->RincianTunjangan, $baris->HariProrata ?? $rekap->HitungPembagiHari(), $rekap->HitungPembagiHari(), $hariMasuk);
                $baris->Tunjangan = $tunj['Total']->KeString();
                $baris->RincianTunjangan = $tunj['Rincian'];
            }
        }

        $this->HitungUlangBpjs($rekap, $baris, $hariMasuk !== null);
        $bersih = $baris->HitungKotor()->Kurangi($baris->HitungPotongan());

        if ($bersih->BernilaiNegatif()) {
            throw new PelanggaranAturanBisnis('GajiBersihMinus', 'Potongan melebihi gaji kotor. Kurangi potongan.', 'PotonganLain');
        }

        $baris->Bersih = $bersih->KeString();
        $baris->save();
        $this->audit->Catat('rekap-gaji.ubah', $rekap, nilaiLama: $lama, nilaiBaru: $baris->only($kolomAudit));
    }

    public const MAKS_TAMBAHAN_MASSAL = 500;

    private const MAKS_HARI_MUNDUR_MINGGUAN = 366;

    /**
     * Aksi massal draf rekap (audit kemudahan pakai): menambah `Tambahan` (bonus, THR, tunjangan) pada karyawan
     * terpilih dengan jumlah yang sama. Tiap baris lewat [TerapkanBaris] sehingga validasi (gaji bersih tidak minus) dan
     * audit per baris sama. Semua atau tidak sama sekali: satu karyawan gagal membatalkan seluruhnya. Catatan, bila
     * diisi, menggantikan catatan baris.
     *
     * @param  list<string>  $uuidKaryawan
     * @return int jumlah baris yang diubah
     *
     * @throws PelanggaranAturanBisnis PilihanKosong, TerlaluBanyak, JumlahTidakValid, BarisTidakDikenal, GajiBersihMinus, RekapSudahDibayar
     */
    public function TambahanMassal(RekapGaji $rekap, array $uuidKaryawan, Uang $tambahan, ?string $catatan): int
    {
        $uuidKaryawan = array_values(array_unique($uuidKaryawan));

        if ($uuidKaryawan === []) {
            throw new PelanggaranAturanBisnis('PilihanKosong', 'Pilih minimal satu karyawan.', 'Uuid');
        }

        if (count($uuidKaryawan) > self::MAKS_TAMBAHAN_MASSAL) {
            throw new PelanggaranAturanBisnis('TerlaluBanyak', 'Maksimal '.self::MAKS_TAMBAHAN_MASSAL.' karyawan sekali proses.', 'Uuid');
        }

        if ($tambahan->BernilaiNegatif() || $tambahan->BernilaiNol()) {
            throw new PelanggaranAturanBisnis('JumlahTidakValid', 'Isi tambahan lebih dari 0.', 'Tambahan');
        }

        return DB::transaction(function () use ($rekap, $uuidKaryawan, $tambahan, $catatan): int {
            $rekap = $this->KunciDraf($rekap);
            $idKaryawan = Karyawan::query()->whereIn('Uuid', $uuidKaryawan)->pluck('Id', 'Uuid');
            $baris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->whereIn('IdKaryawan', $idKaryawan->values())->get()->keyBy('IdKaryawan');
            $sisaKasbon = $this->HitungSisaKasbon(array_values(array_map('intval', $idKaryawan->all())));

            foreach ($uuidKaryawan as $uuid) {
                $b = $baris->get($idKaryawan->get($uuid));

                if ($b === null) {
                    throw new PelanggaranAturanBisnis('BarisTidakDikenal', 'Sebagian karyawan tidak ada di rekap gaji. Muat ulang halaman.', 'Uuid');
                }

                $this->TerapkanBaris(
                    $rekap,
                    $b,
                    $sisaKasbon[$b->IdKaryawan] ?? Uang::Nol(),
                    Uang::Dari($b->Tambahan)->Tambah($tambahan),
                    Uang::Dari($b->PotonganKasbon),
                    Uang::Dari($b->PotonganLain),
                    $catatan ?? $b->Catatan,
                );
            }

            $this->HitungTotal($rekap);

            return count($uuidKaryawan);
        });
    }

    /**
     * Hitung ulang bagian yang berasal dari absensi pada draf (D-448): hari masuk, jam lembur, terlambat, dan tidak
     * masuk beserta uangnya, dengan tarif karyawan sekarang. Dipakai bila absensi, jadwal, atau tarif dikoreksi setelah
     * draf dibuat, tanpa menghapus draf. Tambahan, potongan lain, komisi, dan catatan tidak disentuh. Uang yang tarifnya
     * tidak diisi tetap memakai nominal yang diketik. Potongan kasbon hanya dikecilkan bila gaji tidak lagi cukup.
     *
     * Karyawan tanpa satu pun absensi atau cuti berbayar di periode dilewati: hari masuknya diisi tangan dan tidak boleh
     * berubah jadi 0. Semua atau tidak sama sekali.
     *
     * @param  list<string>  $uuidKaryawan
     * @return array{Diubah: int, TanpaAbsensi: list<string>} nama karyawan yang dilewati karena tidak punya absensi
     */
    public function IsiDariAbsensi(RekapGaji $rekap, array $uuidKaryawan): array
    {
        $this->kehadiranRentang = [];

        return DB::transaction(function () use ($rekap, $uuidKaryawan): array {
            $rekap = $this->KunciDraf($rekap);
            $karyawan = Karyawan::query()->whereIn('Uuid', $uuidKaryawan)->get()->keyBy('Id');
            $baris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->whereIn('IdKaryawan', $karyawan->keys()->all())->lockForUpdate()->get();

            if ($baris->isEmpty() || $baris->count() !== count(array_unique($uuidKaryawan))) {
                throw new PelanggaranAturanBisnis('BarisTidakDikenal', 'Sebagian karyawan tidak ada di rekap gaji. Muat ulang halaman.', 'Uuid');
            }

            $jumlahHari = $rekap->HitungJumlahHari();
            $pembagi = $rekap->HitungPembagiHari();
            $kolomAudit = ['HariMasuk', 'LemburMenit', 'Lembur', 'TerlambatMenit', 'PotonganTerlambat', 'HariTidakMasuk', 'PotonganTidakMasuk', 'PotonganKasbon', 'Bersih'];
            $diubah = 0;
            $tanpaAbsensi = [];

            foreach ($baris as $b) {
                $k = $karyawan->get($b->IdKaryawan) ?? throw new PelanggaranAturanBisnis('BarisTidakDikenal', 'Karyawan ini tidak ada di rekap gaji.');
                ['Hadir' => $hadir, 'HariMasuk' => $hariMasuk] = $this->AmbilKehadiran($b->AmbilRentang($rekap));

                if (! isset($hariMasuk[$k->Id])) {
                    $tanpaAbsensi[] = $k->Nama;

                    continue;
                }

                $lama = $b->only($kolomAudit);
                $h = $hadir[$k->Id] ?? ['TerlambatMenit' => 0, 'LemburMenit' => 0, 'HariTidakMasuk' => 0, 'HariBerjadwal' => 0];
                $b->HariMasuk = min($hariMasuk[$k->Id], $jumlahHari);

                if ($b->UpahHarian !== null) {
                    $b->GajiPokok = Uang::Dari($b->UpahHarian)->Kali($b->HariMasuk)->KeString();
                }

                if ($b->RincianTunjangan !== null) {
                    $tunj = PenghitungGajiProrata::HitungTunjangan($b->RincianTunjangan, $b->HariProrata ?? $pembagi, $pembagi, $b->HariMasuk);
                    $b->Tunjangan = $tunj['Total']->KeString();
                    $b->RincianTunjangan = $tunj['Rincian'];
                }

                $b->LemburMenit = $h['LemburMenit'];
                $b->TerlambatMenit = $h['TerlambatMenit'];
                $b->HariTidakMasuk = $h['HariTidakMasuk'];

                if ($k->TarifLemburPerJam !== null) {
                    $b->Lembur = PenghitungTarifKehadiran::HitungLembur($k, $h['LemburMenit'])->KeString();
                }

                if ($k->PotonganTerlambatPerMenit !== null) {
                    $b->PotonganTerlambat = PenghitungTarifKehadiran::HitungPotonganTerlambat($k, $h['TerlambatMenit'])->KeString();
                }

                if ($k->PotonganTidakMasukPerHari !== null) {
                    $b->PotonganTidakMasuk = PenghitungTarifKehadiran::HitungPotonganTidakMasuk($k, $h['HariTidakMasuk'], $h['HariBerjadwal'], Uang::Dari($b->GajiPokok))->KeString();
                }

                $this->BatasiPotongan($rekap, $b, $k);

                if ($b->isDirty()) {
                    $b->save();
                    $diubah++;
                    $this->audit->Catat('rekap-gaji.isi-dari-absensi', $rekap, nilaiLama: ['Karyawan' => $k->Nama, ...$lama], nilaiBaru: ['Karyawan' => $k->Nama, ...$b->only($kolomAudit)]);
                }
            }

            $this->HitungTotal($rekap);

            return ['Diubah' => $diubah, 'TanpaAbsensi' => $tanpaAbsensi];
        });
    }

    /**
     * Potongan tidak boleh membuat gaji minus, urutannya sama dengan saat draf dibuat: potongan lain (diketik, jadi
     * ditolak bila tidak cukup), terlambat, tidak masuk, iuran BPJS, lalu kasbon.
     */
    private function BatasiPotongan(RekapGaji $rekap, RekapGajiBaris $b, Karyawan $k): void
    {
        $kasbon = Uang::Dari($b->PotonganKasbon);
        $sisa = $b->HitungKotor()->Kurangi(Uang::Dari($b->PotonganLain));

        if ($sisa->BernilaiNegatif()) {
            throw new PelanggaranAturanBisnis('GajiBersihMinus', "Potongan lain {$k->Nama} melebihi gajinya setelah dihitung dari absensi. Kurangi dulu potongan lainnya.", 'Umum');
        }

        foreach (['PotonganTerlambat', 'PotonganTidakMasuk'] as $kolom) {
            $potong = Uang::Dari((string) $b->getAttribute($kolom));
            $potong = $potong->Bandingkan($sisa) > 0 ? $sisa : $potong;
            $b->setAttribute($kolom, $potong->KeString());
            $sisa = $sisa->Kurangi($potong);
        }

        $b->PotonganKasbon = '0.00';
        $this->HitungUlangBpjs($rekap, $b, true);
        $sisa = $b->HitungKotor()->Kurangi($b->HitungPotongan());
        $kasbon = $kasbon->Bandingkan($sisa) > 0 ? $sisa : $kasbon;
        $b->PotonganKasbon = $kasbon->KeString();
        $b->Bersih = $sisa->Kurangi($kasbon)->KeString();
    }

    public function Hapus(RekapGaji $rekap): void
    {
        DB::transaction(function () use ($rekap): void {
            $rekap = $this->KunciDraf($rekap);
            RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->delete();
            $this->audit->Catat('rekap-gaji.hapus', $rekap, nilaiLama: ['Periode' => $rekap->Periode, 'TotalBersih' => $rekap->TotalBersih]);
            $rekap->delete();
        });
    }

    public function Bayar(RekapGaji $rekap, CarbonImmutable $tanggal, string $uuidAkunKasBank, string $uuidAkunBeban, int $idPengguna): RekapGaji
    {
        if ($tanggal->toDateString() > $this->HariIni()->toDateString()) {
            throw new PelanggaranAturanBisnis('TanggalDiMasaDepan', 'Tanggal bayar tidak boleh setelah hari ini.', 'Tanggal');
        }

        $akunKas = $this->akun->CariKasBankDariUuid($uuidAkunKasBank)['Id'] ?? throw new PelanggaranAturanBisnis('AkunKasBankWajib', 'Pilih akun kas atau bank.', 'AkunKasBank');
        $akunBeban = $this->akun->CariDariUuid($uuidAkunBeban, [TipeAkun::Beban])['Id'] ?? throw new PelanggaranAturanBisnis('AkunBebanWajib', 'Pilih akun beban gaji.', 'AkunBeban');

        return DB::transaction(function () use ($rekap, $tanggal, $akunKas, $akunBeban, $idPengguna): RekapGaji {
            $rekap = $this->Kunci($rekap, StatusRekapGaji::Disetujui);
            $baris = RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->get();

            if ($baris->isEmpty() || Uang::Dari($rekap->TotalKotor)->BernilaiNol()) {
                throw new PelanggaranAturanBisnis('RekapKosong', 'Rekap gaji ini belum berisi gaji untuk dibayar.');
            }

            $outlet = Karyawan::query()->whereKey($baris->pluck('IdKaryawan')->all())->pluck('IdOutlet', 'Id');
            /** @var array<int, array{Kotor: Uang, Kasbon: Uang, Lain: Uang, Bersih: Uang, BpjsUsaha: Uang, BpjsSemua: Uang}> $perOutlet kunci 0 = tanpa outlet */
            $perOutlet = [];

            foreach ($baris as $b) {
                $kunci = (int) ($outlet[$b->IdKaryawan] ?? 0);
                $nilai = $perOutlet[$kunci] ?? ['Kotor' => Uang::Nol(), 'Kasbon' => Uang::Nol(), 'Lain' => Uang::Nol(), 'Bersih' => Uang::Nol(), 'BpjsUsaha' => Uang::Nol(), 'BpjsSemua' => Uang::Nol()];
                $perOutlet[$kunci] = [
                    'Kotor' => $nilai['Kotor']->Tambah($b->HitungKotor()),
                    'Kasbon' => $nilai['Kasbon']->Tambah(Uang::Dari($b->PotonganKasbon)),
                    'Lain' => $nilai['Lain']->Tambah(Uang::Dari($b->PotonganLain))->Tambah(Uang::Dari($b->PotonganTerlambat))->Tambah(Uang::Dari($b->PotonganTidakMasuk)),
                    'Bersih' => $nilai['Bersih']->Tambah(Uang::Dari($b->Bersih)),
                    'BpjsUsaha' => $nilai['BpjsUsaha']->Tambah(Uang::Dari($b->BpjsPemberiKerja)),
                    'BpjsSemua' => $nilai['BpjsSemua']->Tambah(Uang::Dari($b->BpjsPekerja))->Tambah(Uang::Dari($b->BpjsPemberiKerja)),
                ];
            }

            $barisJurnal = [];
            $adaBpjs = array_filter($perOutlet, fn (array $n): bool => ! $n['BpjsSemua']->BernilaiNol()) !== [];

            // D-380: akun BPJS dibuat saat pertama dipakai bagi tenant yang menerapkan template sebelum peran ini ada.
            if ($adaBpjs) {
                $this->akunPeran->Pastikan(PeranAkun::UtangBpjs, '2-1250', 'Utang Iuran BPJS');
                $this->akunPeran->Pastikan(PeranAkun::BebanBpjs, '6-1100', 'Beban BPJS Ditanggung Usaha');
            }

            foreach ($perOutlet as $kunci => $n) {
                $idOutlet = $kunci === 0 ? null : $kunci;
                $barisJurnal[] = new DataBarisJurnal(peran: null, idAkun: $akunBeban, idOutlet: $idOutlet, debit: $n['Kotor'], kredit: Uang::Nol(), memo: "Gaji {$rekap->AmbilLabel()}");
                $barisJurnal[] = DataBarisJurnal::Kredit(PeranAkun::PiutangKaryawan, $n['Kasbon'], $idOutlet, 'Potongan kasbon');
                $barisJurnal[] = DataBarisJurnal::Kredit(PeranAkun::PendapatanLain, $n['Lain'], $idOutlet, 'Potongan lain & kehadiran gaji');
                $barisJurnal[] = new DataBarisJurnal(peran: null, idAkun: $akunKas, idOutlet: $idOutlet, debit: Uang::Nol(), kredit: $n['Bersih'], memo: 'Gaji dibayar');

                if ($adaBpjs) {
                    $barisJurnal[] = DataBarisJurnal::Debit(PeranAkun::BebanBpjs, $n['BpjsUsaha'], $idOutlet, 'Iuran BPJS bagian usaha');
                    $barisJurnal[] = DataBarisJurnal::Kredit(PeranAkun::UtangBpjs, $n['BpjsSemua'], $idOutlet, 'Iuran BPJS belum disetor');
                }
            }

            // D-441: bayar ulang sesudah pembatalan butuh kunci jurnal sendiri (jurnal lama tetap ada).
            $ke = count($this->jurnalSumber->Ambil(JenisSumberJurnal::RekapGaji, $rekap->Id));
            $hasil = $this->posting->Jalankan(new DataJurnal(
                jenisSumber: JenisSumberJurnal::RekapGaji,
                idSumber: $rekap->Id,
                uuidSumber: $rekap->Uuid,
                nomorSumber: $rekap->Periode,
                tanggal: $tanggal,
                keterangan: "Rekap gaji {$rekap->AmbilLabel()}",
                baris: $barisJurnal,
                idPengguna: $idPengguna,
                kunciSumber: $ke === 0 ? 'Utama' : "Utama-{$ke}",
            ));

            $this->PotongKasbon($rekap, array_values($baris->all()), $tanggal, $idPengguna);
            $this->riwayat->Catat(RekapGaji::JENIS_DOKUMEN, $rekap->Id, StatusRekapGaji::Disetujui->value, StatusRekapGaji::Dibayar->value, $idPengguna);
            $rekap->fill([
                'Status' => StatusRekapGaji::Dibayar,
                'TanggalBayar' => $tanggal->toDateString(),
                'IdAkunKasBank' => $akunKas,
                'IdAkunBeban' => $akunBeban,
                'IdJurnal' => $hasil->idJurnal,
                'DibayarOleh' => $idPengguna,
                'DibayarPada' => now(),
            ])->save();
            $this->audit->Catat('rekap-gaji.bayar', $rekap, nilaiBaru: ['Periode' => $rekap->Periode, 'TotalBersih' => $rekap->TotalBersih, 'Nomor' => $hasil->nomor]);

            return $rekap;
        });
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} tanggal mulai & selesai (termasuk) rentang rekap
     */
    private function TentukanRentang(string $periode, SiklusGaji $siklus): array
    {
        $hariIni = $this->HariIni();

        if ($siklus === SiklusGaji::Bulanan) {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) !== 1) {
                throw new PelanggaranAturanBisnis('PeriodeTidakValid', 'Periode harus berformat tahun-bulan, misal 2026-09.', 'Periode');
            }

            if ($periode > $hariIni->format('Y-m')) {
                throw new PelanggaranAturanBisnis('PeriodeBelumMulai', 'Rekap gaji hanya untuk bulan berjalan atau sebelumnya.', 'Periode');
            }

            $awal = CarbonImmutable::createFromFormat('!Y-m', $periode) ?: throw new PelanggaranAturanBisnis('PeriodeTidakValid', 'Periode tidak valid.', 'Periode');

            return [$awal, $awal->endOfMonth()->startOfDay()];
        }

        $awal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $periode) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $periode) : null;

        if (! $awal instanceof CarbonImmutable || $awal->format('Y-m-d') !== $periode) {
            throw new PelanggaranAturanBisnis('PeriodeTidakValid', 'Tanggal mulai minggu harus berformat tahun-bulan-tanggal, misal 2026-10-19.', 'Periode');
        }

        if ($awal > $hariIni) {
            throw new PelanggaranAturanBisnis('PeriodeBelumMulai', 'Rekap gaji mingguan tidak bisa dimulai setelah hari ini.', 'Periode');
        }

        if ($awal < $hariIni->subDays(self::MAKS_HARI_MUNDUR_MINGGUAN)) {
            throw new PelanggaranAturanBisnis('PeriodeTerlaluLama', 'Tanggal mulai terlalu lama. Rekap mingguan hanya sampai satu tahun ke belakang.', 'Periode');
        }

        return [$awal, $awal->addDays(6)];
    }

    /**
     * Periode bertanggal bebas (D-439, D-454), paling panjang satu siklus. Kurang dari satu siklus = gaji per hari kalender.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function TentukanRentangBebas(string $dari, string $sampai, SiklusGaji $siklus): array
    {
        $awal = CarbonImmutable::parse($dari);
        $akhir = CarbonImmutable::parse($sampai);
        $jumlahHari = (int) $awal->diffInDays($akhir, false) + 1;

        $maks = $siklus === SiklusGaji::Mingguan ? 7 : 31;

        if ($jumlahHari < 1) {
            throw new PelanggaranAturanBisnis('PeriodeTidakValid', 'Tanggal akhir tidak boleh sebelum tanggal mulai.', 'Sampai');
        }

        if ($jumlahHari > $maks) {
            throw new PelanggaranAturanBisnis('PeriodeTidakValid', 'Periode gaji '.mb_strtolower($siklus->AmbilLabel())." paling lama {$maks} hari.", 'Sampai');
        }

        if ($awal > $this->HariIni()) {
            throw new PelanggaranAturanBisnis('PeriodeBelumMulai', 'Rekap gaji tidak bisa dimulai setelah hari ini.', 'Periode');
        }

        return [$awal, $akhir];
    }

    /**
     * Tanggal yang sudah digaji per karyawan di rekap lain yang beririsan (D-454), semua status dan semua siklus.
     * `AdaBpjs` = salah satunya sudah memuat iuran BPJS. Dibaca dengan kunci supaya melihat rekap yang baru disimpan
     * transaksi lain.
     *
     * @param  list<int>  $idKaryawan
     * @return array<int, array{Rentang: list<array{Dari: string, Sampai: string}>, AdaBpjs: bool}>
     */
    private function AmbilRentangTerpakai(array $idKaryawan, CarbonImmutable $awal, CarbonImmutable $akhir): array
    {
        $rekap = RekapGaji::query()->where('TanggalMulai', '<=', $akhir->toDateString())->where('TanggalSelesai', '>=', $awal->toDateString())
            ->sharedLock()->get()->keyBy('Id');
        $hasil = [];

        foreach (RekapGajiBaris::query()->whereIn('IdRekapGaji', $rekap->keys()->all())->whereIn('IdKaryawan', $idKaryawan)->sharedLock()->get() as $b) {
            $rentang = array_values(array_filter(
                $b->AmbilRentang($rekap->get($b->IdRekapGaji) ?? throw new LogicException('Rekap gaji baris tidak ditemukan.')),
                fn (array $r): bool => $r['Dari'] <= $akhir->toDateString() && $r['Sampai'] >= $awal->toDateString(),
            ));

            if ($rentang === []) {
                continue;
            }

            $hasil[$b->IdKaryawan] = [
                'Rentang' => [...($hasil[$b->IdKaryawan]['Rentang'] ?? []), ...$rentang],
                'AdaBpjs' => ($hasil[$b->IdKaryawan]['AdaBpjs'] ?? false) || $b->RincianBpjs !== null,
            ];
        }

        return $hasil;
    }

    /**
     * Kehadiran semua karyawan untuk sekumpulan rentang tanggal, dijumlahkan. Disimpan per rentang karena hampir semua
     * karyawan di satu rekap memakai rentang yang sama.
     *
     * @param  list<array{Dari: string, Sampai: string}>  $rentang
     * @return array{Hadir: array<int, array{TerlambatMenit: int, LemburMenit: int, HariTidakMasuk: int, HariBerjadwal: int}>, HariMasuk: array<int, int>}
     */
    private function AmbilKehadiran(array $rentang): array
    {
        $kunci = serialize($rentang);

        if (isset($this->kehadiranRentang[$kunci])) {
            return $this->kehadiranRentang[$kunci];
        }

        $hadir = [];
        $hariMasuk = [];

        foreach ($rentang as $r) {
            foreach ($this->kehadiran->Hitung($r['Dari'], $r['Sampai'], $this->HariIni()) as $id => $h) {
                $hadir[$id] = [
                    'TerlambatMenit' => ($hadir[$id]['TerlambatMenit'] ?? 0) + $h['TerlambatMenit'],
                    'LemburMenit' => ($hadir[$id]['LemburMenit'] ?? 0) + $h['LemburMenit'],
                    'HariTidakMasuk' => ($hadir[$id]['HariTidakMasuk'] ?? 0) + $h['HariTidakMasuk'],
                    'HariBerjadwal' => ($hadir[$id]['HariBerjadwal'] ?? 0) + $h['HariBerjadwal'],
                ];
            }

            foreach ($this->kehadiran->HitungHariMasuk($r['Dari'], $r['Sampai']) as $id => $jumlah) {
                $hariMasuk[$id] = ($hariMasuk[$id] ?? 0) + $jumlah;
            }
        }

        return $this->kehadiranRentang[$kunci] = ['Hadir' => $hadir, 'HariMasuk' => $hariMasuk];
    }

    /**
     * @param  list<array{Dari: string, Sampai: string}>  $rentang
     */
    private function HitungKomisi(int $idKaryawan, array $rentang): Uang
    {
        $total = Uang::Nol();

        foreach ($rentang as $r) {
            $perKaryawan = $this->komisiRentang["{$r['Dari']}:{$r['Sampai']}"] ??= $this->komisi->AmbilBersihPerKaryawan($r['Dari'], $r['Sampai']);
            $total = $total->Tambah(Uang::Dari($perKaryawan[$idKaryawan] ?? '0'));
        }

        return $total;
    }

    /**
     * @param  list<RekapGajiBaris>  $baris
     */
    private function PotongKasbon(RekapGaji $rekap, array $baris, CarbonImmutable $tanggal, int $idPengguna): void
    {
        $kasbon = $this->kasbon->AmbilAktifPerKaryawan(array_map(fn (RekapGajiBaris $b): int => $b->IdKaryawan, $baris));

        foreach ($baris as $b) {
            $sisaPotong = Uang::Dari($b->PotonganKasbon);

            foreach ($kasbon[$b->IdKaryawan] ?? [] as $k) {
                if ($sisaPotong->BernilaiNol()) {
                    break;
                }

                $sisaKasbon = Uang::Dari($k->Sisa);
                $potong = $sisaPotong->Bandingkan($sisaKasbon) > 0 ? $sisaKasbon : $sisaPotong;
                $this->kelolaKasbon->PotongDariGaji($k, $tanggal, $potong, $rekap->Id, $idPengguna);
                $sisaPotong = $sisaPotong->Kurangi($potong);
            }

            if (! $sisaPotong->BernilaiNol()) {
                throw new PelanggaranAturanBisnis('MelebihiSisaKasbon', 'Potongan kasbon melebihi sisa kasbon karyawan. Muat ulang rekap lalu sesuaikan potongan.');
            }
        }
    }

    private function KunciDraf(RekapGaji $rekap): RekapGaji
    {
        return $this->Kunci($rekap, StatusRekapGaji::Draf);
    }

    /** Mengunci rekap lalu memastikan statusnya `$wajib` (D-376: ubah hanya draf, bayar hanya yang disetujui). */
    private function Kunci(RekapGaji $rekap, StatusRekapGaji $wajib): RekapGaji
    {
        $rekap = RekapGaji::query()->whereKey($rekap->Id)->lockForUpdate()->firstOrFail();

        if ($rekap->Status === $wajib) {
            return $rekap;
        }

        throw match ($rekap->Status) {
            StatusRekapGaji::Dibayar => new PelanggaranAturanBisnis('RekapSudahDibayar', 'Rekap gaji yang sudah dibayar tidak bisa diubah.'),
            StatusRekapGaji::Disetujui => new PelanggaranAturanBisnis('RekapSudahDisetujui', 'Rekap gaji sudah disetujui. Kembalikan ke draf dulu untuk mengubahnya.'),
            StatusRekapGaji::Draf => new PelanggaranAturanBisnis('RekapBelumDisetujui', 'Setujui rekap gaji dulu sebelum dibayar.'),
        };
    }

    private function HitungTotal(RekapGaji $rekap): void
    {
        $kotor = Uang::Nol();
        $potongan = Uang::Nol();
        $bersih = Uang::Nol();

        foreach (RekapGajiBaris::query()->where('IdRekapGaji', $rekap->Id)->get() as $b) {
            $kotor = $kotor->Tambah($b->HitungKotor());
            $potongan = $potongan->Tambah($b->HitungPotongan());
            $bersih = $bersih->Tambah(Uang::Dari($b->Bersih));
        }

        $rekap->fill(['TotalKotor' => $kotor->KeString(), 'TotalPotongan' => $potongan->KeString(), 'TotalBersih' => $bersih->KeString()])->save();
    }

    /**
     * @param  list<int>  $idKaryawan
     * @return array<int, Uang>
     */
    private function HitungSisaKasbon(array $idKaryawan): array
    {
        $hasil = [];

        foreach ($this->kasbon->AmbilAktifPerKaryawan($idKaryawan) as $id => $daftar) {
            $hasil[$id] = array_reduce($daftar, fn (Uang $t, $k): Uang => $t->Tambah(Uang::Dari($k->Sisa)), Uang::Nol());
        }

        return $hasil;
    }

    /**
     * D-380: aturan & tarif BPJS untuk rekap bulanan yang mulai [tanggal], atau null bila kedua saklar mati.
     *
     * @return array{Aturan: array{BpjsKesehatanAktif: bool, BpjsKetenagakerjaanAktif: bool, IkutJht: bool, IkutJp: bool, TingkatRisikoJkk: string}, Tarif: array<string, array{PersenPemberiKerja: string, PersenPekerja: string, BatasUpah: string|null}>}|null
     */
    private function SiapkanBpjs(string $tanggal): ?array
    {
        $aturan = $this->aturanGaji->Ambil();

        if (! $aturan['BpjsKesehatanAktif'] && ! $aturan['BpjsKetenagakerjaanAktif']) {
            return null;
        }

        return ['Aturan' => $aturan, 'Tarif' => $this->tarifBpjs->Ambil($tanggal, TingkatRisikoJkk::from($aturan['TingkatRisikoJkk']))];
    }

    /**
     * @param  array{BpjsKesehatanAktif: bool, BpjsKetenagakerjaanAktif: bool, IkutJht: bool, IkutJp: bool, TingkatRisikoJkk: string}  $aturan
     * @return list<ProgramBpjs>
     */
    private static function ProgramBpjsKaryawan(array $aturan, Karyawan $k): array
    {
        $program = [];

        if ($aturan['BpjsKesehatanAktif'] && $k->IkutBpjsKesehatan) {
            $program[] = ProgramBpjs::Kesehatan;
        }

        if ($aturan['BpjsKetenagakerjaanAktif'] && $k->IkutBpjsKetenagakerjaan) {
            array_push($program, ProgramBpjs::Jkk, ProgramBpjs::Jkm, ...($aturan['IkutJht'] ? [ProgramBpjs::Jht] : []), ...($aturan['IkutJp'] ? [ProgramBpjs::Jp] : []));
        }

        return $program;
    }

    /**
     * Σ nilai tunjangan `Tetap` sebulan penuh (dasar upah BPJS = gaji pokok + tunjangan tetap).
     *
     * @param  list<array{Nama: string, Dasar: string, Nilai: string, Hari: int|null, Jumlah: string}>|null  $rincian
     */
    private static function JumlahTunjanganTetap(?array $rincian): Uang
    {
        $jumlah = Uang::Nol();

        foreach ($rincian ?? [] as $t) {
            if ($t['Dasar'] === DasarTunjangan::Tetap->value) {
                $jumlah = $jumlah->Tambah(Uang::Dari($t['Nilai']));
            }
        }

        return $jumlah;
    }

    /**
     * Bagian pekerja tidak boleh membuat gaji minus: yang tidak tertutup [tersedia] dipindah ke bagian usaha dan dicatat
     * sebagai baris `DitanggungUsaha` (total iuran ke BPJS tetap sama).
     *
     * @param  array{Pekerja: Uang, PemberiKerja: Uang, Rincian: list<array<string, string>>}  $iuran
     * @return array{Pekerja: Uang, PemberiKerja: Uang, Rincian: list<array<string, string>>|null}
     */
    private static function BatasiIuran(array $iuran, Uang $tersedia): array
    {
        $rincian = array_values(array_filter($iuran['Rincian'], fn (array $r): bool => $r['Program'] !== 'DitanggungUsaha'));

        if ($rincian === []) {
            return ['Pekerja' => Uang::Nol(), 'PemberiKerja' => Uang::Nol(), 'Rincian' => null];
        }

        $pekerja = $iuran['Pekerja'];
        $pemberi = $iuran['PemberiKerja'];
        $tersedia = $tersedia->BernilaiNegatif() ? Uang::Nol() : $tersedia;

        if ($pekerja->Bandingkan($tersedia) > 0) {
            $kurang = $pekerja->Kurangi($tersedia);
            $pekerja = $tersedia;
            $pemberi = $pemberi->Tambah($kurang);
            $rincian[] = ['Program' => 'DitanggungUsaha', 'DasarUpah' => '0.00', 'PersenPekerja' => '0', 'PersenPemberiKerja' => '0', 'Pekerja' => Uang::Nol()->Kurangi($kurang)->KeString(), 'PemberiKerja' => $kurang->KeString()];
        }

        return ['Pekerja' => $pekerja, 'PemberiKerja' => $pemberi, 'Rincian' => $rincian];
    }

    /**
     * Draf diubah: iuran BPJS dihitung ulang dari upah baru bila [upahBerubah] (hari masuk upah harian dikoreksi), lalu
     * batas gaji tidak minus diterapkan lagi atas potongan lain yang berlaku sekarang.
     */
    private function HitungUlangBpjs(RekapGaji $rekap, RekapGajiBaris $baris, bool $upahBerubah): void
    {
        $rincian = $baris->RincianBpjs ?? [];

        if ($upahBerubah && $rekap->Siklus === SiklusGaji::Bulanan && $rekap->CekSiklusPenuh() && ($baris->RentangDihitung === null || $rincian !== [])) {
            // Program diambil dari aturan & data karyawan sekarang, karena baris yang upahnya 0 saat draf dibuat belum
            // punya rincian sama sekali.
            $bpjs = $this->SiapkanBpjs($rekap->TanggalMulai->toDateString());
            $karyawan = Karyawan::query()->find($baris->IdKaryawan);
            $program = $bpjs === null || ! $karyawan instanceof Karyawan ? [] : self::ProgramBpjsKaryawan($bpjs['Aturan'], $karyawan);
            $upah = Uang::Dari($baris->GajiPokok)->Tambah(self::JumlahTunjanganTetap($baris->RincianTunjangan));
            $iuran = PenghitungIuranBpjs::Hitung($upah, $bpjs['Tarif'] ?? [], $program);
        } elseif ($rincian !== []) {
            $iuran = ['Pekerja' => Uang::Nol(), 'PemberiKerja' => Uang::Nol(), 'Rincian' => []];

            foreach ($rincian as $r) {
                if (ProgramBpjs::tryFrom((string) $r['Program']) !== null) {
                    $iuran['Pekerja'] = $iuran['Pekerja']->Tambah(Uang::Dari((string) $r['Pekerja']));
                    $iuran['PemberiKerja'] = $iuran['PemberiKerja']->Tambah(Uang::Dari((string) $r['PemberiKerja']));
                    $iuran['Rincian'][] = array_map('strval', $r);
                }
            }
        } else {
            return;
        }

        $potonganLain = Uang::Dari($baris->PotonganKasbon)->Tambah(Uang::Dari($baris->PotonganLain))
            ->Tambah(Uang::Dari($baris->PotonganTerlambat))->Tambah(Uang::Dari($baris->PotonganTidakMasuk));
        $hasil = self::BatasiIuran($iuran, $baris->HitungKotor()->Kurangi($potonganLain));
        $baris->BpjsPekerja = $hasil['Pekerja']->KeString();
        $baris->BpjsPemberiKerja = $hasil['PemberiKerja']->KeString();
        $baris->RincianBpjs = $hasil['Rincian'];
    }

    private function HariIni(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now($this->profil->Ambil($this->konteks->Wajib())['ZonaWaktu'])->toDateString());
    }
}
