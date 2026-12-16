<?php

declare(strict_types=1);

namespace App\Domain\Pembelian\Aksi;

use App\Domain\Akuntansi\Aksi\CatatGiro;
use App\Domain\Akuntansi\Aksi\PostingJurnal;
use App\Domain\Akuntansi\Data\DataBarisJurnal;
use App\Domain\Akuntansi\Data\DataJurnal;
use App\Domain\Akuntansi\Enum\ArahGiro;
use App\Domain\Akuntansi\Enum\JenisSumberGiro;
use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Akuntansi\Enum\PeranAkun;
use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Akuntansi\Kueri\SaldoUangLaci;
use App\Domain\Akuntansi\Layanan\PenentuAkun;
use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Bersama\Audit\Layanan\PencatatAudit;
use App\Domain\Bersama\Dokumen\Enum\JenisDokumenBernomor;
use App\Domain\Bersama\Dokumen\Enum\StatusDokumenTerposting;
use App\Domain\Bersama\Dokumen\Layanan\PencatatRiwayatStatus;
use App\Domain\Bersama\Galat\PelanggaranAturanBisnis;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tenant\KonteksTenant;
use App\Domain\Pembelian\Data\DataPembayaranHutang;
use App\Domain\Pembelian\Enum\StatusFakturPembelian;
use App\Domain\Pembelian\Layanan\PemrosesPenerimaanBarang;
use App\Domain\Pembelian\Layanan\PenomorPembelian;
use App\Domain\Pembelian\Layanan\PenyimpanLampiranPembelian;
use App\Domain\Pembelian\Layanan\PenyusunJurnalPembelian;
use App\Domain\Pembelian\Model\FakturPembelian;
use App\Domain\Pembelian\Model\Pemasok;
use App\Domain\Pembelian\Model\PembayaranHutang;
use App\Domain\Pembelian\Model\PembayaranHutangAlokasi;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pembayaran hutang (F-04 fase 1, izin `pembelian.kelola`) dari akun kas/bank (`Akun.KasBank`) untuk satu atau banyak
 * faktur satu pemasok, boleh sebagian: tiap alokasi > 0 dan ≤ sisa faktur. Jurnal J-04.4: Dr `HutangUsaha` per outlet
 * faktur, Cr akun kas/bank (v3.42: atau Cr Hutang Giro bila dibayar dengan giro mundur; baris `Giro` dicatat).
 * Status faktur ikut sisa (DibayarSebagian/Lunas). Audit `pembayaran-hutang.posting`.
 *
 * Urutan kunci: faktur (urut Id) → pembayaran baru → penghitung BH & JU (L7).
 */
final class SimpanPembayaranHutang
{
    public const MAKS_FAKTUR = 100;

    public function __construct(
        private readonly KonteksTenant $konteks,
        private readonly DaftarAkunPilihan $akun,
        private readonly PemrosesPenerimaanBarang $pemroses,
        private readonly PenomorPembelian $penomor,
        private readonly PostingJurnal $postingJurnal,
        private readonly PenyimpanLampiranPembelian $lampiran,
        private readonly PencatatRiwayatStatus $riwayat,
        private readonly PencatatAudit $audit,
        private readonly CatatGiro $catatGiro,
        private readonly PenentuAkun $penentuAkun,
        private readonly SaldoUangLaci $saldoLaci,
    ) {}

    /**
     * @throws PelanggaranAturanBisnis PemasokTidakDikenal, AkunKasBankWajib, AlokasiTidakValid, MelebihiSisa, …
     */
    public function Jalankan(DataPembayaranHutang $data): PembayaranHutang
    {
        $akun = $data->giro === null && ! $data->dariUangLaci ? $this->akun->CariKasBankDariUuid($data->uuidAkun) : null;

        if ($data->giro === null && ! $data->dariUangLaci && $akun === null) {
            throw new PelanggaranAturanBisnis('AkunKasBankWajib', 'Pilih akun kas/bank aktif sebagai sumber pembayaran.', 'UuidAkun');
        }

        if ($data->giro !== null) {
            $this->catatGiro->PeriksaIsian($data->giro, $data->tanggal);
        }

        $berkas = $data->lampiran === null ? null : $this->lampiran->Simpan($this->konteks->Wajib(), 'pembayaran', $data->lampiran);

        try {
            return DB::transaction(fn (): PembayaranHutang => $this->Proses($data, $akun['Id'] ?? ($data->dariUangLaci ? null : $this->catatGiro->AmbilIdAkunPenampung(ArahGiro::Keluar)), $berkas), 3);
        } catch (Throwable $galat) {
            if ($berkas !== null) {
                $this->lampiran->Hapus($berkas['PathLampiran']);
            }

            throw $galat;
        }
    }

    /**
     * @param  array{PathLampiran: string, NamaLampiran: string, MimeLampiran: string, UkuranLampiran: int}|null  $berkas
     */
    private function Proses(DataPembayaranHutang $data, ?int $idAkun, ?array $berkas): PembayaranHutang
    {
        $pemasok = Pemasok::query()->withTrashed()->where('Uuid', $data->uuidPemasok)->first();

        if ($pemasok === null) {
            throw new PelanggaranAturanBisnis('PemasokTidakDikenal', 'Pemasok tidak ditemukan.', 'UuidPemasok');
        }

        if ($data->alokasi === [] || count($data->alokasi) > self::MAKS_FAKTUR) {
            throw new PelanggaranAturanBisnis('AlokasiTidakValid', 'Pilih 1 sampai '.self::MAKS_FAKTUR.' faktur yang dibayar.', 'Alokasi');
        }

        $faktur = FakturPembelian::query()->whereIn('Uuid', array_keys($data->alokasi))->orderBy('Id')->lockForUpdate()->get()->keyBy('Uuid');
        $total = Uang::Nol();
        $idOutlet = [];

        foreach ($data->alokasi as $uuid => $jumlah) {
            $f = $faktur->get((string) $uuid);

            if (! $f instanceof FakturPembelian || $f->IdPemasok !== $pemasok->Id || $f->BelanjaStok
                || $f->Status === StatusFakturPembelian::Dibatalkan || $f->Status === StatusFakturPembelian::Lunas) {
                throw new PelanggaranAturanBisnis('AlokasiTidakValid', 'Faktur yang dibayar harus faktur terbuka dari '.$pemasok->Nama.'.', "Alokasi.{$uuid}");
            }

            if ($jumlah->Bandingkan(Uang::Nol()) <= 0 || $jumlah->Bandingkan($f->AmbilSisa()) > 0) {
                throw new PelanggaranAturanBisnis('MelebihiSisa', "Pembayaran {$f->Nomor} harus lebih dari Rp 0 dan paling banyak sisa hutangnya {$f->AmbilSisa()->FormatRupiah()}.", "Alokasi.{$uuid}");
            }

            $total = $total->Tambah($jumlah);
            $idOutlet[(int) $f->IdOutlet] = $f->IdOutlet;
        }

        $outlet = count($idOutlet) === 1 ? array_values($idOutlet)[0] : null;
        $this->pemroses->PastikanTanggal($data->tanggal, $outlet);
        $idAkun ??= $this->AmbilAkunUangLaci($outlet, $total);

        $pembayaran = PembayaranHutang::query()->create([
            'Nomor' => $this->penomor->AmbilNomorTenant(JenisDokumenBernomor::PembayaranHutang, $data->tanggal),
            'IdPemasok' => $pemasok->Id,
            'IdAkun' => $idAkun,
            'IdOutlet' => $outlet,
            'Tanggal' => $data->tanggal->toDateString(),
            'Jumlah' => $total->KeString(),
            'Status' => StatusDokumenTerposting::Diposting,
            'Catatan' => $data->catatan === null || trim($data->catatan) === '' ? ($data->dariUangLaci ? 'Dibayar dari uang laci kasir' : null) : mb_substr(trim($data->catatan), 0, 500),
            'DibuatOleh' => $data->idPengguna,
            ...($berkas ?? []),
        ]);

        $baris = [];

        foreach ($data->alokasi as $uuid => $jumlah) {
            /** @var FakturPembelian $f */
            $f = $faktur->get((string) $uuid);
            PembayaranHutangAlokasi::query()->create(['IdPembayaranHutang' => $pembayaran->Id, 'IdFakturPembelian' => $f->Id, 'Jumlah' => $jumlah->KeString()]);
            $asal = $f->Status;
            $f->JumlahDibayar = Uang::Dari($f->JumlahDibayar)->Tambah($jumlah)->KeString();
            $f->SelaraskanStatus();
            $f->save();

            if ($asal !== $f->Status) {
                $this->riwayat->Catat(FakturPembelian::JENIS_DOKUMEN, $f->Id, $asal->value, $f->Status->value, $data->idPengguna);
            }

            $baris[] = DataBarisJurnal::Debit(PeranAkun::HutangUsaha, $jumlah, $f->IdOutlet, $f->Nomor);
        }

        $baris[] = PenyusunJurnalPembelian::BarisAkun($idAkun, Uang::Nol()->Kurangi($total), $outlet, "Pembayaran {$pembayaran->Nomor}");
        $jurnal = $this->postingJurnal->Jalankan(new DataJurnal(
            jenisSumber: JenisSumberJurnal::PembayaranHutang,
            idSumber: $pembayaran->Id,
            uuidSumber: $pembayaran->Uuid,
            nomorSumber: $pembayaran->Nomor,
            tanggal: $data->tanggal,
            keterangan: mb_substr("Pembayaran hutang {$pembayaran->Nomor} ke {$pemasok->Nama}", 0, 255),
            baris: array_values(array_filter($baris, fn (?DataBarisJurnal $b): bool => $b !== null)),
            idPengguna: $data->idPengguna,
        ));

        $pembayaran->IdJurnal = $jurnal->idJurnal;
        $pembayaran->save();

        if ($data->giro !== null) {
            $this->catatGiro->Jalankan(ArahGiro::Keluar, JenisSumberGiro::PembayaranHutang, $pembayaran->Id, $pembayaran->Nomor, $pemasok->Nama, $data->giro, $data->tanggal, $total, $data->idPengguna);
        }

        $this->riwayat->Catat(PembayaranHutang::JENIS_DOKUMEN, $pembayaran->Id, null, StatusDokumenTerposting::Diposting->value, $data->idPengguna);
        $this->audit->Catat('pembayaran-hutang.posting', $pembayaran, nilaiBaru: [
            'Nomor' => $pembayaran->Nomor,
            'Pemasok' => $pemasok->Nama,
            'Jumlah' => $pembayaran->Jumlah,
            'Faktur' => $faktur->map(fn (FakturPembelian $f): string => $f->Nomor)->values()->all(),
            'NomorJurnal' => $jurnal->nomor,
        ], idPengguna: $data->idPengguna);

        return $pembayaran;
    }

    /**
     * Akun penampung uang laci untuk satu outlet, dikunci supaya dua pembayaran bersamaan tidak memakai saldo yang sama.
     * Jumlah dibayar tidak boleh melebihi uang laci yang dicatat keluar di kasir outlet itu (seperti belanja stok, D-256).
     *
     * @throws PelanggaranAturanBisnis UangLaciTidakAda, UangLaciTidakCukup
     */
    private function AmbilAkunUangLaci(?int $idOutlet, Uang $total): int
    {
        $idAkun = $this->penentuAkun->CariIdAkun(PeranAkun::KliringBelanjaLaci, null);

        if ($idOutlet === null) {
            throw new PelanggaranAturanBisnis('UangLaciTidakAda', 'Bayar dari uang laci hanya untuk faktur dari satu outlet. Pisahkan pembayaran per outlet.', 'UuidAkun');
        }

        if ($idAkun === null) {
            throw new PelanggaranAturanBisnis('UangLaciTidakAda', 'Belum ada uang laci yang dicatat untuk membayar hutang. Catat dulu kas keluar "Bayar hutang pemasok dari uang laci" di kasir.', 'UuidAkun');
        }

        Akun::query()->whereKey($idAkun)->lockForUpdate()->first();
        $saldo = $this->saldoLaci->Outlet($idOutlet, kunci: true);

        if ($total->Bandingkan($saldo) > 0) {
            throw new PelanggaranAturanBisnis(
                'UangLaciTidakCukup',
                "Uang laci yang dicatat di outlet ini {$saldo->FormatRupiah()}, kurang dari total pembayaran {$total->FormatRupiah()}.",
                'UuidAkun',
            );
        }

        return $idAkun;
    }
}
