<?php

declare(strict_types=1);

namespace App\Domain\Akuntansi\Kueri;

use App\Domain\Akuntansi\Data\SaringLaporanKeuangan;
use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Akuntansi\Enum\SaldoNormal;
use App\Domain\Akuntansi\Enum\TipeAkun;
use App\Domain\Akuntansi\Model\Akun;
use App\Domain\Akuntansi\Model\JurnalDetail;
use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;

/**
 * Rincian satu angka di laporan keuangan (laba rugi, neraca, arus kas) untuk pemilik usaha: transaksi apa saja yang
 * membentuk angka itu, bukan debit dan kredit. Tiap baris punya satu `Jumlah` bertanda: untuk akun, positif berarti
 * searah saldo normal akun (pendapatan bertambah, biaya bertambah, aset bertambah); untuk arus kas, positif berarti uang
 * masuk dan negatif uang keluar. Dibatasi {@see self::BATAS} baris pertama (urut tanggal), total dan jumlah tetap dari semua baris.
 *
 * @phpstan-type BarisRincian array{Tanggal: string, Keterangan: string, LabelSumber: string, NomorSumber: string|null, TautanSumber: string|null, UuidJurnal: string, Jumlah: string}
 * @phpstan-type HasilRincian array{Total: string, Jumlah: int, Terpotong: bool, Baris: list<BarisRincian>}
 */
final class RincianLaporan
{
    /** Paling banyak baris yang dikirim ke layar. Selebihnya dibuka lewat buku besar. */
    public const BATAS = 100;

    public function __construct(private readonly BukuBesar $bukuBesar) {}

    /**
     * Mutasi satu akun dalam rentang laporan, urut tanggal naik. Akun laba rugi tanpa jurnal penutup tahun, supaya totalnya
     * sama dengan angka di laporan laba rugi (jurnal penutup menolkan akun itu). Akun neraca tetap memuatnya.
     *
     * @return HasilRincian
     */
    public function Akun(Akun $akun, SaringLaporanKeuangan $saring): array
    {
        $tabel = DataPermintaanTabel::Dari(['perHalaman' => self::BATAS], [], '');
        $labaRugi = in_array($akun->Jenis, [TipeAkun::Pendapatan, TipeAkun::Hpp, TipeAkun::Beban], true);
        $hasil = $this->bukuBesar->AmbilTabel($akun, $saring, $tabel, tanpaTutupTahun: $labaRugi);
        $searah = $akun->SaldoNormal === SaldoNormal::Debit;
        $baris = [];

        foreach ($hasil['Data'] as $b) {
            $debit = Uang::Dari((string) $b['Debit']);
            $kredit = Uang::Dari((string) $b['Kredit']);
            $baris[] = [
                'Tanggal' => (string) $b['Tanggal'],
                'Keterangan' => (string) ($b['Memo'] ?? $b['Keterangan']),
                'LabelSumber' => (string) $b['LabelSumber'],
                'NomorSumber' => $b['NomorSumber'] === null ? null : (string) $b['NomorSumber'],
                'TautanSumber' => $b['TautanSumber'] === null ? null : (string) $b['TautanSumber'],
                'UuidJurnal' => (string) $b['UuidJurnal'],
                'Jumlah' => ($searah ? $debit->Kurangi($kredit) : $kredit->Kurangi($debit))->KeString(),
            ];
        }

        $searahTotal = $searah
            ? Uang::Dari($hasil['Ringkasan']['TotalDebit'])->Kurangi(Uang::Dari($hasil['Ringkasan']['TotalKredit']))
            : Uang::Dari($hasil['Ringkasan']['TotalKredit'])->Kurangi(Uang::Dari($hasil['Ringkasan']['TotalDebit']));
        $jumlah = $hasil['Meta']['Total'];

        return ['Total' => $searahTotal->KeString(), 'Jumlah' => $jumlah, 'Terpotong' => $jumlah > count($baris), 'Baris' => $baris];
    }

    /**
     * Jurnal yang membentuk satu baris arus kas: `Akun|{uuid}` (kas & bank dengan satu akun lawan) atau `Sumber|{jenis}`
     * (jurnal dokumen, atau jurnal kas & bank yang lawannya banyak). Jumlah = perubahan kas bersih jurnal itu.
     *
     * @return HasilRincian|null null bila id baris bukan baris yang bisa dirinci
     */
    public function ArusKas(string $idBaris, SaringLaporanKeuangan $saring): ?array
    {
        [$tipe, $nilai] = array_pad(explode('|', $idBaris, 2), 2, '');
        $idKas = array_values(Akun::query()->where('KasBank', true)->pluck('Id')->map(fn ($id): int => (int) $id)->all());

        if ($idKas === [] || ! in_array($tipe, ['Akun', 'Sumber'], true) || $nilai === '') {
            return null;
        }

        $perAkun = array_map(fn (JenisSumberJurnal $j): string => $j->value, ArusKas::SUMBER_PER_AKUN);
        $akunLawan = $tipe === 'Akun' ? Akun::query()->where('Uuid', $nilai)->first() : null;

        if ($tipe === 'Akun' && $akunLawan === null) {
            return null;
        }

        $kueri = JurnalDetail::query()
            ->join('Jurnal', fn ($j) => $j->on('Jurnal.Id', '=', 'JurnalDetail.IdJurnal')->on('Jurnal.IdTenant', '=', 'JurnalDetail.IdTenant'))
            ->whereIn('JurnalDetail.IdAkun', $idKas)
            ->whereBetween('JurnalDetail.Tanggal', [$saring->dari, $saring->sampai]);
        $saring->TerapkanOutlet($kueri, 'JurnalDetail.IdOutlet');

        if ($akunLawan !== null) {
            $kueri->whereIn('Jurnal.JenisSumber', $perAkun)
                ->whereExists(fn ($d) => $d->selectRaw('1')->from('JurnalDetail as D')->whereColumn('D.IdJurnal', 'JurnalDetail.IdJurnal')->where('D.IdAkun', $akunLawan->Id));
        } else {
            $kueri->where('Jurnal.JenisSumber', $nilai);
        }

        $perJurnal = $kueri
            ->groupBy('JurnalDetail.IdJurnal', 'JurnalDetail.Tanggal', 'Jurnal.Uuid', 'Jurnal.Keterangan', 'Jurnal.JenisSumber', 'Jurnal.UuidSumber', 'Jurnal.NomorSumber')
            ->havingRaw('SUM(`JurnalDetail`.`Debit` - `JurnalDetail`.`Kredit`) <> 0')
            ->orderBy('JurnalDetail.Tanggal')
            ->orderBy('JurnalDetail.IdJurnal')
            ->selectRaw('`JurnalDetail`.`IdJurnal`, `JurnalDetail`.`Tanggal`, `Jurnal`.`Uuid` AS `UuidJurnal`, `Jurnal`.`Keterangan`, `Jurnal`.`JenisSumber`, `Jurnal`.`UuidSumber`, `Jurnal`.`NomorSumber`, CAST(SUM(`JurnalDetail`.`Debit` - `JurnalDetail`.`Kredit`) AS DECIMAL(20,2)) AS `Nilai`')
            ->toBase()
            ->get();
        $lawan = $this->AkunLawanPerJurnal(array_values(array_map(fn (object $j): int => (int) $j->IdJurnal, $perJurnal->all())), $idKas);
        $total = Uang::Nol();
        $semua = [];

        foreach ($perJurnal as $j) {
            $dikenal = $lawan[$j->IdJurnal] ?? [];
            $tunggal = in_array((string) $j->JenisSumber, $perAkun, true) && count($dikenal) === 1;

            // Sumber per akun yang punya satu akun lawan sudah dihitung di barisnya sendiri, bukan di baris sumber.
            if ($akunLawan !== null ? ! ($tunggal && $dikenal[0] === $akunLawan->Id) : $tunggal) {
                continue;
            }

            $nilaiJurnal = Uang::Dari((string) $j->Nilai);
            $total = $total->Tambah($nilaiJurnal);
            $jenis = JenisSumberJurnal::tryFrom((string) $j->JenisSumber);
            $semua[] = [
                'Tanggal' => substr((string) $j->Tanggal, 0, 10),
                'Keterangan' => (string) $j->Keterangan,
                'LabelSumber' => $jenis?->AmbilLabel() ?? (string) $j->JenisSumber,
                'NomorSumber' => $j->NomorSumber === null ? null : (string) $j->NomorSumber,
                'TautanSumber' => $jenis?->BuatTautan($j->UuidSumber === null ? null : (string) $j->UuidSumber),
                'UuidJurnal' => (string) $j->UuidJurnal,
                'Jumlah' => $nilaiJurnal->KeString(),
            ];
        }

        return ['Total' => $total->KeString(), 'Jumlah' => count($semua), 'Terpotong' => count($semua) > self::BATAS, 'Baris' => array_slice($semua, 0, self::BATAS)];
    }

    /**
     * Id akun non-kas yang ada di tiap jurnal.
     *
     * @param  list<int>  $idJurnal
     * @param  list<int>  $idKas
     * @return array<int, list<int>>
     */
    private function AkunLawanPerJurnal(array $idJurnal, array $idKas): array
    {
        if ($idJurnal === []) {
            return [];
        }

        $hasil = [];

        foreach (JurnalDetail::query()->whereIn('IdJurnal', $idJurnal)->whereNotIn('IdAkun', $idKas)->toBase()->get(['IdJurnal', 'IdAkun']) as $d) {
            $hasil[(int) $d->IdJurnal][(int) $d->IdAkun] = (int) $d->IdAkun;
        }

        return array_map(fn (array $a): array => array_values($a), $hasil);
    }
}
