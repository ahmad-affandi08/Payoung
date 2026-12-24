<?php

declare(strict_types=1);

namespace App\Domain\Akuntansi\Layanan;

use App\Domain\Akuntansi\Model\JurnalDetail;
use App\Domain\Akuntansi\Model\MutasiBank;
use App\Domain\Bersama\Nilai\Uang;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kandidat baris jurnal untuk satu mutasi rekening koran (FIN-09): akun yang sama, sisi yang sesuai (uang masuk
 * rekening = debit akun bank, uang keluar = kredit), nominal sama persis, tanggal dalam ±[TOLERANSI_HARI] hari, dan
 * belum dicocokkan dengan mutasi lain. Urut dari tanggal terdekat.
 */
final class PencariKandidatMutasi
{
    public const TOLERANSI_HARI = 5;

    /**
     * @return Collection<int, JurnalDetail>
     */
    public function Cari(MutasiBank $mutasi, int $batas = 10): Collection
    {
        [$sisi, $jumlah] = self::SisiDanNominal($mutasi);
        $tanggal = CarbonImmutable::parse($mutasi->Tanggal->toDateString());

        return JurnalDetail::query()
            ->where('IdAkun', $mutasi->IdAkun)
            ->where($sisi, $jumlah)
            ->whereBetween('Tanggal', [$tanggal->subDays(self::TOLERANSI_HARI)->toDateString(), $tanggal->addDays(self::TOLERANSI_HARI)->toDateString()])
            ->whereNotIn('Id', MutasiBank::query()->whereNotNull('IdJurnalDetail')->select('IdJurnalDetail'))
            ->with('Jurnal:Id,Uuid,Nomor,Keterangan,Tanggal')
            ->orderByRaw('ABS(DATEDIFF(`Tanggal`, ?))', [$tanggal->toDateString()])
            ->orderBy('Id')
            ->limit($batas)
            ->get();
    }

    /**
     * Mutasi yang punya **tepat satu** kandidat menurut aturan `Cari`, dihitung sekaligus: satu kueri per potongan, bukan
     * satu per mutasi, karena satu impor bisa berisi ribuan baris. Semua mutasi harus dari akun `$idAkun`.
     *
     * @param  Collection<int, MutasiBank>  $daftar  urut tanggal, supaya rentang tanggal tiap potongan sempit
     * @return array<int, int> IdMutasiBank → IdJurnalDetail
     */
    public function CariTunggal(int $idAkun, Collection $daftar): array
    {
        $hasil = [];

        foreach ($daftar->chunk(500) as $potongan) {
            $nominal = ['Debit' => [], 'Kredit' => []];
            $tanggal = fn (MutasiBank $m): string => $m->Tanggal->toDateString();

            foreach ($potongan as $mutasi) {
                [$sisi, $jumlah] = self::SisiDanNominal($mutasi);
                $nominal[$sisi][] = $jumlah;
            }

            $baris = [];
            $kandidat = JurnalDetail::query()
                ->where('IdAkun', $idAkun)
                ->where(fn (Builder $k): Builder => $k->whereIn('Debit', array_unique($nominal['Debit']))->orWhereIn('Kredit', array_unique($nominal['Kredit'])))
                ->whereBetween('Tanggal', [
                    CarbonImmutable::parse($potongan->min($tanggal))->subDays(self::TOLERANSI_HARI)->toDateString(),
                    CarbonImmutable::parse($potongan->max($tanggal))->addDays(self::TOLERANSI_HARI)->toDateString(),
                ])
                ->whereNotIn('Id', MutasiBank::query()->whereNotNull('IdJurnalDetail')->select('IdJurnalDetail'))
                ->toBase()
                ->get(['Id', 'Tanggal', 'Debit', 'Kredit']);

            foreach ($kandidat as $d) {
                foreach (['Debit', 'Kredit'] as $sisi) {
                    $baris[$sisi.'|'.Uang::Dari((string) $d->{$sisi})->KeString()][] = [(int) $d->Id, substr((string) $d->Tanggal, 0, 10)];
                }
            }

            foreach ($potongan as $mutasi) {
                [$sisi, $jumlah] = self::SisiDanNominal($mutasi);
                $hari = CarbonImmutable::parse($mutasi->Tanggal->toDateString());
                $dari = $hari->subDays(self::TOLERANSI_HARI)->toDateString();
                $sampai = $hari->addDays(self::TOLERANSI_HARI)->toDateString();
                $cocok = array_values(array_filter($baris[$sisi.'|'.$jumlah] ?? [], fn (array $b): bool => $b[1] >= $dari && $b[1] <= $sampai));

                if (count($cocok) === 1) {
                    $hasil[$mutasi->Id] = $cocok[0][0];
                }
            }
        }

        return $hasil;
    }

    /**
     * Uang masuk rekening dicari di sisi debit akun bank, uang keluar di sisi kredit.
     *
     * @return array{0: 'Debit'|'Kredit', 1: string}
     */
    private static function SisiDanNominal(MutasiBank $mutasi): array
    {
        $masuk = Uang::Dari($mutasi->Masuk);

        return $masuk->BernilaiNol() ? ['Kredit', Uang::Dari($mutasi->Keluar)->KeString()] : ['Debit', $masuk->KeString()];
    }
}
