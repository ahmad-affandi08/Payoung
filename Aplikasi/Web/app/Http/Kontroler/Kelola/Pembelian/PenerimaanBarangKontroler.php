<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Pembelian;

use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Akuntansi\Kueri\SaldoUangLaci;
use App\Domain\Bersama\Dokumen\Enum\StatusDokumenTerposting;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Kasir\Kueri\InfoKategoriKas;
use App\Domain\Kasir\Kueri\OpsiPengeluaranPemilik;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\InfoGudang;
use App\Domain\Pembelian\Aksi\BatalkanPenerimaanBarang;
use App\Domain\Pembelian\Aksi\CatatBarangBukanStokBelanja;
use App\Domain\Pembelian\Aksi\CatatPengeluaranPermintaan;
use App\Domain\Pembelian\Aksi\SimpanBelanjaStok;
use App\Domain\Pembelian\Aksi\SimpanBelanjaStokTempo;
use App\Domain\Pembelian\Aksi\SimpanLampiranTambahanPenerimaan;
use App\Domain\Pembelian\Aksi\TautkanBelanjaKePermintaan;
use App\Domain\Pembelian\Aksi\TerimaBarang;
use App\Domain\Pembelian\Enum\StatusPermintaanPembelian;
use App\Domain\Pembelian\Kueri\DaftarDokumenPembelian;
use App\Domain\Pembelian\Kueri\DaftarPemasok;
use App\Domain\Pembelian\Kueri\DetailPembelian;
use App\Domain\Pembelian\Kueri\IsianFormPembelian;
use App\Domain\Pembelian\Kueri\PesananTerbukaUntukDiterima;
use App\Domain\Pembelian\Kueri\TampilanPermintaanPembelian;
use App\Domain\Pembelian\Layanan\PemrosesPenerimaanBarang;
use App\Domain\Pembelian\Layanan\PenyimpanLampiranPembelian;
use App\Domain\Pembelian\Model\PenerimaanBarang;
use App\Domain\Pembelian\Model\PenerimaanBarangLampiran;
use App\Domain\Pembelian\Model\PermintaanPembelian;
use App\Domain\Pembelian\Model\PermintaanPembelianDetail;
use App\Domain\Pembelian\Model\PesananPembelian;
use App\Http\Permintaan\Kelola\Pembelian\AlasanPembelianPermintaan;
use App\Http\Permintaan\Kelola\Pembelian\SimpanPenerimaanBarangPermintaan;
use App\Http\Respons\ResponsTabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Penerimaan barang (F-04 fase 1, `/kelola/pembelian/penerimaan`): daftar, form dari PO (`?pesanan=`) atau tanpa PO,
 * posting, detail, pembatalan (pembalik), lampiran; serta belanja stok satu langkah (`/kelola/pembelian/belanja-stok`).
 */
final class PenerimaanBarangKontroler extends DasarPembelianKontroler
{
    public function Daftar(Request $permintaan, DaftarDokumenPembelian $daftar, DaftarPemasok $pemasok): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarDokumenPembelian::KOLOM_URUT, DaftarDokumenPembelian::URUT_BAWAAN, DaftarDokumenPembelian::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Pembelian/Penerimaan/Daftar', 'Penerimaan', fn (): array => $daftar->Penerimaan($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiStatus' => self::Opsi(StatusDokumenTerposting::class),
            'OpsiPemasok' => $pemasok->AmbilPilihan(),
            'Izin' => $this->AmbilIzinPembelian(),
        ]);
    }

    /** D-396: ekspor daftar penerimaan barang sesuai filter & cari yang aktif (maks. batas ekspor laporan). */
    public function Ekspor(Request $permintaan, DaftarDokumenPembelian $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarDokumenPembelian::KOLOM_URUT, DaftarDokumenPembelian::URUT_BAWAAN, DaftarDokumenPembelian::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->Penerimaan($t, $this->IdOutletBoleh()),
            'Daftar Penerimaan Barang',
            'penerimaan-barang',
            [
                new KolomLaporan('Nomor penerimaan', JenisKolom::Teks, 24), new KolomLaporan('Tanggal', JenisKolom::Tanggal), new KolomLaporan('Pemasok', JenisKolom::Teks, 28),
                new KolomLaporan('Asal', JenisKolom::Teks, 24), new KolomLaporan('Lokasi', JenisKolom::Teks, 24), new KolomLaporan('Outlet', JenisKolom::Teks, 22),
                new KolomLaporan('Status', JenisKolom::Teks, 18), new KolomLaporan('Faktur', JenisKolom::Teks, 20), new KolomLaporan('Nilai', JenisKolom::Uang, jumlahkan: true),
            ],
            fn (array $b): array => [$b['Nomor'], $b['Tanggal'], $b['NamaPemasok'] ?? '', $b['BelanjaStok'] ? 'Belanja stok' : (($b['NomorPesanan'] ?? null) !== null ? "PO {$b['NomorPesanan']}" : 'Tanpa pesanan'), $b['NamaGudang'] ?? '', $b['NamaOutlet'] ?? '', $b['LabelStatus'], $b['Difakturkan'] ? 'Sudah difakturkan' : 'Belum difakturkan', $b['Total']],
        );
    }

    /**
     * `?pesanan={uuid}` = form terisi dari sisa pesanan. Tanpa itu, bila ada pesanan yang masih menunggu barang, tampil
     * halaman "pilih pesanan" lebih dulu (penerimaan tanpa pesanan tetap lewat `?tanpa-pesanan=1`). Tanpa pesanan terbuka,
     * langsung ke form tanpa pesanan supaya tidak ada langkah tambahan.
     */
    public function Buat(Request $permintaan, IsianFormPembelian $isian, DaftarPemasok $pemasok, PesananTerbukaUntukDiterima $terbuka): Response|RedirectResponse
    {
        $uuidPesanan = $permintaan->query('pesanan');
        $pesanan = null;

        if (is_string($uuidPesanan) && $uuidPesanan !== '') {
            $po = $this->CariDokumen(PesananPembelian::class, $uuidPesanan);

            if (! $po->Status->CekBolehDiterima()) {
                return to_route('kelola.pembelian.pesanan.detail', ['pesanan' => $po->Uuid])->withErrors(['Umum' => "Pesanan berstatus {$po->Status->AmbilLabel()} tidak bisa menerima barang."]);
            }

            $pesanan = $isian->PenerimaanDariPesanan($po);
        }

        $pesananTerbuka = $terbuka->Daftar(CarbonImmutable::parse($this->HariIni()), $this->IdOutletBoleh());

        if ($pesanan === null && $pesananTerbuka !== [] && ! $permintaan->boolean('tanpa-pesanan')) {
            return Inertia::render('Kelola/Pembelian/Penerimaan/Pilih', ['PesananTerbuka' => $pesananTerbuka]);
        }

        return Inertia::render('Kelola/Pembelian/Penerimaan/Form', [
            'Mode' => 'Penerimaan',
            'Pesanan' => $pesanan,
            'PesananTerbuka' => $pesanan === null ? $pesananTerbuka : [],
            'OpsiPemasok' => $pemasok->AmbilPilihan(),
            'OpsiGudang' => $this->AmbilOpsiGudang(),
            'OpsiAkun' => [],
            'UangLaci' => ['Total' => '0.00', 'PerGudang' => (object) []],
            'HariIni' => $this->HariIni(),
            'Lampiran' => self::AturanLampiran(),
            'MaksimalBaris' => PemrosesPenerimaanBarang::MAKS_BARIS,
        ]);
    }

    public function Simpan(SimpanPenerimaanBarangPermintaan $permintaan, TerimaBarang $terima, SimpanLampiranTambahanPenerimaan $lampiranTambahan): RedirectResponse
    {
        $uuidPesanan = $permintaan->validated('UuidPesananPembelian');
        $idGudang = null;

        if (is_string($uuidPesanan) && $uuidPesanan !== '') {
            $this->CariDokumen(PesananPembelian::class, $uuidPesanan);
        } else {
            $idGudang = $this->CariGudangBoleh((string) $permintaan->AmbilUuidGudang())->id;
        }

        $grn = DB::transaction(function () use ($terima, $permintaan, $idGudang, $lampiranTambahan): PenerimaanBarang {
            $grn = $terima->Jalankan($permintaan->AmbilData($idGudang, $this->Pelaku()->Id));
            $lampiranTambahan->Jalankan($grn, $permintaan->AmbilLampiranTambahan());

            return $grn;
        });

        return to_route('kelola.pembelian.penerimaan.detail', ['penerimaan' => $grn->Uuid])->with('Kilat', "{$grn->Nomor} dicatat. Stok bertambah dan hutang belum difakturkan tercatat.");
    }

    public function BuatBelanja(Request $request, DaftarPemasok $pemasok, DaftarAkunPilihan $akun, SaldoUangLaci $saldoLaci, PesananTerbukaUntukDiterima $terbuka): Response
    {
        $dariPermintaan = $this->AmbilDariPermintaan($request->query('permintaan'));

        return Inertia::render('Kelola/Pembelian/Penerimaan/Form', [
            'Mode' => 'BelanjaStok',
            'Pesanan' => null,
            'DariPermintaan' => $dariPermintaan,
            'PesananTerbuka' => $dariPermintaan === null ? $terbuka->Daftar(CarbonImmutable::parse($this->HariIni()), $this->IdOutletBoleh()) : [],
            'OpsiPemasok' => $pemasok->AmbilPilihan(),
            'OpsiGudang' => $this->AmbilOpsiGudang(),
            'OpsiAkun' => array_map(fn (array $a): array => ['Uuid' => $a['Uuid'], 'Kode' => $a['Kode'], 'Nama' => $a['Nama']], $akun->AmbilKasBank()),
            'OpsiKategori' => app(OpsiPengeluaranPemilik::class)->Ambil()['Kategori'],
            'UangLaci' => $this->AmbilUangLaci($saldoLaci),
            'HariIni' => $this->HariIni(),
            'Lampiran' => self::AturanLampiran(),
            'MaksimalBaris' => PemrosesPenerimaanBarang::MAKS_BARIS,
        ]);
    }

    /**
     * D-437: isian belanja stok dari permintaan pembelian yang Disetujui (barang stok saja, tanpa pemasok). Permintaan
     * lain atau yang tidak boleh dibelanjakan diabaikan, form terbuka kosong seperti biasa.
     *
     * @return array<string, mixed>|null
     */
    private function AmbilDariPermintaan(mixed $uuid): ?array
    {
        if (! is_string($uuid) || $uuid === '' || ! $this->CekIzin(IzinTenant::PembelianKelola)) {
            return null;
        }

        $dokumen = PermintaanPembelian::query()->where('Uuid', $uuid)->first();

        if ($dokumen === null || $dokumen->Status !== StatusPermintaanPembelian::Disetujui || ! $dokumen->Detail()->whereNotNull('IdProduk')->exists()) {
            return null;
        }

        $this->CariDokumen(PermintaanPembelian::class, $uuid);
        $isian = app(TampilanPermintaanPembelian::class)->Isian($dokumen);

        $bebas = $dokumen->Detail()->whereNull('IdProduk')->whereNull('IdTransaksiKasBank')->orderBy('Urutan')->get();
        $kategori = app(InfoKategoriKas::class)->AmbilBanyak(array_values(array_filter($bebas->pluck('IdKategoriKas')->all())));

        return [
            'Uuid' => $isian['Uuid'],
            'Nomor' => $isian['Nomor'],
            'UuidGudang' => $isian['UuidGudang'],
            'Baris' => $isian['Baris'],
            'BarisBebas' => array_values($bebas->map(fn (PermintaanPembelianDetail $d): array => [
                'Id' => $d->Id,
                'Nama' => $d->NamaProduk,
                'Satuan' => $d->SimbolSatuan,
                'Jumlah' => $d->Jumlah,
                'Kategori' => $d->IdKategoriKas === null ? null : ($kategori[$d->IdKategoriKas]['Nama'] ?? null),
                'Harga' => $d->HargaPerkiraan,
            ])->all()),
        ];
    }

    public function SimpanBelanja(SimpanPenerimaanBarangPermintaan $permintaan, SimpanBelanjaStok $simpan, SimpanBelanjaStokTempo $simpanTempo, TautkanBelanjaKePermintaan $tautkan, CatatPengeluaranPermintaan $catat, CatatBarangBukanStokBelanja $catatBukanStok, SimpanLampiranTambahanPenerimaan $lampiranTambahan): RedirectResponse
    {
        $gudang = $this->CariGudangBoleh((string) $permintaan->AmbilUuidGudang());
        $uuidPermintaan = $permintaan->AmbilUuidPermintaan();
        $dokumenPermintaan = $uuidPermintaan === null ? null : $this->CariDokumen(PermintaanPembelian::class, $uuidPermintaan);
        // Belanja dan penandaan permintaan satu transaksi: belanja yang gagal tidak menandai, penandaan yang ditolak membatalkan belanja.
        $pengeluaran = $permintaan->AmbilPengeluaran();

        if ($pengeluaran !== [] && ($dokumenPermintaan === null || $permintaan->CekBayarNanti() || $permintaan->CekDariUangLaci())) {
            throw new PelanggaranAturanBisnis('PengeluaranTidakBisa', 'Kebutuhan lain hanya bisa dicatat bersama belanja yang dibayar dari kas atau bank. Untuk cara bayar lain, catat lewat Catat pembelian di permintaan.');
        }

        $bukanStok = $permintaan->AmbilBarangBukanStok();

        if ($bukanStok !== [] && ($permintaan->CekBayarNanti() || $permintaan->CekDariUangLaci())) {
            throw new PelanggaranAturanBisnis('BarangBukanStokTidakBisa', 'Barang bukan stok hanya bisa dicatat bersama belanja yang dibayar dari kas atau bank.', 'BarangBukanStok');
        }

        $Tautkan = function (PenerimaanBarang $grn) use ($dokumenPermintaan, $tautkan, $catat, $pengeluaran, $permintaan, $catatBukanStok, $bukanStok, $lampiranTambahan): void {
            $lampiranTambahan->Jalankan($grn, $permintaan->AmbilLampiranTambahan());
            $catatBukanStok->Jalankan($grn, $bukanStok, (string) $permintaan->AmbilUuidAkun(), $permintaan->AmbilTanggalBelanja(), $this->Pelaku()->Id);

            if ($dokumenPermintaan === null) {
                return;
            }

            $idPengguna = $this->Pelaku()->Id;
            $tautkan->Jalankan($dokumenPermintaan, $grn, $idPengguna);

            foreach ($pengeluaran as $idBaris => $nominal) {
                $catat->Jalankan($dokumenPermintaan, $idBaris, $nominal, (string) $permintaan->AmbilUuidAkun(), $permintaan->AmbilTanggalBelanja(), null, $idPengguna);
            }
        };

        if ($permintaan->CekBayarNanti()) {
            $grn = DB::transaction(function () use ($simpanTempo, $permintaan, $gudang, $Tautkan): PenerimaanBarang {
                $grn = $simpanTempo->Jalankan($permintaan->AmbilDataBelanja($gudang->id, $this->Pelaku()->Id), $permintaan->AmbilTerminHari());
                $Tautkan($grn);

                return $grn;
            });

            return to_route('kelola.pembelian.penerimaan.detail', ['penerimaan' => $grn->Uuid])->with('Kilat', "Belanja stok {$grn->Nomor} dicatat: stok bertambah dan hutang ke pemasok tercatat di halaman Hutang.");
        }

        $grn = DB::transaction(function () use ($simpan, $permintaan, $gudang, $Tautkan): PenerimaanBarang {
            $grn = $simpan->Jalankan($permintaan->AmbilDataBelanja($gudang->id, $this->Pelaku()->Id));
            $Tautkan($grn);

            return $grn;
        });

        return to_route('kelola.pembelian.penerimaan.detail', ['penerimaan' => $grn->Uuid])->with('Kilat', $permintaan->CekDariUangLaci()
            ? "Belanja stok {$grn->Nomor} dicatat: stok bertambah dan uang laci yang tadi dicatat di kasir sudah punya barangnya."
            : "Belanja stok {$grn->Nomor} dicatat: stok bertambah dan kas/bank berkurang.");
    }

    /**
     * D-256: uang laci kasir yang dicatat keluar untuk belanja stok tetapi barangnya belum dicatat, per lokasi stok
     * (saldo outlet pemilik lokasi). Hanya lokasi dengan saldo positif yang dimuat.
     *
     * @return array{Total: string, PerGudang: array<string, string>|object}
     */
    private function AmbilUangLaci(SaldoUangLaci $saldoLaci): array
    {
        $perOutlet = $saldoLaci->PerOutlet();
        $perGudang = [];

        foreach (app(InfoGudang::class)->AmbilBoleh($this->IdOutletBoleh()) as $gudang) {
            $saldo = $gudang->idOutlet === null ? null : ($perOutlet[$gudang->idOutlet] ?? null);

            if ($saldo !== null) {
                $perGudang[$gudang->uuid] = $saldo->KeString();
            }
        }

        return ['Total' => $saldoLaci->Total()->KeString(), 'PerGudang' => $perGudang === [] ? (object) [] : $perGudang];
    }

    public function Detail(string $penerimaan, DetailPembelian $detail): Response
    {
        $grn = $this->CariDokumen(PenerimaanBarang::class, $penerimaan);
        $izin = $this->AmbilIzinPembelian();
        $aktif = $grn->Status === StatusDokumenTerposting::Diposting;

        return Inertia::render('Kelola/Pembelian/Penerimaan/Detail', [
            ...$detail->Penerimaan($grn),
            'Izin' => $izin,
            'Tindakan' => [
                'Batalkan' => $izin['Kelola'] && $aktif,
                'Retur' => $izin['Kelola'] && $aktif,
                'Fakturkan' => $izin['Kelola'] && $aktif && ! $grn->BelanjaStok && $grn->IdFakturPembelian === null && $grn->IdPemasok !== null,
                // v3.41: biaya pihak ketiga (ekspedisi, bea masuk) yang ditagih terpisah setelah barang diterima.
                'BiayaTambahan' => $izin['Kelola'] && $aktif,
            ],
        ]);
    }

    public function Batalkan(AlasanPembelianPermintaan $permintaan, string $penerimaan, BatalkanPenerimaanBarang $batalkan): RedirectResponse
    {
        $grn = $batalkan->Jalankan($this->CariDokumen(PenerimaanBarang::class, $penerimaan), $permintaan->AmbilAlasan(), $this->Pelaku()->Id);

        return to_route('kelola.pembelian.penerimaan.detail', ['penerimaan' => $grn->Uuid])->with('Kilat', "{$grn->Nomor} dibatalkan. Stok dan jurnalnya sudah dibalik.");
    }

    public function Lampiran(string $penerimaan, PenyimpanLampiranPembelian $penyimpan): StreamedResponse
    {
        $grn = $this->CariDokumen(PenerimaanBarang::class, $penerimaan);

        return $penyimpan->Unduh($grn->PathLampiran, $grn->NamaLampiran, $grn->MimeLampiran);
    }

    public function LampiranTambahan(string $penerimaan, int $lampiran, PenyimpanLampiranPembelian $penyimpan): StreamedResponse
    {
        $grn = $this->CariDokumen(PenerimaanBarang::class, $penerimaan);
        $berkas = PenerimaanBarangLampiran::query()->where('IdPenerimaanBarang', $grn->Id)->whereKey($lampiran)->firstOrFail();

        return $penyimpan->Unduh($berkas->PathLampiran, $berkas->NamaLampiran, $berkas->MimeLampiran);
    }

    /**
     * @return array{Ekstensi: list<string>, UkuranMaksimalKb: int}
     */
    public static function AturanLampiran(): array
    {
        return ['Ekstensi' => array_values(array_map('strval', (array) config('akuntansi.EkstensiLampiran'))), 'UkuranMaksimalKb' => (int) config('akuntansi.UkuranMaksimalLampiranKb')];
    }
}
