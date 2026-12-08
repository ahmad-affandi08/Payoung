import { describe, expect, it } from 'vitest';

import { FormatPersen, KalimatTarif } from '@/Fitur/Karyawan/LabelBpjs';
import { FormatRupiah } from '@/Pustaka/Format';

describe('label BPJS (D-380)', () => {
    it('persen tanpa nol berlebih, koma desimal', () => {
        expect(FormatPersen('4.000000')).toBe('4%');
        expect(FormatPersen('3.700000')).toBe('3,7%');
        expect(FormatPersen('0.24')).toBe('0,24%');
    });

    it('kalimat tarif: bagian karyawan hanya bila ada, batas upah bila ada', () => {
        expect(
            KalimatTarif({ PersenPemberiKerja: '4', PersenPekerja: '1', BatasUpah: '12000000.00' }, FormatRupiah),
        ).toBe('Usaha 4% + karyawan 1%, upah maks Rp 12.000.000');
        expect(
            KalimatTarif({ PersenPemberiKerja: '0.300000', PersenPekerja: '0.000000', BatasUpah: null }, FormatRupiah),
        ).toBe('Usaha 0,3%');
    });
});
