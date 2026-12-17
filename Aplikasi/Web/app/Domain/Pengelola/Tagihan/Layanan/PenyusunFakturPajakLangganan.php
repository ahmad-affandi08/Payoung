<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Tagihan\Layanan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Organisasi\Model\Outlet;
use App\Domain\Pengelola\Tagihan\Kueri\DaftarTagihanPlatform;
use App\Domain\Pengelola\Tenant\Layanan\KonteksPengelola;
use App\Domain\Penjualan\Data\DataBarisFakturPajak;
use App\Domain\Penjualan\Data\DataFakturPajak;
use App\Domain\Penjualan\Data\HasilFakturPajakCoretax;
use App\Domain\Penjualan\Layanan\PenyusunFakturPajakCoretax;
use App\Domain\Tenant\Enum\StatusTagihanLangganan;
use App\Domain\Tenant\Layanan\PengaturanPenagihanPlatform;
use App\Domain\Tenant\Model\TagihanLangganan;
use App\Domain\Tenant\Model\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Menyusun Faktur Pajak Keluaran Coretax atas tagihan langganan yang sudah dibayar (PGL-14, D-433, P-08 langkah 6).
 *
 * Penjual = Payoung (identitas pajak dari konsol, harus PKP). Pembeli = tenant ber-NPWP; tenant tanpa NPWP sah dilewati
 * dan dijelaskan, jangan sampai satu tenant menahan seluruh berkas. Tanggal faktur = tanggal pembayaran diterima (WIB).
 * Tagihan yang kemudian di-refund tetap masuk: fakturnya sudah terjadi dan dibalik dengan nota kredit
 * (`PenyusunNotaKreditLangganan`). **Angka tidak dihitung ulang**: DPP, DPP nilai lain, dan PPN dibaca dari tagihan, jadi
 * identik dengan yang ditagihkan (CLAUDE.md #12). Hanya pengali DPP 11/12 yang didukung (kode transaksi 04), sama dengan
 * ekspor faktur grosir. Kode jasa & satuan Coretax dari `config/tagihan.php`; belum divalidasi ke aplikasi resmi.
 */
final class PenyusunFakturPajakLangganan
{
    public const ZONA = 'Asia/Jakarta';

    public function __construct(
        private readonly PengaturanPenagihanPlatform $pengaturan,
        private readonly KonteksPengelola $konteks,
    ) {}

    /**
     * @return list<string> masalah yang menghentikan seluruh ekspor
     */
    public function MasalahPenjual(): array
    {
        $masalah = [];
        $identitas = $this->pengaturan->IdentitasPajak();

        if (! $this->pengaturan->PlatformPkp()) {
            $masalah[] = 'Payoung belum ditandai PKP, jadi tidak ada PPN yang ditagihkan dan tidak ada Faktur Pajak.';
        }

        if (PenyusunFakturPajakCoretax::NormalisasiNpwp($identitas['Npwp']) === null) {
            $masalah[] = 'NPWP Payoung belum diisi atau tidak sah (15 atau 16 digit). Isi identitas pajak penjual di bawah.';
        }

        if ($identitas['Nama'] === '' || $identitas['Alamat'] === '') {
            $masalah[] = 'Nama dan alamat penjual belum diisi. Isi identitas pajak penjual di bawah.';
        }

        return $masalah;
    }

    public function Susun(CarbonImmutable $dari, CarbonImmutable $sampai): HasilFakturPajakCoretax
    {
        $tinPenjual = PenyusunFakturPajakCoretax::NormalisasiNpwp($this->pengaturan->IdentitasPajak()['Npwp']) ?? '';
        $masalahUmum = $this->MasalahPenjual();
        $daftar = $this->AmbilTagihan($dari, $sampai);
        $tenant = Tenant::query()->whereIn('Id', $daftar->pluck('IdTenant')->unique()->all())->get()->keyBy('Id');
        $faktur = [];
        $masalahFaktur = [];
        $alamat = [];

        foreach ($daftar as $tagihan) {
            $masalah = [];
            $pembeli = $tenant->get($tagihan->IdTenant);
            $tin = PenyusunFakturPajakCoretax::NormalisasiNpwp($pembeli?->Npwp);

            if ($tin === null) {
                $masalah[] = "Tenant {$pembeli?->Nama} belum mengisi NPWP yang sah (Pengaturan › Profil usaha). Minta Owner melengkapinya.";
            }

            if ($tagihan->PengaliDppPembilang !== 11 || $tagihan->PengaliDppPenyebut !== 12) {
                $masalah[] = "Tagihan ini memakai pengali DPP {$tagihan->PengaliDppPembilang}/{$tagihan->PengaliDppPenyebut}. Ekspor baru mendukung 11/12. Terbitkan Faktur Pajaknya langsung di Coretax.";
            }

            $alamat[$tagihan->IdTenant] ??= $this->AlamatTenant($tagihan->IdTenant);

            if ($alamat[$tagihan->IdTenant] === '') {
                $masalah[] = "Alamat tenant {$pembeli?->Nama} belum diisi (alamat outlet pertama). Minta Owner melengkapinya.";
            }

            if ($masalah !== [] || $tin === null || $pembeli === null) {
                $masalahFaktur[$tagihan->Nomor] = $masalah;

                continue;
            }

            $faktur[] = $this->SusunFaktur($tagihan, $pembeli, $tin, $alamat[$tagihan->IdTenant]);
        }

        return new HasilFakturPajakCoretax($tinPenjual, $faktur, $masalahUmum, $masalahFaktur, [], $daftar->count());
    }

    /**
     * Tagihan berPPN yang dibayar pada periode (WIB), termasuk yang kemudian di-refund.
     *
     * @return Collection<int, TagihanLangganan>
     */
    public function AmbilTagihan(CarbonImmutable $dari, CarbonImmutable $sampai): Collection
    {
        return DaftarTagihanPlatform::KueriTagihan()
            ->with('Paket')
            ->whereIn('Status', [StatusTagihanLangganan::Lunas->value, StatusTagihanLangganan::Dikembalikan->value])
            ->where('JumlahPpn', '>', 0)
            ->whereBetween('DibayarPada', [
                CarbonImmutable::parse($dari->toDateString().' 00:00:00', self::ZONA)->utc(),
                CarbonImmutable::parse($sampai->toDateString().' 23:59:59', self::ZONA)->utc(),
            ])
            ->orderBy('DibayarPada')->orderBy('Id')
            ->get();
    }

    private function SusunFaktur(TagihanLangganan $tagihan, Tenant $pembeli, string $tin, string $alamat): DataFakturPajak
    {
        $subtotal = Uang::Dari($tagihan->Subtotal);
        $diskon = Uang::Dari($tagihan->Diskon);
        $dpp = $subtotal->Kurangi($diskon);
        $nama = "Langganan Payoung {$tagihan->Paket->Nama} {$tagihan->JumlahBulan} bulan ({$tagihan->Nomor})";
        $baris = new DataBarisFakturPajak(
            opsi: 'B',
            kode: (string) config('tagihan.KodeCoretaxLangganan'),
            nama: $nama,
            satuan: (string) config('tagihan.SatuanCoretaxLangganan'),
            harga: $subtotal->KeString(),
            jumlah: '1',
            totalDiskon: $diskon->KeString(),
            dpp: $dpp->KeString(),
            dppNilaiLain: $tagihan->DasarPengenaanPajak,
            tarifPpn: $tagihan->TarifPpn,
            ppn: $tagihan->JumlahPpn,
        );

        return new DataFakturPajak(
            nomorFaktur: $tagihan->Nomor,
            tanggal: $tagihan->DibayarPada?->setTimezone(self::ZONA)->format('Y-m-d') ?? '',
            namaPembeli: $pembeli->Nama,
            alamatPembeli: $alamat,
            emailPembeli: null,
            jenisDokumenPembeli: 'TIN',
            tinPembeli: $tin,
            nomorDokumenPembeli: '',
            idTkuPembeli: $tin.'000000',
            baris: [$baris],
            totalDpp: $tagihan->DasarPengenaanPajak,
            totalPpn: $tagihan->JumlahPpn,
            selisihDpp: '0.00',
            selisihPpn: '0.00',
        );
    }

    private function AlamatTenant(int $idTenant): string
    {
        $nilai = $this->konteks->JalankanLintasTenant(
            'P-08: alamat pembeli untuk Faktur Pajak langganan',
            fn (): mixed => Outlet::query()->orderBy('Id')->value('Alamat'),
            $idTenant,
            auditSekaliPerMenit: 10,
        );

        return is_string($nilai) ? trim($nilai) : '';
    }
}
