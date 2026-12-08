import { cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanAturanGaji from '@/Halaman/Kelola/Karyawan/AturanGaji';
import { AturHalamanUji, kirimanForm, RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import type { PropsAturanGaji } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/* D-380: aturan gaji usaha, iuran BPJS bawaan mati. */
const tarifUmum = {
    Kesehatan: { PersenPemberiKerja: '4.000000', PersenPekerja: '1.000000', BatasUpah: '12000000.00' },
    Jht: { PersenPemberiKerja: '3.700000', PersenPekerja: '2.000000', BatasUpah: null },
    Jp: { PersenPemberiKerja: '2.000000', PersenPekerja: '1.000000', BatasUpah: '11086300.00' },
    Jkm: { PersenPemberiKerja: '0.300000', PersenPekerja: '0.000000', BatasUpah: null },
};

const props: PropsAturanGaji = {
    Aturan: {
        BpjsKesehatanAktif: false,
        BpjsKetenagakerjaanAktif: false,
        IkutJht: true,
        IkutJp: true,
        TingkatRisikoJkk: 'SangatRendah',
    },
    OpsiRisiko: [
        { Nilai: 'SangatRendah', Label: 'Sangat rendah (toko, kantor, kafe)' },
        { Nilai: 'Tinggi', Label: 'Tinggi' },
    ],
    Tarif: [
        {
            Risiko: 'SangatRendah',
            Tarif: {
                ...tarifUmum,
                Jkk: { PersenPemberiKerja: '0.240000', PersenPekerja: '0.000000', BatasUpah: null },
            },
        },
        {
            Risiko: 'Tinggi',
            Tarif: {
                ...tarifUmum,
                Jkk: { PersenPemberiKerja: '1.270000', PersenPekerja: '0.000000', BatasUpah: null },
            },
        },
    ],
};

describe('Aturan gaji (D-380)', () => {
    beforeEach(() => AturHalamanUji({}, '/kelola/karyawan/aturan-gaji'));
    afterEach(() => cleanup());

    it('bawaan mati, tarif resmi tampil, pilihan JKK/JHT/JP muncul setelah Ketenagakerjaan dinyalakan, simpan mengirim semuanya', () => {
        RenderUji(<HalamanAturanGaji {...props} />);
        expect(screen.getByText('Usaha 4% + karyawan 1%, upah maks Rp 12.000.000')).toBeTruthy();
        expect(screen.getByText('Usaha 0,24%')).toBeTruthy();
        expect(screen.queryByText('Ikut Jaminan Pensiun (JP)')).toBeNull();

        fireEvent.click(screen.getByLabelText('Hitung iuran BPJS Kesehatan'));
        fireEvent.click(screen.getByLabelText('Hitung iuran BPJS Ketenagakerjaan'));
        fireEvent.click(screen.getByLabelText('Ikut Jaminan Pensiun (JP)'));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan aturan gaji' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            url: '/kelola/karyawan/aturan-gaji',
            data: {
                BpjsKesehatanAktif: true,
                BpjsKetenagakerjaanAktif: true,
                IkutJht: true,
                IkutJp: false,
                TingkatRisikoJkk: 'SangatRendah',
            },
        });
    });
});
