import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import FormulirKaryawan from '@/Komponen/Karyawan/FormulirKaryawan';
import { AturHalamanUji, RenderUji, tiruanRouter } from '@/Komponen/Katalog/TiruanInertia';
import type { BarisKaryawan } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/* D-376: tunjangan tetap & tanggal kerja di formulir ubah karyawan. */
const karyawan: BarisKaryawan = {
    Uuid: '01J9KRY0000000000000000001',
    Nama: 'Ani Lestari',
    Jabatan: 'Kasir',
    LevelStaf: null,
    SiklusGaji: 'Bulanan',
    DasarGaji: 'Tetap',
    GajiPokok: '3100000.00',
    TarifLemburPerJam: null,
    PotonganTerlambatPerMenit: null,
    PotonganTidakMasukPerHari: null,
    SatuanTarifLembur: 'Nominal',
    SatuanPotonganTerlambat: 'Nominal',
    SatuanPotonganTidakMasuk: 'Nominal',
    UuidPengguna: null,
    NamaPengguna: null,
    UuidOutlet: null,
    NamaOutlet: null,
    Status: 'Aktif',
    LabelStatus: 'Aktif',
    IkutAbsensi: false,
    HariLibur: [],
    TanggalMulaiKerja: '2026-10-11',
    TanggalBerhentiKerja: null,
    Tunjangan: [{ Nama: 'Tunjangan jabatan', Dasar: 'Tetap', Jumlah: '310000.00' }],
    IkutBpjsKesehatan: true,
    IkutBpjsKetenagakerjaan: true,
    StatusWajah: null,
};

function Render(k: BarisKaryawan) {
    RenderUji(<FormulirKaryawan karyawan={k} opsiPengguna={[]} opsiOutlet={[]} saatTutup={() => undefined} />);
}

function DataTerkirim(): Record<string, unknown> {
    return tiruanRouter.put.mock.lastCall?.[1] as Record<string, unknown>;
}

describe('Formulir karyawan: tunjangan & tanggal kerja (D-376)', () => {
    beforeEach(() => {
        AturHalamanUji({}, '/kelola/tim');
        tiruanRouter.put.mockClear();
    });
    afterEach(() => cleanup());

    it('tunjangan bisa ditambah dan dihapus, terkirim utuh bersama tanggal mulai kerja', () => {
        Render(karyawan);
        expect(screen.getByText('Mulai kerja (opsional)')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Tambah tunjangan' }));
        const nama = screen.getAllByLabelText(/Nama tunjangan/);
        fireEvent.change(nama[1] as HTMLElement, { target: { value: 'Uang makan' } });
        const baris = (nama[1] as HTMLElement).closest('div.grid') as HTMLElement;
        fireEvent.change(within(baris).getByLabelText(/Jumlah per bulan/), { target: { value: '25000' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan karyawan' }));

        expect(DataTerkirim()).toMatchObject({
            TanggalMulaiKerja: '2026-10-11',
            TanggalBerhentiKerja: null,
            Tunjangan: [
                { Nama: 'Tunjangan jabatan', Dasar: 'Tetap', Jumlah: '310000' },
                { Nama: 'Uang makan', Dasar: 'Tetap', Jumlah: '25000' },
            ],
        });

        fireEvent.click(screen.getByRole('button', { name: 'Hapus tunjangan Tunjangan jabatan' }));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan karyawan' }));
        expect(DataTerkirim()).toMatchObject({ Tunjangan: [{ Nama: 'Uang makan' }] });
    });

    it('pelihat tanpa izin gaji (Tunjangan null): bidang tunjangan tidak tampil dan tidak dikirim', () => {
        Render({ ...karyawan, GajiPokok: null, Tunjangan: null });
        expect(screen.queryByRole('button', { name: 'Tambah tunjangan' })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Simpan karyawan' }));
        expect(DataTerkirim()).not.toHaveProperty('Tunjangan');
    });

    it('D-380: pilihan ikut BPJS hanya tampil untuk saklar usaha yang menyala dan ikut terkirim', () => {
        Render(karyawan);
        expect(screen.queryByText('Ikut BPJS Kesehatan')).toBeNull();
        cleanup();

        RenderUji(
            <FormulirKaryawan
                karyawan={karyawan}
                opsiPengguna={[]}
                opsiOutlet={[]}
                saatTutup={() => undefined}
                bpjsAktif={{ Kesehatan: true, Ketenagakerjaan: false }}
            />,
        );
        expect(screen.queryByText('Ikut BPJS Ketenagakerjaan')).toBeNull();
        fireEvent.click(screen.getByLabelText('Ikut BPJS Kesehatan'));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan karyawan' }));
        expect(DataTerkirim()).toMatchObject({ IkutBpjsKesehatan: false, IkutBpjsKetenagakerjaan: true });
    });
});
