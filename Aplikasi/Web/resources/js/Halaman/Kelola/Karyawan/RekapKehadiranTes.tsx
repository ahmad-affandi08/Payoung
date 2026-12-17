import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { AturHalamanUji, RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import type { BarisRekapKehadiran } from '@/Tipe/Karyawan';

import HalamanRekapKehadiran, { FormatHariTanggal } from './RekapKehadiran';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

const intan: BarisRekapKehadiran = {
    Uuid: '01K5KARYAWAN00000000000I1',
    Nama: 'Intan Lenia',
    Jabatan: 'Kasir',
    NamaOutlet: 'Brewland Coffee',
    HariBerjadwal: 16,
    HariHadir: 14,
    KaliTerlambat: 1,
    TerlambatMenit: 25,
    HariTidakMasuk: 1,
    HariCuti: 0,
    JamKerjaMenit: 6000,
    LemburMenit: 0,
    DiluarJadwal: 0,
    PerluDicek: 0,
    Rincian: [
        { Tanggal: '2026-12-04', Jenis: 'Terlambat', Menit: 25, Keterangan: 'Masuk 08.25, Shift 08.00–16.00' },
        { Tanggal: '2026-12-09', Jenis: 'TidakMasuk', Menit: 0, Keterangan: 'Shift 08.00–16.00' },
    ],
};

function Render() {
    return RenderUji(
        <HalamanRekapKehadiran
            Dari="2026-12-01"
            Sampai="2026-12-17"
            UuidOutlet={null}
            Baris={[intan]}
            OpsiOutlet={[]}
        />,
    );
}

beforeEach(() => AturHalamanUji({}, '/kelola/karyawan/rekap-kehadiran'));
afterEach(cleanup);

describe('rekap kehadiran: rincian tanggal', () => {
    it('menulis tanggal kalender lengkap dengan harinya tanpa bergeser zona waktu', () => {
        expect(FormatHariTanggal('2026-12-09')).toMatch(/^Rabu,? 9 Des(?:ember)? 2026$/);
    });

    it('klik "Tidak masuk" membuka tanggal hari yang tidak masuk saja', () => {
        Render();
        fireEvent.click(screen.getByRole('button', { name: /hari tidak masuk, Intan Lenia/i }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByText(/Hari tidak masuk: Intan Lenia/)).toBeTruthy();
        expect(within(dialog).getByText(/9 Des(?:ember)? 2026/)).toBeTruthy();
        expect(within(dialog).queryByText(/4 Des(?:ember)? 2026/)).toBeNull();
    });

    it('klik "Terlambat" membuka tanggal, lama, dan jam masuknya', () => {
        Render();
        fireEvent.click(screen.getByRole('button', { name: /hari terlambat, Intan Lenia/i }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByText(/4 Des(?:ember)? 2026/)).toBeTruthy();
        expect(within(dialog).getByText(/25 m \| Masuk 08\.25/)).toBeTruthy();
    });

    it('angka nol tidak bisa diklik', () => {
        Render();
        expect(screen.queryByRole('button', { name: /lihat tanggal: hari lembur/i })).toBeNull();
        expect(screen.queryByRole('button', { name: /lihat tanggal: absen perlu dicek/i })).toBeNull();
    });
});
