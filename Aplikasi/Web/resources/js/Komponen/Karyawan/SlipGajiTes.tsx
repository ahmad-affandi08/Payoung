import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import HalamanSlipGaji from '@/Halaman/Kelola/Karyawan/SlipGaji';
import type { BarisGajiKaryawan, PropsSlipGaji } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

const Maya: BarisGajiKaryawan = {
    UuidKaryawan: '01J9KRY0000000000000000001',
    Nama: 'Maya Puspitasari Handayani',
    Jabatan: 'Penata rambut senior',
    LabelPeriode: 'Oktober 2026',
    GajiPokok: '3250000.00',
    UpahHarian: null,
    HariMasuk: null,
    HariProrata: null,
    Tunjangan: '0.00',
    RincianTunjangan: [],
    BpjsPekerja: '0.00',
    BpjsPemberiKerja: '0.00',
    RincianBpjs: [],
    Komisi: '1475250.00',
    Tambahan: '0.00',
    LemburMenit: 0,
    Lembur: '0.00',
    TerlambatMenit: 0,
    PotonganTerlambat: '0.00',
    HariTidakMasuk: 0,
    PotonganTidakMasuk: '0.00',
    Kotor: '4725250.00',
    PotonganKasbon: '600000.00',
    PotonganLain: '0.00',
    Bersih: '4125250.00',
    Catatan: 'Lembur dibayar bulan depan',
    SisaKasbon: '700000.00',
};

function BuatProps(status: 'Draf' | 'Disetujui' | 'Dibayar', baris: BarisGajiKaryawan[]): PropsSlipGaji {
    return {
        Rekap: {
            Uuid: '01J9RKP0000000000000000001',
            Periode: '2026-10',
            LabelPeriode: 'Oktober 2026',
            Status: status,
            TanggalBayar: status === 'Dibayar' ? '2026-10-31' : null,
        },
        Baris: baris,
        Usaha: { Nama: 'Salon Cantik Nusantara', Npwp: null },
        Kop: { [Maya.UuidKaryawan]: { Alamat: 'Jl. Melati 5, Surakarta', Logo: '/salon/logo' } },
        UnduhPdf: '?format=pdf',
    };
}

describe('Slip gaji (F-18, v3.35)', () => {
    afterEach(() => cleanup());

    it('satu slip per karyawan: pendapatan, potongan, bersih. Nilai nol tidak ditampilkan', () => {
        render(<HalamanSlipGaji {...BuatProps('Dibayar', [Maya])} />);
        const slip = screen.getByRole('article', { name: `Slip gaji ${Maya.Nama}` });

        expect(within(slip).getByText('Rp 3.250.000')).toBeTruthy();
        expect(within(slip).getByText('Rp 1.475.250')).toBeTruthy();
        expect(within(slip).getByText('Rp 4.125.250')).toBeTruthy();
        expect(within(slip).queryByText(/Tambahan/)).toBeNull();
        expect(within(slip).queryByText('Potongan lain')).toBeNull();
        expect(within(slip).getByText(/Sisa kasbon saat slip dicetak/)).toBeTruthy();
        expect(within(slip).queryByText('Draf, belum dibayar')).toBeNull();
        expect(within(slip).getByText('31 Oktober 2026')).toBeTruthy();
    });

    it('D-460: logo & alamat outlet, jumlah potongan, terbilang, tanpa kolom tanda tangan', () => {
        render(<HalamanSlipGaji {...BuatProps('Dibayar', [Maya])} />);
        const slip = screen.getByRole('article', { name: `Slip gaji ${Maya.Nama}` });

        const logo = within(slip).getByRole('img', { name: 'Logo Salon Cantik Nusantara' });
        expect(logo.getAttribute('src')).toBe('/salon/logo');
        expect(within(slip).getByText('Jl. Melati 5, Surakarta')).toBeTruthy();
        expect(within(slip).getAllByText('Rp 600.000')).toHaveLength(2);
        expect(
            within(slip).getByText('Empat juta seratus dua puluh lima ribu dua ratus lima puluh rupiah'),
        ).toBeTruthy();
        expect(within(slip).queryByText('Diterima oleh')).toBeNull();
        expect(within(slip).getByText(/tidak memerlukan tanda tangan/)).toBeTruthy();

        fireEvent.error(logo);
        expect(within(slip).getByText('SC')).toBeTruthy();
    });

    it('tanpa potongan: ditulis jelas, jumlahnya Rp 0', () => {
        const baris = { ...Maya, PotonganKasbon: '0.00', Bersih: Maya.Kotor };
        render(<HalamanSlipGaji {...BuatProps('Dibayar', [baris])} />);

        expect(screen.getByText('Tidak ada potongan')).toBeTruthy();
        expect(screen.getByText('Rp 0')).toBeTruthy();
    });

    it('draf bertanda. Banyak karyawan = banyak slip', () => {
        render(
            <HalamanSlipGaji
                {...BuatProps('Draf', [Maya, { ...Maya, UuidKaryawan: '01J9KRY0000000000000000002', Nama: 'Dewi' }])}
            />,
        );

        expect(screen.getAllByRole('article')).toHaveLength(2);
        expect(screen.getAllByText('Draf, belum dibayar')).toHaveLength(2);
        expect(screen.getByText('Slip gaji 2 karyawan')).toBeTruthy();
    });

    it('D-450: periode mengikuti masa kerja karyawan dan tombolnya mengunduh PDF', () => {
        render(<HalamanSlipGaji {...BuatProps('Draf', [{ ...Maya, LabelPeriode: '20–23 Desember 2026' }])} />);

        expect(screen.getByText('Periode 20–23 Desember 2026')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Unduh PDF' }).getAttribute('href')).toBe('?format=pdf');
    });

    it('D-376: tunjangan dirinci (harian × hari, prorata), gaji pokok prorata berlabel, disetujui tetap bertanda belum dibayar, jalan kembali ke Absen', () => {
        const baris: BarisGajiKaryawan = {
            ...Maya,
            HariProrata: 21,
            Tunjangan: '260000.00',
            RincianTunjangan: [
                { Nama: 'Tunjangan jabatan', Dasar: 'Tetap', Nilai: '310000.00', Hari: 21, Jumlah: '210000.00' },
                { Nama: 'Uang makan', Dasar: 'PerHariMasuk', Nilai: '25000.00', Hari: 2, Jumlah: '50000.00' },
            ],
        };
        render(<HalamanSlipGaji {...BuatProps('Disetujui', [baris])} AlamatKembali="/kelola/absen" />);
        const slip = screen.getByRole('article', { name: `Slip gaji ${Maya.Nama}` });

        expect(within(slip).getAllByText('Prorata 21 hari')).toHaveLength(2);
        expect(within(slip).getByText('Tunjangan jabatan')).toBeTruthy();
        expect(within(slip).getByText('2 hari × Rp 25.000')).toBeTruthy();
        expect(within(slip).getByText('Rp 210.000')).toBeTruthy();
        expect(within(slip).getByText('Disetujui, belum dibayar')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Kembali ke halaman Absen' }).getAttribute('href')).toBe(
            '/kelola/absen',
        );
    });

    it('D-380: iuran BPJS bagian karyawan dirinci per program, bagian usaha disebut di bawah', () => {
        const baris: BarisGajiKaryawan = {
            ...Maya,
            BpjsPekerja: '100000.00',
            BpjsPemberiKerja: '341440.00',
            RincianBpjs: [
                {
                    Program: 'Kesehatan',
                    DasarUpah: '3100000.00',
                    PersenPekerja: '1.000000',
                    PersenPemberiKerja: '4.000000',
                    Pekerja: '31000.00',
                    PemberiKerja: '124000.00',
                },
                {
                    Program: 'Jht',
                    DasarUpah: '3100000.00',
                    PersenPekerja: '2.000000',
                    PersenPemberiKerja: '3.700000',
                    Pekerja: '62000.00',
                    PemberiKerja: '114700.00',
                },
                {
                    Program: 'Jkm',
                    DasarUpah: '3100000.00',
                    PersenPekerja: '0.000000',
                    PersenPemberiKerja: '0.300000',
                    Pekerja: '0.00',
                    PemberiKerja: '9300.00',
                },
                {
                    Program: 'DitanggungUsaha',
                    DasarUpah: '0.00',
                    PersenPekerja: '0',
                    PersenPemberiKerja: '0',
                    Pekerja: '-24000.00',
                    PemberiKerja: '24000.00',
                },
            ],
        };
        render(<HalamanSlipGaji {...BuatProps('Dibayar', [baris])} />);
        const slip = screen.getByRole('article', { name: `Slip gaji ${Maya.Nama}` });

        expect(within(slip).getByText('BPJS Kesehatan')).toBeTruthy();
        expect(within(slip).getByText('BPJS Jaminan Hari Tua')).toBeTruthy();
        expect(within(slip).queryByText(/JKM|Kematian/)).toBeNull();
        expect(within(slip).getByText('Kekurangan BPJS')).toBeTruthy();
        expect(within(slip).getByText('− Rp 24.000')).toBeTruthy();
        expect(within(slip).getByText('Rp 341.440')).toBeTruthy();
    });
});
