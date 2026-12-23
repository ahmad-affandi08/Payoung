import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { FokusKeMasalah, PakaiFokusSaatKirimDitolak } from '@/Pustaka/FokusMasalah';

function Formulir() {
    PakaiFokusSaatKirimDitolak();

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
            }}
        >
            <input aria-label="Nama" />
            <input aria-label="Harga" aria-invalid="true" />
            <button type="submit">Simpan</button>
        </form>
    );
}

describe('fokus ke isian bermasalah (D-448)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });
    afterEach(() => {
        vi.useRealTimers();
        cleanup();
    });

    it('memilih isian bermasalah pertama yang tidak tersembunyi', () => {
        render(
            <>
                <div aria-hidden="true">
                    <input data-testid="belakang" aria-invalid="true" />
                </div>
                <input aria-label="Jumlah" aria-invalid="true" />
            </>,
        );
        FokusKeMasalah();

        expect(document.activeElement).toBe(screen.getByRole('textbox', { name: 'Jumlah' }));
    });

    it('formulir yang ditolak sebelum dikirim memindahkan fokus ke isian bermasalah', () => {
        render(<Formulir />);
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        vi.runAllTimers();

        expect(document.activeElement).toBe(screen.getByRole('textbox', { name: 'Harga' }));
    });

    it('formulir yang terkirim menunggu jawaban server, fokus tidak melompat', () => {
        render(<Formulir />);
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        document.dispatchEvent(new CustomEvent('inertia:start'));
        vi.runAllTimers();

        expect(document.activeElement).not.toBe(screen.getByRole('textbox', { name: 'Harga' }));
    });

    it('tanpa isian yang ditandai, menuju teks masalah di formulir', () => {
        render(
            <form aria-label="Belanja">
                <p className="text-keterangan text-bahaya">Tambahkan minimal satu produk.</p>
            </form>,
        );
        const pesan = screen.getByText('Tambahkan minimal satu produk.');
        pesan.scrollIntoView = vi.fn();
        FokusKeMasalah(screen.getByRole('form'));

        expect(pesan.scrollIntoView).toHaveBeenCalledOnce();
    });
});
