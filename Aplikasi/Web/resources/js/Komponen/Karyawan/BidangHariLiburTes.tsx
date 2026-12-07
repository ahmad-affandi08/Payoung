import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';

import BidangHariLibur, { SusunKalimatHariLibur } from '@/Komponen/Karyawan/BidangHariLibur';

function Uji({ awal = [] as number[] }) {
    const [hari, AturHari] = useState(awal);

    return (
        <>
            <BidangHariLibur nilai={hari} saatBerubah={AturHari} />
            <output data-testid="hasil">{hari.join(',')}</output>
        </>
    );
}

describe('Hari libur tetap karyawan (D-369)', () => {
    it('kalimat ringkasan dalam bahasa sehari-hari', () => {
        expect(SusunKalimatHariLibur([])).toBe('Tanpa libur tetap');
        expect(SusunKalimatHariLibur([7])).toBe('Minggu');
        expect(SusunKalimatHariLibur([7, 1])).toBe('Senin dan Minggu');
        expect(SusunKalimatHariLibur([1, 3, 5])).toBe('Senin, Rabu dan Jumat');
    });

    it('memilih beberapa hari, urut Senin dulu, paling banyak 6 hari', () => {
        render(<Uji />);

        fireEvent.click(screen.getByRole('button', { name: 'Minggu' }));
        fireEvent.click(screen.getByRole('button', { name: 'Senin' }));
        expect(screen.getByTestId('hasil').textContent).toBe('1,7');
        expect(screen.getByText(/Libur setiap Senin dan Minggu/)).toBeTruthy();

        for (const hari of ['Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']) {
            fireEvent.click(screen.getByRole('button', { name: hari }));
        }

        // Pilihan ketujuh ditolak: karyawan harus punya paling tidak satu hari kerja.
        expect(screen.getByTestId('hasil').textContent).toBe('1,2,3,4,5,7');
    });
});
