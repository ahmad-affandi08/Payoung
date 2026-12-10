<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Pembelian;

use App\Domain\Akuntansi\Kueri\DaftarAkunPilihan;
use App\Domain\Bersama\Dokumen\Enum\StatusDokumenTerposting;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Pembelian\Aksi\BatalkanNotaDebitPembelian;
use App\Domain\Pembelian\Aksi\SimpanNotaDebitPembelian;
use App\Domain\Pembelian\Data\DataNotaDebitPembelian;
use App\Domain\Pembelian\Enum\JenisNotaDebit;
use App\Domain\Pembelian\Enum\StatusFakturPembelian;
use App\Domain\Pembelian\Kueri\DaftarNotaDebit;
use App\Domain\Pembelian\Kueri\DokumenHuluPembelian;
use App\Domain\Pembelian\Model\FakturPembelian;
use App\Domain\Pembelian\Model\NotaDebitPembelian;
use App\Http\Permintaan\Kelola\Pembelian\AlasanPembelianPermintaan;
use App\Http\Permintaan\Kelola\Pembelian\SimpanNotaDebitPembelianPermintaan;
use App\Http\Respons\HalamanPilihDokumen;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Nota debit pembelian (v6.07, F-04 BR-04.10, `/kelola/pembelian/nota-debit`, izin `pembelian.kelola`): daftar, formulir
 * dari satu faktur (`?faktur=`), rincian, dan pembatalan. Nota di atas batas persetujuan pembelian butuh izin
 * `pembelian.po.setujui`.
 */
final class NotaDebitKontroler extends DasarPembelianKontroler
{
    public function Daftar(Request $permintaan, DaftarNotaDebit $daftar): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarNotaDebit::KOLOM_URUT, DaftarNotaDebit::URUT_BAWAAN, DaftarNotaDebit::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Pembelian/NotaDebit/Daftar', 'Nota', fn (): array => $daftar->Ambil($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiJenis' => self::Opsi(JenisNotaDebit::class),
            'OpsiStatus' => self::Opsi(StatusDokumenTerposting::class),
            'Izin' => $this->AmbilIzinPembelian(),
        ]);
    }

    /** D-396: ekspor daftar nota debit pembelian sesuai filter & cari yang aktif (maks. batas ekspor laporan). */
    public function Ekspor(Request $permintaan, DaftarNotaDebit $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarNotaDebit::KOLOM_URUT, DaftarNotaDebit::URUT_BAWAAN, DaftarNotaDebit::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->Ambil($t, $this->IdOutletBoleh()),
            'Daftar Nota Debit Pembelian',
            'nota-debit-pembelian',
            [
                new KolomLaporan('Nomor nota', JenisKolom::Teks, 24), new KolomLaporan('Tanggal', JenisKolom::Tanggal), new KolomLaporan('Jenis', JenisKolom::Teks, 24),
                new KolomLaporan('Nomor nota pemasok', JenisKolom::Teks, 24), new KolomLaporan('Pemasok', JenisKolom::Teks, 28), new KolomLaporan('Faktur', JenisKolom::Teks, 24),
                new KolomLaporan('Total', JenisKolom::Uang, jumlahkan: true), new KolomLaporan('Uang kembali', JenisKolom::Uang, jumlahkan: true), new KolomLaporan('Status', JenisKolom::Teks, 14),
            ],
            fn (array $b): array => [$b['Nomor'], $b['Tanggal'], $b['LabelJenis'], $b['NomorNotaPemasok'] ?? '', $b['NamaPemasok'] ?? '', $b['NomorFaktur'] ?? '', $b['Total'], $b['NilaiRefund'], $b['Status'] === 'Diposting' ? 'Tercatat' : 'Dibatalkan'],
        );
    }

    public function Buat(Request $permintaan, DaftarNotaDebit $daftar, DaftarAkunPilihan $akun, DokumenHuluPembelian $hulu): Response|RedirectResponse
    {
        $uuid = $permintaan->string('faktur')->toString();

        // D-287: dibuka dari menu tanpa faktur asal, pilih dari faktur pemasok yang belum dibatalkan.
        if ($uuid === '') {
            return HalamanPilihDokumen::Kirim([
                'Judul' => 'Nota debit pembelian',
                'Petunjuk' => 'Pilih faktur pemasok yang akan dikurangi karena selisih harga atau klaim tanpa barang kembali.',
                'JudulDaftar' => 'Faktur pembelian',
                'LabelCari' => 'Cari faktur',
                'LabelAksi' => 'Buat nota debit',
                'Kosong' => 'Belum ada faktur pembelian yang bisa dibuatkan nota debit.',
            ], $hulu->FakturUntukNotaDebit($this->IdOutletBoleh()), 'kelola.pembelian.nota-debit.buat', 'faktur');
        }

        /** @var FakturPembelian $faktur */
        $faktur = $this->CariDokumen(FakturPembelian::class, strtoupper($uuid));

        if ($faktur->Status === StatusFakturPembelian::Dibatalkan) {
            return to_route('kelola.pembelian.faktur.detail', ['faktur' => $faktur->Uuid])->withErrors(['Umum' => "{$faktur->Nomor} sudah dibatalkan, jadi tidak bisa dibuatkan nota debit."]);
        }

        return Inertia::render('Kelola/Pembelian/NotaDebit/Buat', $daftar->Isian($faktur) + [
            'OpsiJenis' => self::Opsi(JenisNotaDebit::class),
            'OpsiAkun' => array_map(fn (array $a): array => ['Uuid' => $a['Uuid'], 'Kode' => $a['Kode'], 'Nama' => $a['Nama']], $akun->AmbilKasBank()),
            'HariIni' => $this->HariIni(),
            'BolehMelebihiBatas' => $this->CekIzin(IzinTenant::PembelianPoSetujui),
        ]);
    }

    public function Simpan(SimpanNotaDebitPembelianPermintaan $permintaan, SimpanNotaDebitPembelian $simpan): RedirectResponse
    {
        /** @var FakturPembelian $faktur */
        $faktur = $this->CariDokumen(FakturPembelian::class, $permintaan->AmbilUuidFaktur());

        $nota = $simpan->Jalankan(new DataNotaDebitPembelian(
            idFakturPembelian: $faktur->Id,
            jenis: $permintaan->AmbilJenis(),
            tanggal: $permintaan->AmbilTanggal(),
            nilaiKlaim: Uang::Dari($permintaan->AmbilNilaiKlaim()),
            idFakturPembelianDetail: $permintaan->AmbilIdBaris(),
            alasan: $permintaan->AmbilAlasan(),
            nomorNotaPemasok: $permintaan->AmbilNomorNotaPemasok(),
            uuidAkunRefund: $permintaan->AmbilUuidAkunRefund(),
            bolehMelebihiBatas: $this->CekIzin(IzinTenant::PembelianPoSetujui),
            idPengguna: $this->Pelaku()->Id,
        ));

        return to_route('kelola.pembelian.nota-debit.detail', ['nota' => $nota->Uuid])->with('Kilat', "{$nota->Nomor} dicatat: hutang faktur berkurang ".Uang::Dari($nota->PotongHutang)->FormatRupiah().(Uang::Dari($nota->NilaiRefund)->BernilaiNol() ? '.' : ', pengembalian uang '.Uang::Dari($nota->NilaiRefund)->FormatRupiah().'.'));
    }

    public function Detail(string $nota, DaftarNotaDebit $daftar): Response
    {
        /** @var NotaDebitPembelian $n */
        $n = $this->CariDokumen(NotaDebitPembelian::class, strtoupper($nota));
        $izin = $this->AmbilIzinPembelian();

        return Inertia::render('Kelola/Pembelian/NotaDebit/Detail', $daftar->Detail($n) + [
            'Izin' => $izin,
            'Tindakan' => ['Batalkan' => $izin['Kelola'] && $n->Status === StatusDokumenTerposting::Diposting],
        ]);
    }

    public function Batalkan(AlasanPembelianPermintaan $permintaan, string $nota, BatalkanNotaDebitPembelian $batalkan): RedirectResponse
    {
        /** @var NotaDebitPembelian $n */
        $n = $batalkan->Jalankan($this->CariDokumen(NotaDebitPembelian::class, strtoupper($nota)), $permintaan->AmbilAlasan(), $this->Pelaku()->Id);

        return to_route('kelola.pembelian.nota-debit.detail', ['nota' => $n->Uuid])->with('Kilat', "{$n->Nomor} dibatalkan. Hutang faktur, nilai stok, dan jurnalnya dikembalikan.");
    }
}
