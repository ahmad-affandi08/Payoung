<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Tagihan\Layanan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Pengelola\Tagihan\Kueri\DaftarTagihanPlatform;
use App\Domain\Tenant\Enum\StatusRefundLangganan;
use App\Domain\Tenant\Enum\StatusTagihanLangganan;
use App\Domain\Tenant\Model\Tenant;
use Carbon\CarbonImmutable;

/**
 * Rekap nota kredit (nota retur) atas tagihan langganan yang di-refund (PGL-14, D-433, BR-P08.16). Refund selalu penuh,
 * jadi DPP dan PPN yang dibalik sama dengan tagihan asal. Nota merujuk nomor Faktur Pajak asal (NSFP); refund yang
 * fakturnya belum dicatat NSFP-nya dilaporkan sebagai masalah, bukan dibuatkan nomor. CSV untuk diisikan di Coretax
 * (format impor retur belum dipastikan, sama dengan rekap nota retur grosir).
 */
final class PenyusunNotaKreditLangganan
{
    /**
     * @return array{Baris: list<array<string, string>>, Masalah: list<array{Nomor: string, Alasan: string}>, TotalDpp: string, TotalPpn: string}
     */
    public function Susun(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $refund = DaftarTagihanPlatform::KueriRefund()
            ->where('Status', StatusRefundLangganan::Disetujui->value)
            ->whereBetween('DiputuskanPada', [
                CarbonImmutable::parse($dari->toDateString().' 00:00:00', PenyusunFakturPajakLangganan::ZONA)->utc(),
                CarbonImmutable::parse($sampai->toDateString().' 23:59:59', PenyusunFakturPajakLangganan::ZONA)->utc(),
            ])
            ->orderBy('DiputuskanPada')->orderBy('Id')
            ->get();
        $tagihanPerId = DaftarTagihanPlatform::KueriTagihan()->whereIn('Id', $refund->pluck('IdTagihanLangganan')->unique()->all())->get()->keyBy('Id');
        $tenant = Tenant::query()->whereIn('Id', $refund->pluck('IdTenant')->unique()->all())->get()->keyBy('Id');
        $baris = [];
        $masalah = [];
        $dpp = Uang::Nol();
        $ppn = Uang::Nol();

        foreach ($refund as $r) {
            $tagihan = $tagihanPerId->get($r->IdTagihanLangganan);

            if ($tagihan === null) {
                continue;
            }

            $pembeli = $tenant->get($r->IdTenant);

            if ($tagihan->Status !== StatusTagihanLangganan::Dikembalikan || Uang::Dari($tagihan->JumlahPpn)->BernilaiNol()) {
                continue;
            }

            if ($tagihan->NomorFakturPajak === null) {
                $masalah[] = ['Nomor' => $tagihan->Nomor, 'Alasan' => 'Nomor Faktur Pajak asal belum dicatat. Catat dulu di daftar faktur periode pembayarannya.'];

                continue;
            }

            $dpp = $dpp->Tambah(Uang::Dari($tagihan->DasarPengenaanPajak));
            $ppn = $ppn->Tambah(Uang::Dari($tagihan->JumlahPpn));
            $baris[] = [
                'Nomor tagihan' => $tagihan->Nomor,
                'Nomor Faktur Pajak asal' => $tagihan->NomorFakturPajak,
                'Tanggal pembayaran' => $tagihan->DibayarPada?->setTimezone(PenyusunFakturPajakLangganan::ZONA)->format('Y-m-d') ?? '',
                'Tanggal retur' => $r->DiputuskanPada?->setTimezone(PenyusunFakturPajakLangganan::ZONA)->format('Y-m-d') ?? '',
                'Nama pembeli' => $pembeli instanceof Tenant ? $pembeli->Nama : '',
                'NPWP pembeli' => $pembeli instanceof Tenant ? (string) $pembeli->Npwp : '',
                'Alasan' => $r->Alasan,
                'DPP' => $tagihan->DasarPengenaanPajak,
                'Tarif PPN (%)' => $tagihan->TarifPpn,
                'PPN' => $tagihan->JumlahPpn,
            ];
        }

        return ['Baris' => $baris, 'Masalah' => $masalah, 'TotalDpp' => $dpp->KeString(), 'TotalPpn' => $ppn->KeString()];
    }
}
