<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Mitra\Kueri;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Tenant\Model\KomisiMitra;
use App\Domain\Tenant\Model\Mitra;

/**
 * PGL-23: isi portal mitra. Memakai rincian konsol, tetapi hanya bagian yang boleh dilihat mitra sendiri: tanpa email,
 * rekening, NPWP, catatan internal Payoung, dan tanpa data tenant selain nama & status langganan (BR-P12.3).
 */
final class PortalMitra
{
    public function __construct(private readonly DaftarMitra $rincian) {}

    /** @return array<string, mixed> */
    public function Susun(Mitra $mitra): array
    {
        $r = $this->rincian->AmbilRincian($mitra);
        $total = KomisiMitra::query()->where('IdMitra', $mitra->Id)->selectRaw('Status, SUM(Jumlah) AS Total')->groupBy('Status')->pluck('Total', 'Status');
        $tautan = (string) $r['TautanPendaftaran'];
        $tenant = array_values(array_filter($r['Tenant'], is_array(...)));

        return [
            'Nama' => $r['Nama'],
            'Kode' => $r['Kode'],
            'LabelJenis' => $r['LabelJenis'],
            'PersenKomisi' => $r['PersenKomisi'],
            'KomisiBerulang' => $r['KomisiBerulang'],
            'TautanPendaftaran' => $tautan,
            'Ringkasan' => [
                'JumlahTenant' => count($tenant),
                'TenantBerbayar' => count(array_filter($tenant, fn (array $t): bool => $t['Berbayar'] === true)),
                'KomisiTertunda' => Uang::Dari((string) ($total['Tertunda'] ?? '0'))->KeString(),
                'KomisiDibayar' => Uang::Dari((string) ($total['Dibayar'] ?? '0'))->KeString(),
            ],
            'Tenant' => $tenant,
            'Komisi' => array_map(fn (array $k): array => [
                'NomorTagihan' => $k['NomorTagihan'], 'NamaTenant' => $k['NamaTenant'], 'DasarKomisi' => $k['DasarKomisi'],
                'PersenKomisi' => $k['PersenKomisi'], 'Jumlah' => $k['Jumlah'], 'Status' => $k['Status'], 'DibuatPada' => $k['DibuatPada'],
            ], $r['Komisi']),
            'Pencairan' => array_map(fn (array $p): array => [
                'Periode' => $p['Periode'], 'Total' => $p['Total'], 'PotonganPajak' => $p['PotonganPajak'],
                'JumlahBersih' => $p['JumlahBersih'], 'DibayarPada' => $p['DibayarPada'],
            ], $r['Pencairan']),
            'Materi' => [
                ['Judul' => 'Pesan ajakan', 'Teks' => "Halo! Saya pakai Payoung untuk kasir dan stok usaha saya. Coba gratis lewat tautan ini: {$tautan}"],
                ['Judul' => 'Keterangan singkat', 'Teks' => "Payoung adalah aplikasi kasir dan stok untuk kafe, toko, salon, laundry, apotek, dan bengkel. Daftar di {$tautan}"],
            ],
        ];
    }
}
