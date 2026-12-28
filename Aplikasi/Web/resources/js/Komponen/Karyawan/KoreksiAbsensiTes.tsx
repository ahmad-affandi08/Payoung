import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanAbsensi, { RapikanJamKetik } from '@/Halaman/Kelola/Karyawan/Absensi';
import { AturHalamanUji, kirimanForm, RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import { BuatHasilTabel } from '@/Komponen/Persediaan/DataUjiPersediaan';
import type { BarisAbsensi, ShiftKaryawan } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

const Outlet = { Uuid: '01J9OTL0000000000000000001', Nama: 'Kopi Senja Solo Baru' };
const Karyawan = { Uuid: '01J9KRY0000000000000000001', Nama: 'Rina Wulandari Kusumaningrum' };

function BarisUji(ubah: Partial<BarisAbsensi> = {}): BarisAbsensi {
    return {
        Uuid: '01J9ABS0000000000000000001',
        TanggalBisnis: '2026-09-30',
        UuidKaryawan: Karyawan.Uuid,
        NamaKaryawan: Karyawan.Nama,
        NamaOutlet: Outlet.Nama,
        TanggalMasuk: '2026-09-30',
        JamMasuk: '20:00',
        JamKeluar: '02:30',
        KeluarBeda: true,
        DurasiMenit: 390,
        Jadwal: null,
        TerlambatMenit: 0,
        PulangCepatMenit: 0,
        LemburMenit: 0,
        DiluarJadwal: false,
        PerluDicek: false,
        KeluarOtomatis: false,
        CatatanPeriksa: null,
        Status: 'TanpaJadwal',
        LabelStatus: 'Tanpa jadwal',
        AdaSwafotoMasuk: false,
        AdaSwafotoKeluar: false,
        Sumber: 'Pos',
        Dikoreksi: false,
        AlasanKoreksi: null,
        JarakMasukMeter: null,
        JarakKeluarMeter: null,
        KemiripanWajahMasuk: null,
        KemiripanWajahKeluar: null,
        ...ubah,
    };
}

function Render(baris: BarisAbsensi[]) {
    RenderUji(
        <HalamanAbsensi Absensi={BuatHasilTabel(baris)} OpsiKaryawan={[Karyawan]} OpsiOutlet={[Outlet]} BolehKoreksi />,
    );
}

describe('Koreksi absensi (F-18, v3.34)', () => {
    beforeEach(() => {
        AturHalamanUji({}, '/kelola/karyawan/absensi');
        window.history.replaceState({}, '', '/kelola/karyawan/absensi');
    });
    afterEach(() => cleanup());

    it('merapikan jam ketikan 4 angka', () => {
        expect(RapikanJamKetik('0830')).toBe('08:30');
        expect(RapikanJamKetik(' 08:30 ')).toBe('08:30');
        expect(RapikanJamKetik('083')).toBe('083');
    });

    it('absensi manual & dikoreksi diberi tanda beserta alasannya', () => {
        Render([
            BarisUji({ Sumber: 'Manual', Dikoreksi: true, AlasanKoreksi: 'Lupa absen, HP kasir mati' }),
            BarisUji({ Uuid: '01J9ABS0000000000000000002', Dikoreksi: true, AlasanKoreksi: 'Salah tekan' }),
        ]);
        expect(screen.getAllByText('Dicatat manual: Lupa absen, HP kasir mati').length).toBeGreaterThan(0);
        expect(screen.getAllByText('Dikoreksi: Salah tekan').length).toBeGreaterThan(0);
    });

    it('di HP jam masuk dan swafoto masuk ikut tampil, bukan hanya jam keluar', () => {
        const MatchMediaAsli = window.matchMedia;
        window.matchMedia = (kueri: string) => ({ ...MatchMediaAsli(kueri), matches: kueri.startsWith('(max-width') });
        try {
            Render([BarisUji({ AdaSwafotoMasuk: true, AdaSwafotoKeluar: true })]);
            const baris = within(screen.getByText(Karyawan.Nama).closest('li') as HTMLElement);
            expect(baris.getByText('Masuk')).toBeTruthy();
            expect(baris.getByText('20:00')).toBeTruthy();
            expect(baris.getByText('Swafoto masuk')).toBeTruthy();
            expect(baris.getByText('Swafoto keluar')).toBeTruthy();
        } finally {
            window.matchMedia = MatchMediaAsli;
        }
    });

    it('catat absensi terlewat: outlet tunggal terisi otomatis, kirim ke POST /kelola/karyawan/absensi', () => {
        Render([]);
        fireEvent.click(screen.getByRole('button', { name: 'Catat absensi terlewat' }));
        const dialog = screen.getByRole('dialog', { name: 'Catat absensi terlewat' });
        fireEvent.change(within(dialog).getByRole('textbox', { name: /Jam masuk/ }), { target: { value: '0800' } });
        fireEvent.change(within(dialog).getByLabelText(/^Alasan/), { target: { value: 'Lupa absen pagi' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Simpan absensi' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'post',
            url: '/kelola/karyawan/absensi',
            data: { Outlet: Outlet.Uuid, JamMasuk: '08:00', JamKeluar: '', Alasan: 'Lupa absen pagi' },
        });
    });

    it('koreksi jam dari aksi baris: terisi jam lama & tanggal bisnis, kirim PUT', () => {
        Render([BarisUji()]);
        const [tombolAksi] = screen.getAllByRole('button', { name: `Aksi absensi ${Karyawan.Nama} 30 Sep 2026` });
        expect(tombolAksi).toBeTruthy();
        fireEvent.keyDown(tombolAksi as HTMLElement, { key: 'Enter' });
        fireEvent.click(screen.getByRole('menuitem', { name: 'Koreksi jam' }));
        const dialog = screen.getByRole('dialog', { name: `Koreksi absensi ${Karyawan.Nama}` });
        expect((within(dialog).getByRole('textbox', { name: /Jam masuk/ }) as HTMLInputElement).value).toBe('20:00');
        fireEvent.change(within(dialog).getByRole('textbox', { name: /Jam keluar/ }), { target: { value: '0300' } });
        fireEvent.change(within(dialog).getByLabelText(/^Alasan/), { target: { value: 'Kasir lupa absen keluar' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Simpan koreksi' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            url: '/kelola/karyawan/absensi/01J9ABS0000000000000000001',
            data: { Tanggal: '2026-09-30', JamMasuk: '20:00', JamKeluar: '03:00', KeluarHariBerikutnya: true },
        });
    });

    describe('shift dari jadwal kerja (D-458)', () => {
        afterEach(() => vi.unstubAllGlobals());

        function TiruShift(perTanggal: Record<string, ShiftKaryawan[]>) {
            const Ambil = vi.fn((alamat: string) => {
                const tanggal = new URL(alamat, 'http://localhost').searchParams.get('tanggal') ?? '';

                return Promise.resolve(new Response(JSON.stringify({ Shift: perTanggal[tanggal] ?? [] })));
            });
            vi.stubGlobal('fetch', Ambil);

            return Ambil;
        }

        function BukaKoreksi(baris: Partial<BarisAbsensi> = {}) {
            Render([BarisUji(baris)]);
            const [tombolAksi] = screen.getAllByRole('button', { name: /^Aksi absensi/ });
            fireEvent.keyDown(tombolAksi as HTMLElement, { key: 'Enter' });
            fireEvent.click(screen.getByRole('menuitem', { name: 'Koreksi jam' }));

            return within(screen.getByRole('dialog', { name: /^Koreksi absensi/ }));
        }

        it('tampil sebagai isian terkunci, semua shift hari itu, tanpa mengisi jam absen', async () => {
            const Ambil = TiruShift({
                '2026-09-30': [
                    { Nama: 'Pagi', Jam: '07:00–11:00', NamaOutlet: Outlet.Nama },
                    { Nama: null, Jam: '16:00–21:00', NamaOutlet: Outlet.Nama },
                ],
            });
            const dialog = BukaKoreksi();
            const shift = (await dialog.findByLabelText('Shift 1')) as HTMLInputElement;

            expect(shift.value).toBe('Pagi | 07:00–11:00');
            expect((dialog.getByLabelText('Shift 2') as HTMLInputElement).value).toBe('16:00–21:00');
            expect(shift.disabled).toBe(true);
            expect(dialog.getAllByText('Dari jadwal kerja, tidak bisa diubah.')).toHaveLength(2);
            expect((dialog.getByRole('textbox', { name: /Jam masuk/ }) as HTMLInputElement).value).toBe('20:00');
            expect(String(Ambil.mock.calls[0]?.[0])).toBe(
                `/kelola/karyawan/absensi/shift?karyawan=${Karyawan.Uuid}&tanggal=2026-09-30`,
            );
        });

        it('shift di outlet lain menyebut nama outletnya', async () => {
            TiruShift({ '2026-09-30': [{ Nama: 'Pagi', Jam: '07:00–15:00', NamaOutlet: 'Kopi Senja Manahan' }] });
            const dialog = BukaKoreksi();

            expect(await dialog.findByText('Jadwal kerja di Kopi Senja Manahan, tidak bisa diubah.')).toBeTruthy();
            expect((dialog.getByLabelText('Shift') as HTMLInputElement).value).toBe('Pagi | 07:00–15:00');
        });

        it('tidak tampil bila tanggal itu tanpa shift', async () => {
            const Ambil = TiruShift({});
            const dialog = BukaKoreksi();
            await vi.waitFor(() => expect(Ambil).toHaveBeenCalled());
            await new Promise((lanjut) => setTimeout(lanjut, 30));

            expect(dialog.queryByLabelText(/^Shift/)).toBeNull();
        });

        it('shift tidak diminta sebelum karyawan dipilih', () => {
            const Ambil = TiruShift({});
            Render([]);
            fireEvent.click(screen.getByRole('button', { name: 'Catat absensi terlewat' }));

            expect(Ambil).not.toHaveBeenCalled();
        });
    });
});
