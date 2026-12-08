<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Enum\PeranAkun;
use App\Domain\Akuntansi\Enum\TipeAkun;

describe('PeranAkun: istilah kamus & alias kunci lama (P-03, BR-P03.4, DesainF01 H1)', function (): void {
    it('memakai istilah Indonesia PiutangPencairan dan SusutPersediaan dengan tipe akun yang sama seperti sebelumnya', function (): void {
        expect(PeranAkun::PiutangPencairan->value)->toBe('PiutangPencairan')
            ->and(PeranAkun::PiutangPencairan->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::PiutangPencairan->AmbilLabel())->toBe('Piutang pencairan (QRIS/EDC/gateway/ojol)')
            ->and(PeranAkun::SusutPersediaan->value)->toBe('SusutPersediaan')
            ->and(PeranAkun::SusutPersediaan->AmbilTipeAkun())->toBe(TipeAkun::Hpp)
            ->and(PeranAkun::SusutPersediaan->AmbilLabel())->toBe('Susut & barang rusak')
            ->and(PeranAkun::tryFrom('PiutangSettlement'))->toBeNull()
            ->and(PeranAkun::tryFrom('Waste'))->toBeNull()
            // v2.74 BR-12.2: piutang belum difakturkan, cermin `HutangBelumDifakturkan` di sisi pembelian.
            ->and(PeranAkun::PiutangBelumDifakturkan->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::PiutangBelumDifakturkan->AmbilLabel())->toBe('Piutang belum difakturkan')
            ->and(PeranAkun::PiutangBelumDifakturkan->CekWajibKontra())->toBeFalse()
            // F-17 bagian 3: pendapatan pengiriman (ongkir) menambah satu peran.
            ->and(PeranAkun::PendapatanPengiriman->AmbilTipeAkun())->toBe(TipeAkun::Pendapatan)
            // FIN-10 (v3.38): aset tetap, akumulasi penyusutan (kontra aset), beban penyusutan.
            ->and(PeranAkun::AsetTetap->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::AsetTetap->CekWajibKontra())->toBeFalse()
            ->and(PeranAkun::AkumulasiPenyusutan->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::AkumulasiPenyusutan->CekWajibKontra())->toBeTrue()
            ->and(PeranAkun::BebanPenyusutan->AmbilTipeAkun())->toBe(TipeAkun::Beban)
            // v3.42 (F-12): giro/cek mundur diterima (aset) dan hutang giro (kewajiban).
            ->and(PeranAkun::GiroDiterima->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::HutangGiro->AmbilTipeAkun())->toBe(TipeAkun::Kewajiban)
            // K-11 (v3.61): kliring tukar barang (kewajiban, bukan kontra).
            ->and(PeranAkun::KliringTukarBarang->AmbilTipeAkun())->toBe(TipeAkun::Kewajiban)
            ->and(PeranAkun::KliringTukarBarang->CekWajibKontra())->toBeFalse()
            // E8: hapus-buku piutang (Dr beban piutang tak tertagih).
            ->and(PeranAkun::BebanPiutangTakTertagih->AmbilTipeAkun())->toBe(TipeAkun::Beban)
            ->and(PeranAkun::BebanPiutangTakTertagih->CekWajibKontra())->toBeFalse()
            // CRM-06 (D-153): gift card beredar = kewajiban terpisah dari deposit pelanggan.
            ->and(PeranAkun::SaldoGiftCard->AmbilTipeAkun())->toBe(TipeAkun::Kewajiban)
            ->and(PeranAkun::SaldoGiftCard->CekAkunKendali())->toBeTrue()
            // F-21 (D-166): PPh yang dipotong pelanggan = kredit pajak (aset), bukan kontra.
            ->and(PeranAkun::PphDibayarDimuka->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::PphDibayarDimuka->CekWajibKontra())->toBeFalse()
            // D-256: penampung uang laci untuk belanja stok (aset, bukan akun kendali supaya saldo keliru bisa dibersihkan lewat Jurnal umum).
            ->and(PeranAkun::KliringBelanjaLaci->AmbilTipeAkun())->toBe(TipeAkun::Aset)
            ->and(PeranAkun::KliringBelanjaLaci->CekAkunKendali())->toBeFalse()
            // D-380: iuran BPJS. Utang bukan akun kendali supaya setoran ke BPJS bisa dicatat lewat kategori kas.
            ->and(PeranAkun::UtangBpjs->AmbilTipeAkun())->toBe(TipeAkun::Kewajiban)
            ->and(PeranAkun::UtangBpjs->CekAkunKendali())->toBeFalse()
            ->and(PeranAkun::BebanBpjs->AmbilTipeAkun())->toBe(TipeAkun::Beban)
            ->and(PeranAkun::cases())->toHaveCount(47);
    });

    it('DariKunci membaca kunci baru, kunci lama dari versi terbit, dan menolak kunci asing', function (): void {
        expect(PeranAkun::DariKunci('PiutangSettlement'))->toBe(PeranAkun::PiutangPencairan)
            ->and(PeranAkun::DariKunci('Waste'))->toBe(PeranAkun::SusutPersediaan)
            ->and(PeranAkun::DariKunci('PiutangPencairan'))->toBe(PeranAkun::PiutangPencairan)
            ->and(PeranAkun::DariKunci('KasOutlet'))->toBe(PeranAkun::KasOutlet)
            ->and(PeranAkun::DariKunci('Kasbon'))->toBeNull()
            ->and(PeranAkun::DariKunci(''))->toBeNull();
    });

    it('NormalisasiPemetaan mengganti kunci lama. Kunci baru menang bila keduanya ada. Kunci asing dibiarkan', function (): void {
        expect(PeranAkun::NormalisasiPemetaan([
            'KasOutlet' => '1-1100',
            'PiutangSettlement' => '1-1300',
            'Waste' => '5-1200',
            'SusutPersediaan' => '5-1210',
            'Kasbon' => '1-1450',
        ]))->toBe([
            'KasOutlet' => '1-1100',
            'PiutangPencairan' => '1-1300',
            'SusutPersediaan' => '5-1210',
            'Kasbon' => '1-1450',
        ])->and(PeranAkun::NormalisasiPemetaan([]))->toBe([]);
    });
});
