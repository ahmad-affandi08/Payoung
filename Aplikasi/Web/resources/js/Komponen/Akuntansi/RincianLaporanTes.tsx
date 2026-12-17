import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { AturHalamanUji, RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import HalamanArusKas from '@/Halaman/Kelola/Akuntansi/Laporan/ArusKas';
import HalamanLabaRugi from '@/Halaman/Kelola/Akuntansi/Laporan/LabaRugi';
import type { HasilRincianLaporan, PropsArusKas, PropsLabaRugi } from '@/Tipe/Akuntansi';

import { SasaranDariBaris } from './RincianLaporan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

const saring = { Dari: '2026-12-01', Sampai: '2026-12-17', Outlet: '' };
const nilai = { Nilai: '0.00', NilaiSebelumnya: '0.00' };
const labaRugi: PropsLabaRugi = {
    Saring: saring,
    OpsiOutlet: [],
    Laporan: {
        Periode: {
            Dari: '2026-12-01',
            Sampai: '2026-12-17',
            DariSebelumnya: '2026-11-14',
            SampaiSebelumnya: '2026-11-30',
        },
        Baris: [
            {
                Id: 'Kepala|Beban',
                Jenis: 'Kepala',
                Kelompok: 'Beban',
                Kode: null,
                Label: 'Beban',
                Nilai: null,
                NilaiSebelumnya: null,
            },
            {
                Id: 'Akun|01AKUNLISTRIK',
                Jenis: 'Akun',
                Kelompok: 'Beban',
                Kode: '6-2100',
                Label: 'Beban Listrik dan Air',
                Nilai: '201750.00',
                NilaiSebelumnya: '0.00',
            },
        ],
        Ringkasan: { Pendapatan: nilai, Hpp: nilai, LabaKotor: nilai, Beban: nilai, LabaBersih: nilai },
    },
};
const arusKas: PropsArusKas = {
    Saring: saring,
    OpsiOutlet: [],
    Laporan: {
        Periode: { Dari: '2026-12-01', Sampai: '2026-12-17' },
        AdaAkunKas: true,
        Baris: [
            {
                Id: 'Sumber|Penjualan',
                Jenis: 'Rincian',
                Aktivitas: 'Operasi',
                Kode: null,
                Label: 'Penerimaan dari penjualan',
                Nilai: '900000.00',
            },
            {
                Id: 'Subtotal|Operasi',
                Jenis: 'Subtotal',
                Aktivitas: 'Operasi',
                Kode: null,
                Label: 'Arus kas bersih dari aktivitas operasi',
                Nilai: '900000.00',
            },
        ],
        Ringkasan: {
            Operasi: '900000.00',
            Investasi: '0.00',
            Pendanaan: '0.00',
            Kenaikan: '900000.00',
            SaldoAwal: '0.00',
            SaldoAkhir: '900000.00',
        },
    },
};
const hasilBeban: HasilRincianLaporan = {
    Total: '201750.00',
    Jumlah: 2,
    Terpotong: false,
    Baris: [
        {
            Tanggal: '2026-12-14',
            Keterangan: 'Token listrik',
            LabelSumber: 'Transaksi kas & bank',
            NomorSumber: 'KB/2026/12/0021',
            TautanSumber: '/kelola/akuntansi/kas-bank/x',
            UuidJurnal: 'j1',
            Jumlah: '200000.00',
        },
        {
            Tanggal: '2026-12-15',
            Keterangan: 'Biaya admin',
            LabelSumber: 'Transaksi kas & bank',
            NomorSumber: 'KB/2026/12/0022',
            TautanSumber: null,
            UuidJurnal: 'j2',
            Jumlah: '1750.00',
        },
    ],
};
const alamatDiminta: string[] = [];

function TiruFetch(hasil: HasilRincianLaporan) {
    vi.stubGlobal(
        'fetch',
        vi.fn((url: string) => {
            alamatDiminta.push(url);

            return Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(hasil) });
        }),
    );
}

beforeEach(() => {
    AturHalamanUji({}, '/kelola/akuntansi/laporan/laba-rugi');
    alamatDiminta.length = 0;
});
afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('rincian angka laporan keuangan', () => {
    it('mengubah id baris menjadi sasaran, dan menolak baris yang bukan akun', () => {
        expect(SasaranDariBaris('Akun|01ABC', 'akun')).toEqual({ jenis: 'akun', id: '01ABC' });
        expect(SasaranDariBaris('Kepala|Beban', 'akun')).toBeNull();
        expect(SasaranDariBaris('Sumber|Penjualan', 'arus')).toEqual({ jenis: 'arus', id: 'Sumber|Penjualan' });
        expect(SasaranDariBaris('Subtotal|Operasi', 'arus')).toBeNull();
    });

    it('laba rugi: klik nama akun membuka transaksi pembentuknya dengan periode yang sama', async () => {
        TiruFetch(hasilBeban);
        RenderUji(<HalamanLabaRugi {...labaRugi} />);
        fireEvent.click(screen.getByRole('button', { name: /lihat transaksi: beban listrik dan air/i }));

        const dialog = await screen.findByRole('dialog');
        await waitFor(() => expect(within(dialog).getByText('Token listrik')).toBeTruthy());
        expect(within(dialog).getByText('Biaya admin')).toBeTruthy();
        expect(within(dialog).getByText(/dari 2 transaksi/)).toBeTruthy();
        expect(alamatDiminta[0]).toBe(
            '/kelola/akuntansi/laporan/rincian?dari=2026-12-01&sampai=2026-12-17&akun=01AKUNLISTRIK',
        );
        expect(within(dialog).getByRole('link', { name: /KB\/2026\/12\/0021/ })).toBeTruthy();
    });

    it('baris kepala tidak bisa diklik', () => {
        RenderUji(<HalamanLabaRugi {...labaRugi} />);
        expect(screen.queryByRole('button', { name: /lihat transaksi: beban$/i })).toBeNull();
    });

    it('arus kas: baris sumber membuka daftar dengan tanda uang masuk', async () => {
        TiruFetch({
            Total: '900000.00',
            Jumlah: 1,
            Terpotong: false,
            Baris: [
                {
                    Tanggal: '2026-12-10',
                    Keterangan: 'Penjualan',
                    LabelSumber: 'Penjualan',
                    NomorSumber: null,
                    TautanSumber: null,
                    UuidJurnal: 'j9',
                    Jumlah: '900000.00',
                },
            ],
        });
        RenderUji(<HalamanArusKas {...arusKas} />);
        fireEvent.click(screen.getByRole('button', { name: /lihat transaksi: penerimaan dari penjualan/i }));

        const dialog = await screen.findByRole('dialog');
        await waitFor(() => expect(within(dialog).getByText('Uang masuk')).toBeTruthy());
        expect(alamatDiminta[0]).toContain('arus=Sumber%7CPenjualan');
    });

    it('memberi tahu bila rincian gagal dimuat', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve({ ok: false, status: 500, json: () => Promise.resolve({}) })),
        );
        RenderUji(<HalamanLabaRugi {...labaRugi} />);
        fireEvent.click(screen.getByRole('button', { name: /lihat transaksi: beban listrik dan air/i }));

        expect(await screen.findByText(/belum bisa dimuat/i)).toBeTruthy();
    });
});
