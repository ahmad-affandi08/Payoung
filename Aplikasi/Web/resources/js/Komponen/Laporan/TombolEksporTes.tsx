import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';

import TombolEkspor, { BuatAlamatEkspor } from '@/Komponen/Laporan/TombolEkspor';
import { AmbilHrefEkspor, BukaMenu } from '@/Pengujian/InteraksiRadix';

afterEach(cleanup);

describe('TombolEkspor (D-43)', () => {
    it('menawarkan Excel, CSV, dan PDF dengan filter halaman terbawa dan format ditambahkan', () => {
        render(<TombolEkspor alamat="/kelola/laporan/penjualan/ekspor" query="dari=2026-10-01&tab=produk" />);

        expect(AmbilHrefEkspor('xlsx')).toBe('/kelola/laporan/penjualan/ekspor?dari=2026-10-01&tab=produk&format=xlsx');
        expect(AmbilHrefEkspor('csv')).toBe('/kelola/laporan/penjualan/ekspor?dari=2026-10-01&tab=produk&format=csv');
        expect(AmbilHrefEkspor('pdf')).toBe('/kelola/laporan/penjualan/ekspor?dari=2026-10-01&tab=produk&format=pdf');
    });

    it('semua pilihan diunduh langsung di tab yang sama (D-448: PDF bukan lagi halaman cetak)', () => {
        render(<TombolEkspor alamat="/laporan/ekspor" />);
        BukaMenu(screen.getByRole('button', { name: 'Ekspor' }));

        expect(screen.getByRole('menuitem', { name: /PDF/ }).getAttribute('target')).toBeNull();
        expect(screen.getByRole('menuitem', { name: /Excel/ }).getAttribute('target')).toBeNull();
        expect(screen.getByRole('menuitem', { name: /CSV/ }).getAttribute('target')).toBeNull();
    });

    it('format tertentu saja bila diminta, dan nonaktif tidak bisa dibuka', () => {
        render(<TombolEkspor alamat="/laporan/ekspor" format={['xlsx', 'csv']} />);
        BukaMenu(screen.getByRole('button', { name: 'Ekspor' }));
        expect(screen.queryByRole('menuitem', { name: /PDF/ })).toBeNull();
        expect(screen.getAllByRole('menuitem')).toHaveLength(2);
        cleanup();

        render(<TombolEkspor alamat="" nonaktif />);
        expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Ekspor' }).disabled).toBe(true);
    });

    it('BuatAlamatEkspor mengganti format yang sudah ada, bukan menggandakan', () => {
        expect(BuatAlamatEkspor('/x', 'a=1&format=csv', 'xlsx')).toBe('/x?a=1&format=xlsx');
    });
});
