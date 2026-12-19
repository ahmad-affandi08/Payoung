// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import BagianHeroPayung, { SELANG_LAYAR_MS } from './Bagian/BagianHeroPayung';

const bagian = {
    Jenis: 'HeroPayung' as const,
    Judul: 'Semua urusan usaha,',
    JudulSorot: 'cukup satu payung',
    Teks: null,
    TombolUtama: { Label: 'Coba gratis', Tautan: '/daftar' },
    TombolKedua: null,
    Layar: [
        { Label: 'Kafe', Total: 'Rp 95.700', Gambar: null, Spesimen: 'KasirSektorKafe' as const },
        { Label: 'Toko', Total: 'Rp 168.000', Gambar: null, Spesimen: 'KasirSektorToko' as const },
    ],
};

const Dipilih = (nama: string) => screen.getByRole('button', { name: nama }).getAttribute('aria-pressed') === 'true';
const Maju = () => act(() => vi.advanceTimersByTime(SELANG_LAYAR_MS));

describe('BagianHeroPayung', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });
    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.useRealTimers();
    });

    it('menampilkan judul utuh sebagai h1 dan mengganti layar terus-menerus', () => {
        render(<BagianHeroPayung bagian={bagian} utama />);

        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Semua urusan usaha, cukup satu payung');
        expect(Dipilih('Kafe')).toBe(true);
        Maju();
        expect(Dipilih('Toko')).toBe(true);
        Maju();
        expect(Dipilih('Kafe')).toBe(true);
    });

    it('berhenti saat pengunjung menjeda atau memilih sendiri, lalu bisa diputar lagi', () => {
        render(<BagianHeroPayung bagian={bagian} utama />);

        fireEvent.click(screen.getByRole('button', { name: 'Jeda animasi' }));
        Maju();
        expect(Dipilih('Kafe')).toBe(true);
        expect(document.documentElement.classList.contains('payung-jeda')).toBe(true);

        fireEvent.click(screen.getByRole('button', { name: 'Putar animasi' }));
        fireEvent.click(screen.getByRole('button', { name: 'Toko' }));
        Maju();
        expect(Dipilih('Toko')).toBe(true);
        expect(screen.getByRole('button', { name: 'Putar animasi' })).toBeTruthy();
    });

    it('tidak bergerak sendiri saat perangkat meminta kurangi gerakan', () => {
        vi.stubGlobal('matchMedia', () => ({
            matches: true,
            addEventListener: () => undefined,
            removeEventListener: () => undefined,
        }));
        render(<BagianHeroPayung bagian={bagian} utama />);

        Maju();
        expect(Dipilih('Kafe')).toBe(true);
        expect(screen.queryByRole('button', { name: 'Jeda animasi' })).toBeNull();
    });
});
