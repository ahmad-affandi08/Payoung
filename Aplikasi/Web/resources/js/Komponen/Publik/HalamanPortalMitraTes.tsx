import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import HalamanPortalMitra, { type DataPortalMitra } from '@/Halaman/Publik/PortalMitra';

/* PGL-23 (D-434): portal mitra, masuk dengan kode email lalu lihat rujukan, komisi, dan materi miliknya sendiri. */

const KirimPost = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { post: KirimPost, get: vi.fn() },
    useForm: <T extends Record<string, unknown>>(awal: T) => ({
        data: awal,
        errors: {} as Record<string, string>,
        processing: false,
        setData: vi.fn(),
        post: KirimPost,
    }),
}));

const portal: DataPortalMitra = {
    Nama: 'CV Agen Kasir Solo',
    Kode: 'AGEN-SOLO',
    LabelJenis: 'Reseller',
    PersenKomisi: '20.00',
    KomisiBerulang: true,
    TautanPendaftaran: 'https://dashboard.payoung.id/daftar?mitra=AGEN-SOLO',
    Ringkasan: { JumlahTenant: 2, TenantBerbayar: 1, KomisiTertunda: '45833.20', KomisiDibayar: '0.00' },
    Tenant: [
        {
            Nama: 'Kopi Nusantara',
            Sumber: 'Tautan',
            MulaiPada: '2026-09-01T03:00:00Z',
            StatusLangganan: 'Aktif',
            Berbayar: true,
        },
    ],
    Komisi: [
        {
            NomorTagihan: 'INV/2026/09/000001',
            NamaTenant: 'Kopi Nusantara',
            DasarKomisi: '229166.00',
            PersenKomisi: '20.00',
            Jumlah: '45833.20',
            Status: 'Tertunda',
            DibuatPada: '2026-09-23T03:00:00Z',
        },
    ],
    Pencairan: [],
    Materi: [{ Judul: 'Pesan ajakan', Teks: 'Coba Payoung: https://dashboard.payoung.id/daftar?mitra=AGEN-SOLO' }],
};

function Tampilkan(props: { Portal: DataPortalMitra | null; EmailKode: string | null }) {
    render(
        <QueryClientProvider client={new QueryClient()}>
            <HalamanPortalMitra {...props} />
        </QueryClientProvider>,
    );
}

afterEach(cleanup);

describe('Portal mitra', () => {
    it('tanpa sesi meminta email, lalu setelah kode dikirim meminta kode 6 digit', () => {
        Tampilkan({ Portal: null, EmailKode: null });
        expect(screen.getByLabelText(/Email mitra/)).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Kirim kode' })).toBeTruthy();
        cleanup();

        Tampilkan({ Portal: null, EmailKode: 'agen@solo.id' });
        expect(screen.getByLabelText(/Kode masuk/)).toBeTruthy();
        expect(screen.getByText(/Bila agen@solo.id terdaftar sebagai mitra/)).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Kirim kode baru' })).toBeTruthy();
    });

    it('setelah masuk menampilkan ringkasan, tautan, materi, rujukan, dan komisi miliknya', () => {
        Tampilkan({ Portal: portal, EmailKode: null });

        expect(screen.getByText('CV Agen Kasir Solo')).toBeTruthy();
        expect(screen.getByText('https://dashboard.payoung.id/daftar?mitra=AGEN-SOLO')).toBeTruthy();
        expect(screen.getByText('Pesan ajakan')).toBeTruthy();
        expect(screen.getAllByText('Kopi Nusantara').length).toBeGreaterThan(0);
        expect(screen.getByText('INV/2026/09/000001')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Keluar' })).toBeTruthy();
        expect(screen.getByText('Belum ada pencairan.')).toBeTruthy();
    });
});
