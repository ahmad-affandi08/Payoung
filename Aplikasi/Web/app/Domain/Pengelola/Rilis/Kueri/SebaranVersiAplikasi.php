<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Rilis\Kueri;

use App\Domain\Organisasi\Model\Perangkat;
use App\Domain\Pengelola\Tenant\Layanan\KonteksPengelola;
use App\Domain\Tenant\Enum\AplikasiRilis;
use App\Domain\Tenant\Enum\KanalRilis;
use App\Domain\Tenant\Enum\StatusRilis;
use App\Domain\Tenant\Model\RilisAplikasi;
use Illuminate\Support\Facades\DB;

/**
 * P-10 (D-426): sebaran versi aplikasi Kasir di perangkat aktif, per platform. Menjawab "setelah rilis, berapa perangkat
 * yang sudah memperbarui", dan tenant mana yang masih di versi lama. Angka build (`+61`) dibuang supaya `1.0.47+61` dan
 * `1.0.47` dihitung satu versi. Versi terbaru = tertinggi di antara rilis `Aktif` kanal Stabil; versi minimal = tertinggi
 * di antara `VersiMinimum` yang sudah berlaku (aturan yang sama dengan `VersiAplikasiPerangkat`). Aplikasi Owner tidak
 * punya baris perangkat, jadi tidak ikut. Dibaca lintas tenant lewat `KonteksPengelola` (satu baris audit per pembukaan).
 */
final class SebaranVersiAplikasi
{
    public const BATAS_TENANT_LAMA = 20;

    private const HARI_AKTIF = 7;

    public function __construct(private readonly KonteksPengelola $konteks) {}

    /**
     * @return list<array{Platform: string, VersiTerbaru: string|null, VersiMinimal: string|null, TotalPerangkat: int, PerangkatLama: int, Baris: list<array{Versi: string|null, Jumlah: int, JumlahTenant: int, JumlahAktif: int, Persen: int, Status: string}>, TenantLama: list<array{NamaTenant: string, PerangkatLama: int, PerangkatTotal: int, VersiTerendah: string|null}>}>
     */
    public function Ambil(): array
    {
        return $this->konteks->JalankanLintasTenant('P-10: sebaran versi aplikasi kasir', function (KonteksPengelola $k): array {
            $batasAktif = now()->subDays(self::HARI_AKTIF)->format('Y-m-d H:i:s');
            $versi = DB::raw("SUBSTRING_INDEX(`VersiAplikasi`, '+', 1)");
            $baris = $k->KueriLintas(Perangkat::class)
                ->whereNull('DicabutPada')
                ->whereNotNull('DiaktifkanPada')
                ->whereNotNull('Platform')
                ->groupBy('Platform')
                ->groupBy($versi)
                ->toBase()
                ->get([
                    'Platform',
                    DB::raw("SUBSTRING_INDEX(`VersiAplikasi`, '+', 1) AS Versi"),
                    DB::raw('COUNT(*) AS Jumlah'),
                    DB::raw('COUNT(DISTINCT `IdTenant`) AS JumlahTenant'),
                    DB::raw("SUM(CASE WHEN `TerakhirAktifPada` >= '{$batasAktif}' THEN 1 ELSE 0 END) AS JumlahAktif"),
                ]);
            $hasil = [];

            foreach ($baris->groupBy('Platform') as $platform => $barisPlatform) {
                $platform = (string) $platform;
                [$terbaru, $minimal] = $this->TentukanAcuan($platform);
                $total = (int) $barisPlatform->sum('Jumlah');
                $tersusun = $barisPlatform->all();
                usort($tersusun, fn (object $a, object $b): int => $this->BandingkanNullable($b->Versi, $a->Versi));
                $tabel = [];
                $lama = [];

                foreach ($tersusun as $b) {
                    $versiBaris = $b->Versi === null || $b->Versi === '' ? null : (string) $b->Versi;
                    $status = $this->TentukanStatus($versiBaris, $terbaru, $minimal);

                    if ($status === 'Lama' || $status === 'DiBawahMinimum') {
                        $lama[] = $versiBaris;
                    }

                    $tabel[] = [
                        'Versi' => $versiBaris,
                        'Jumlah' => (int) $b->Jumlah,
                        'JumlahTenant' => (int) $b->JumlahTenant,
                        'JumlahAktif' => (int) $b->JumlahAktif,
                        'Persen' => $total === 0 ? 0 : intdiv((int) $b->Jumlah * 100 + intdiv($total, 2), $total),
                        'Status' => $status,
                    ];
                }

                $hasil[] = [
                    'Platform' => $platform,
                    'VersiTerbaru' => $terbaru,
                    'VersiMinimal' => $minimal,
                    'TotalPerangkat' => $total,
                    'PerangkatLama' => (int) array_sum(array_map(fn (array $t): int => in_array($t['Versi'], $lama, true) ? $t['Jumlah'] : 0, $tabel)),
                    'Baris' => $tabel,
                    'TenantLama' => $this->AmbilTenantLama($k, $platform, $lama),
                ];
            }

            usort($hasil, fn (array $a, array $b): int => strcmp($a['Platform'], $b['Platform']));

            return $hasil;
        });
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function TentukanAcuan(string $platform): array
    {
        $rilis = RilisAplikasi::query()
            ->where('Aplikasi', AplikasiRilis::Pos->value)
            ->where('Platform', $platform)
            ->where('Status', '!=', StatusRilis::Draf->value)
            ->get();
        $terbaru = null;
        $minimal = null;

        foreach ($rilis as $r) {
            if ($r->Status === StatusRilis::Aktif && $r->Kanal === KanalRilis::Stabil
                && ($terbaru === null || RilisAplikasi::BandingkanVersi($r->Versi, $terbaru) > 0)) {
                $terbaru = $r->Versi;
            }

            if ($r->VersiMinimum !== null && $r->VersiMinimumBerlakuPada !== null && $r->VersiMinimumBerlakuPada->lte(now())
                && ($minimal === null || RilisAplikasi::BandingkanVersi($r->VersiMinimum, $minimal) > 0)) {
                $minimal = $r->VersiMinimum;
            }
        }

        return [$terbaru, $minimal];
    }

    private function TentukanStatus(?string $versi, ?string $terbaru, ?string $minimal): string
    {
        return match (true) {
            $versi === null => 'BelumMelapor',
            $minimal !== null && RilisAplikasi::BandingkanVersi($versi, $minimal) < 0 => 'DiBawahMinimum',
            $terbaru === null || RilisAplikasi::BandingkanVersi($versi, $terbaru) >= 0 => 'Terbaru',
            default => 'Lama',
        };
    }

    private function BandingkanNullable(?string $a, ?string $b): int
    {
        return match (true) {
            $a === null && $b === null => 0,
            $a === null => -1,
            $b === null => 1,
            default => RilisAplikasi::BandingkanVersi($a, $b),
        };
    }

    /**
     * Tenant dengan perangkat terbanyak di versi lama (tanpa versi yang belum melapor).
     *
     * @param  list<string|null>  $versiLama
     * @return list<array{NamaTenant: string, PerangkatLama: int, PerangkatTotal: int, VersiTerendah: string|null}>
     */
    private function AmbilTenantLama(KonteksPengelola $k, string $platform, array $versiLama): array
    {
        $versiLama = array_values(array_filter($versiLama, fn (?string $v): bool => $v !== null));

        if ($versiLama === []) {
            return [];
        }

        $marka = implode(',', array_fill(0, count($versiLama), '?'));
        $baris = $k->KueriLintas(Perangkat::class)
            ->whereNull('DicabutPada')
            ->whereNotNull('DiaktifkanPada')
            ->where('Platform', $platform)
            ->whereRaw("SUBSTRING_INDEX(`VersiAplikasi`, '+', 1) IN ({$marka})", $versiLama)
            ->groupBy('IdTenant')
            ->orderByRaw('COUNT(*) DESC')
            ->orderBy('IdTenant')
            ->limit(self::BATAS_TENANT_LAMA)
            ->toBase()
            ->get(['IdTenant', DB::raw('COUNT(*) AS PerangkatLama')]);

        if ($baris->isEmpty()) {
            return [];
        }

        $idTenant = $baris->pluck('IdTenant')->all();
        $nama = DB::table('Tenant')->whereIn('Id', $idTenant)->pluck('Nama', 'Id');
        $total = [];
        $terendah = [];

        foreach (DB::table('Perangkat')
            ->whereIn('IdTenant', $idTenant)
            ->where('Platform', $platform)
            ->whereNull('DicabutPada')
            ->whereNotNull('DiaktifkanPada')
            ->get(['IdTenant', 'VersiAplikasi']) as $p) {
            $total[$p->IdTenant] = ($total[$p->IdTenant] ?? 0) + 1;
            $bersih = $p->VersiAplikasi === null ? null : explode('+', (string) $p->VersiAplikasi)[0];

            if ($bersih !== null && in_array($bersih, $versiLama, true)
                && (! isset($terendah[$p->IdTenant]) || RilisAplikasi::BandingkanVersi($bersih, $terendah[$p->IdTenant]) < 0)) {
                $terendah[$p->IdTenant] = $bersih;
            }
        }

        return array_values($baris->map(fn (object $b): array => [
            'NamaTenant' => (string) ($nama[$b->IdTenant] ?? '-'),
            'PerangkatLama' => (int) $b->PerangkatLama,
            'PerangkatTotal' => (int) ($total[$b->IdTenant] ?? $b->PerangkatLama),
            'VersiTerendah' => $terendah[$b->IdTenant] ?? null,
        ])->all());
    }
}
