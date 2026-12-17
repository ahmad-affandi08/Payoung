import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import FakturPajakLangganan, { type PropsFakturPajakLangganan } from '@/Halaman/Pengelola/Tagihan/FakturPajak';
import { IzinPengelola, type PropsBersamaPengelola } from '@/Tipe/Pengelola';

/* PGL-14 (D-433): halaman Faktur pajak langganan di konsol, ekspor XML, nota kredit, dan pencatatan nomor. */

const uji = vi.hoisted(() => ({ halaman: { props: {} as Record<string, unknown>, url: '/faktur-pajak-langganan' } }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...sisa }: { href: string; children?: ReactNode }) => (
        <a href={href} {...sisa}>
            {children}
        </a>
    ),
    router: { get: vi.fn(), post: vi.fn(), visit: vi.fn(), reload: vi.fn() },
    useForm: (awal: Record<string, unknown>) => ({
        data: awal,
        errors: {},
        processing: false,
        setData: vi.fn(),
        put: vi.fn(),
    }),
    usePage: () => uji.halaman,
}));

const bersama: PropsBersamaPengelola = {
    NamaAplikasi: 'Kasir',
    Lingkungan: 'Staging',
    Kilat: null,
    Pengguna: {
        Uuid: 'P1',
        Nama: 'Dewi Lestari',
        Email: 'dewi@contoh.id',
        KodePeran: [],
        Izin: [IzinPengelola.TagihanLihat, IzinPengelola.TagihanTerbitkan],
    },
    PeringatanSuperAdmin: false,
    PeringatanIntegrasi: [],
    PeringatanOperasional: [],
    errors: {},
};

const dasar: PropsFakturPajakLangganan = {
    Saring: { Dari: '2026-09-01', Sampai: '2026-09-30' },
    Identitas: { Nama: 'PT Payoung Teknologi Indonesia', Npwp: '0123456789012345', Alamat: 'Jl. Merdeka No. 1' },
    BolehUbahIdentitas: false,
    BolehCatatNomor: true,
    Ringkasan: {
        JumlahDiperiksa: 2,
        JumlahSiap: 1,
        TotalDpp: '229166.00',
        TotalPpn: '27500.00',
        BisaDiekspor: true,
        MasalahUmum: [],
    },
    Tagihan: [
        {
            Uuid: 'T1',
            Nomor: 'INV/2026/09/000001',
            NamaTenant: 'Kopi Nusantara',
            DibayarPada: '2026-09-23T03:00:00Z',
            Status: 'Lunas',
            Dpp: '229166.00',
            Ppn: '27500.00',
            NomorFakturPajak: '0400260000000123',
            Siap: true,
            Masalah: [],
        },
        {
            Uuid: 'T2',
            Nomor: 'INV/2026/09/000002',
            NamaTenant: 'Toko Sinar',
            DibayarPada: '2026-09-24T03:00:00Z',
            Status: 'Lunas',
            Dpp: '100000.00',
            Ppn: '12000.00',
            NomorFakturPajak: null,
            Siap: false,
            Masalah: ['Tenant Toko Sinar belum mengisi NPWP yang sah.'],
        },
    ],
    NotaKredit: { Jumlah: 1, TotalDpp: '229166.00', TotalPpn: '27500.00', Masalah: [] },
};

function Tampilkan(props: PropsFakturPajakLangganan) {
    Object.assign(uji.halaman, { props: { ...bersama, ...props } });
    render(
        <QueryClientProvider client={new QueryClient()}>
            <FakturPajakLangganan {...props} />
        </QueryClientProvider>,
    );
}

afterEach(cleanup);

describe('Faktur pajak langganan (konsol)', () => {
    it('memuat tautan unduh XML dan nota kredit untuk periode, tagihan yang dilewati beserta alasannya, dan nomor faktur', () => {
        Tampilkan(dasar);

        expect(screen.getByRole('link', { name: 'Unduh XML Coretax' }).getAttribute('href')).toBe(
            '/faktur-pajak-langganan/xml?dari=2026-09-01&sampai=2026-09-30',
        );
        expect(screen.getByRole('link', { name: 'Unduh nota kredit (1)' }).getAttribute('href')).toBe(
            '/faktur-pajak-langganan/nota-kredit?dari=2026-09-01&sampai=2026-09-30',
        );
        expect(screen.getByText('0400260000000123')).toBeTruthy();
        expect(screen.getByText('Dilewati')).toBeTruthy();
        expect(screen.getByText('Tenant Toko Sinar belum mengisi NPWP yang sah.')).toBeTruthy();
        expect(screen.getByText('PT Payoung Teknologi Indonesia')).toBeTruthy();
    });

    it('selama belum ada yang siap, tombol unduh mati dan masalah umum tampil. Tombol ubah identitas hanya untuk yang berizin', () => {
        Tampilkan({
            ...dasar,
            Ringkasan: {
                ...dasar.Ringkasan,
                BisaDiekspor: false,
                JumlahSiap: 0,
                MasalahUmum: ['Payoung belum ditandai PKP.'],
            },
            NotaKredit: { Jumlah: 0, TotalDpp: '0.00', TotalPpn: '0.00', Masalah: [] },
        });

        expect(screen.queryByRole('link', { name: 'Unduh XML Coretax' })).toBeNull();
        expect((screen.getByRole('button', { name: 'Unduh XML Coretax' }) as HTMLButtonElement).disabled).toBe(true);
        expect(screen.queryByRole('link', { name: /Unduh nota kredit/ })).toBeNull();
        expect(screen.getByText('Payoung belum ditandai PKP.')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Ubah identitas' })).toBeNull();
    });

    it('Catat nomor membuka dialog untuk tagihan itu', () => {
        Tampilkan(dasar);

        fireEvent.click(screen.getByRole('button', { name: 'Catat' }));
        expect(screen.getByRole('dialog', { name: /Nomor Faktur Pajak INV\/2026\/09\/000002/ })).toBeTruthy();
    });
});
