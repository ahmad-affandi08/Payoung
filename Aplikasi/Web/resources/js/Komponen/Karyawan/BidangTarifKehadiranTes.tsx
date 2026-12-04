import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it } from 'vitest';

import type { DasarGaji, SatuanTarif, SiklusGaji } from '@/Tipe/Karyawan';

import BidangTarifKehadiran, {
    BersihkanMasukanPersen,
    JelaskanUpahSejam,
    type JenisTarifKehadiran,
} from './BidangTarifKehadiran';

afterEach(cleanup);

/** Pembungkus berkeadaan seperti formulir: ganti satuan mengosongkan nilai. */
function Uji({
    jenis,
    siklus = 'Bulanan',
    dasar = 'Tetap',
}: {
    jenis: JenisTarifKehadiran;
    siklus?: SiklusGaji;
    dasar?: DasarGaji;
}) {
    const [satuan, AturSatuan] = useState<SatuanTarif>('Nominal');
    const [nilai, AturNilai] = useState('15000');

    return (
        <>
            <BidangTarifKehadiran
                jenis={jenis}
                satuan={satuan}
                nilai={nilai}
                siklusGaji={siklus}
                dasarGaji={dasar}
                saatBerubah={AturNilai}
                saatBerubahSatuan={(baru) => {
                    AturSatuan(baru);
                    AturNilai('');
                }}
            />
            <output data-testid="hasil">{`${satuan}:${nilai}`}</output>
        </>
    );
}

describe('BidangTarifKehadiran (D-358)', () => {
    it('rupiah bawaan, pindah ke persen mengosongkan nilai dan menjelaskan dasar upahnya', () => {
        render(<Uji jenis="Lembur" />);

        expect(screen.getByLabelText('Tarif lembur per jam (opsional)')).not.toBeNull();
        expect(screen.getByText(/Kosong = lembur tidak dibayar otomatis/)).not.toBeNull();

        fireEvent.click(screen.getByRole('radio', { name: 'Persen' }));

        expect(screen.getByTestId('hasil').textContent).toBe('Persen:');
        expect(screen.getByText(/Persen dari upah sejam \(gaji bulanan ÷ 173\)/)).not.toBeNull();

        fireEvent.change(screen.getByLabelText('Tarif lembur per jam dalam persen'), { target: { value: '150,5' } });

        expect(screen.getByTestId('hasil').textContent).toBe('Persen:150.5');
    });

    it('keterangan potongan persen menyebut upah per menit dan upah sehari', () => {
        render(
            <>
                <Uji jenis="Terlambat" siklus="Mingguan" />
                <Uji jenis="TidakMasuk" />
            </>,
        );
        for (const tombol of screen.getAllByRole('radio', { name: 'Persen' })) {
            fireEvent.click(tombol);
        }

        expect(screen.getByText(/upah per menit \(upah sejam ÷ 60, gaji mingguan ÷ 40\)/)).not.toBeNull();
        expect(screen.getByText(/gaji pokok ÷ hari berjadwal di periode rekap/)).not.toBeNull();
    });

    it('dasar upah sejam sama dengan server dan masukan persen dibersihkan tanpa number', () => {
        expect(JelaskanUpahSejam('Bulanan', 'Tetap')).toBe('gaji bulanan ÷ 173');
        expect(JelaskanUpahSejam('Mingguan', 'Tetap')).toBe('gaji mingguan ÷ 40');
        expect(JelaskanUpahSejam('Bulanan', 'PerHariMasuk')).toBe('upah harian × 25 ÷ 173');
        expect(BersihkanMasukanPersen('12,5 %')).toBe('12.5');
        expect(BersihkanMasukanPersen('0.333')).toBe('0.33');
        expect(BersihkanMasukanPersen('12345')).toBe('1234');
        expect(BersihkanMasukanPersen('abc')).toBe('');
    });
});
