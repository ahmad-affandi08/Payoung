import { cleanup, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanSlipGajiSaya from '@/Halaman/Kelola/SlipGaji/Saya';
import HalamanSlipAbsen from '@/Halaman/Kelola/Absen/Slip';
import { AturHalamanUji, RenderUji } from '@/Komponen/Katalog/TiruanInertia';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/* D-379: slip gaji milik sendiri dari menu akun, untuk karyawan berakun yang tidak ikut absensi. */
describe('Slip gaji saya (D-379)', () => {
    beforeEach(() => AturHalamanUji({}, '/kelola/slip-gaji'));
    afterEach(() => cleanup());

    it('daftar slip dibayar membuka slip di /kelola/slip-gaji/{rekap}, kosong = kalimat kapan muncul', () => {
        RenderUji(
            <HalamanSlipGajiSaya
                NamaKaryawan="Dimas Prasetyo"
                Slip={[
                    {
                        UuidRekap: 'R1',
                        LabelPeriode: 'November 2026',
                        TanggalBayar: '2026-11-30',
                        Bersih: '6250000.00',
                    },
                ]}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: 'Slip gaji saya' })).toBeTruthy();
        const tautan = screen.getByRole('link', { name: /November 2026/ });
        expect(tautan.getAttribute('href')).toBe('/kelola/slip-gaji/R1');
        expect(tautan.textContent).toContain('Rp 6.250.000');
        cleanup();

        RenderUji(<HalamanSlipGajiSaya NamaKaryawan="Dimas Prasetyo" Slip={[]} />);
        expect(screen.getByText('Belum ada slip. Slip muncul di sini setelah gaji dibayar.')).toBeTruthy();
    });

    it('slip yang dibuka dari menu akun kembali ke daftar slip, bukan ke halaman Absen', () => {
        RenderUji(
            <HalamanSlipAbsen
                Rekap={{
                    Uuid: 'R1',
                    Periode: '2026-11',
                    LabelPeriode: 'November 2026',
                    Status: 'Dibayar',
                    TanggalBayar: '2026-11-30',
                }}
                Baris={[]}
                Usaha={{ Nama: 'Kedai Kopi Senja', Npwp: null }}
                Kop={{}}
                UnduhPdf="?format=pdf"
                AlamatKembali="/kelola/slip-gaji"
                LabelKembali="Kembali ke slip gaji saya"
            />,
        );
        expect(screen.getByRole('link', { name: 'Kembali ke slip gaji saya' }).getAttribute('href')).toBe(
            '/kelola/slip-gaji',
        );
    });
});
