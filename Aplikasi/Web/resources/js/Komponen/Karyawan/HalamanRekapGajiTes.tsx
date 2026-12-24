import { cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanRekapGaji from '@/Halaman/Kelola/Karyawan/Gaji';
import HalamanDetailRekapGaji from '@/Halaman/Kelola/Karyawan/DetailGaji';
import { AturHalamanUji, kirimanForm, RenderUji, tiruanRouter } from '@/Komponen/Katalog/TiruanInertia';
import { BuatHasilTabel } from '@/Komponen/Persediaan/DataUjiPersediaan';
import { BukaMenu } from '@/Pengujian/InteraksiRadix';
import type { BarisGajiKaryawan, BarisRekapGaji, PropsDaftarRekapGaji, PropsDetailRekapGaji } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

const rekap: BarisRekapGaji = {
    Uuid: 'R1',
    Periode: '2026-10',
    LabelPeriode: 'Oktober 2026',
    Siklus: 'Bulanan',
    LabelSiklus: 'Bulanan',
    TanggalMulai: '2026-10-01',
    TanggalSelesai: '2026-10-31',
    JumlahHari: 31,
    Status: 'Draf',
    LabelStatus: 'Draf',
    TotalKotor: '4500000.00',
    TotalPotongan: '850000.00',
    TotalBersih: '3650000.00',
    TanggalBayar: null,
};

const baris: BarisGajiKaryawan = {
    UuidKaryawan: 'KR1',
    Nama: 'Dewi Junior',
    Jabatan: 'Terapis',
    LabelPeriode: 'Oktober 2026',
    GajiPokok: '1000000.00',
    UpahHarian: null,
    HariMasuk: null,
    HariProrata: null,
    Tunjangan: '0.00',
    RincianTunjangan: [],
    BpjsPekerja: '0.00',
    BpjsPemberiKerja: '0.00',
    RincianBpjs: [],
    Komisi: '0.00',
    Tambahan: '500000.00',
    LemburMenit: 0,
    Lembur: '0.00',
    TerlambatMenit: 0,
    PotonganTerlambat: '0.00',
    HariTidakMasuk: 0,
    PotonganTidakMasuk: '0.00',
    Kotor: '1500000.00',
    PotonganKasbon: '800000.00',
    PotonganLain: '50000.00',
    Bersih: '650000.00',
    Catatan: 'Lembur 5 hari',
    SisaKasbon: '1300000.00',
};

const usulanMingguan: PropsDaftarRekapGaji['UsulanMingguan'] = {
    Usulan: '2026-10-19',
    UsulanSelesai: '2026-10-25',
    LabelUsulan: '19–25 Oktober 2026',
    JumlahKaryawan: 0,
    SudahLewat: false,
};

function PropsDetail(status: BarisRekapGaji['Status'] = 'Draf', setujui = true): PropsDetailRekapGaji {
    return {
        Rekap: {
            ...rekap,
            Status: status,
            LabelStatus: status,
            AkunKasBank: null,
            AkunBeban: null,
            Jurnal: status === 'Dibayar' ? { Uuid: 'J1', Nomor: 'JU-2610-0001' } : null,
            DisetujuiOleh: null,
            DisetujuiPada: null,
        },
        Baris: [baris],
        OpsiAkunKasBank: [{ Uuid: 'A1', Kode: '1-1100', Nama: '1-1100 Kas Outlet' }],
        OpsiAkunBeban: [
            { Uuid: 'B0', Kode: '6-0100', Nama: '6-0100 Beban Sewa' },
            { Uuid: 'B1', Kode: '6-1000', Nama: '6-1000 Beban Gaji & Komisi' },
        ],
        Izin: { Setujui: setujui },
    };
}

const opsiKaryawan: PropsDaftarRekapGaji['OpsiKaryawan'] = [
    { Uuid: 'K1', Nama: 'Intan', Siklus: 'Bulanan', TanggalBerhenti: '2026-09-23' },
    { Uuid: 'K2', Nama: 'Panji', Siklus: 'Bulanan', TanggalBerhenti: null },
    { Uuid: 'K3', Nama: 'Sudah lama berhenti', Siklus: 'Bulanan', TanggalBerhenti: '2026-08-01' },
    { Uuid: 'K4', Nama: 'Orang mingguan', Siklus: 'Mingguan', TanggalBerhenti: null },
];

describe('Rekap gaji (F-18 bagian 3)', () => {
    beforeEach(() => AturHalamanUji({}, '/kelola/karyawan/gaji'));
    afterEach(() => cleanup());

    it('daftar: buat rekap bulanan mengirim rentang tanggal usulan (D-439)', () => {
        RenderUji(
            <HalamanRekapGaji
                Rekap={BuatHasilTabel([rekap])}
                UsulanBulanan={{ Dari: '2026-09-20', Sampai: '2026-10-19' }}
                OpsiStatus={[
                    { Nilai: 'Draf', Label: 'Draf' },
                    { Nilai: 'Dibayar', Label: 'Dibayar' },
                ]}
                OpsiSiklus={[
                    { Nilai: 'Bulanan', Label: 'Bulanan' },
                    { Nilai: 'Mingguan', Label: 'Mingguan' },
                ]}
                OpsiKaryawan={opsiKaryawan}
                UsulanMingguan={usulanMingguan}
            />,
        );
        expect(screen.getAllByText('Oktober 2026').length).toBeGreaterThan(0);
        fireEvent.click(screen.getByRole('button', { name: 'Buat rekap gaji' }));
        fireEvent.click(screen.getByRole('button', { name: 'Buat draf' }));
        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'post',
            url: '/kelola/karyawan/gaji',
            data: { Siklus: 'Bulanan', Dari: '2026-09-20', Sampai: '2026-10-19', Karyawan: [] },
        });
    });

    it('daftar: rekap untuk karyawan tertentu wajib memilih, dan daftarnya mengikuti siklus dan tanggal (D-454)', () => {
        RenderUji(
            <HalamanRekapGaji
                Rekap={BuatHasilTabel([{ ...rekap, LabelKaryawan: 'Panji' }])}
                UsulanBulanan={{ Dari: '2026-09-20', Sampai: '2026-10-19' }}
                OpsiStatus={[{ Nilai: 'Draf', Label: 'Draf' }]}
                OpsiSiklus={[{ Nilai: 'Bulanan', Label: 'Bulanan' }]}
                OpsiKaryawan={opsiKaryawan}
                UsulanMingguan={usulanMingguan}
            />,
        );
        expect(screen.getAllByText('Panji').length).toBeGreaterThan(0);
        fireEvent.click(screen.getByRole('button', { name: 'Buat rekap gaji' }));
        fireEvent.click(screen.getByRole('combobox', { name: /Karyawan/ }));
        fireEvent.click(screen.getByRole('option', { name: 'Pilih karyawan tertentu' }));
        expect(screen.getAllByRole('checkbox')).toHaveLength(2);

        const sebelum = kirimanForm.length;
        fireEvent.click(screen.getByRole('button', { name: 'Buat draf' }));
        expect(screen.getByText('Pilih minimal satu karyawan.')).toBeTruthy();
        expect(kirimanForm.length).toBe(sebelum);

        fireEvent.click(screen.getByRole('checkbox', { name: /Intan \(berhenti/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Buat draf' }));
        expect(kirimanForm.at(-1)).toMatchObject({ data: { Siklus: 'Bulanan', Karyawan: ['K1'] } });
    });

    it('daftar: pilih siklus mingguan mengirim tanggal mulai usulan. Pengingat tampil bila rentang sudah lewat (D-219)', () => {
        const props = {
            UsulanBulanan: { Dari: '2026-10-01', Sampai: '2026-10-31' },
            OpsiStatus: [{ Nilai: 'Draf' as const, Label: 'Draf' }],
            OpsiSiklus: [
                { Nilai: 'Bulanan' as const, Label: 'Bulanan' },
                { Nilai: 'Mingguan' as const, Label: 'Mingguan' },
            ],
            OpsiKaryawan: opsiKaryawan,
            UsulanMingguan: { ...usulanMingguan, JumlahKaryawan: 3, SudahLewat: true },
        };
        RenderUji(<HalamanRekapGaji Rekap={BuatHasilTabel([rekap])} {...props} />);
        expect(screen.getByText(/Rekap gaji mingguan 19–25 Oktober 2026 untuk 3 karyawan/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Buat rekap gaji' }));
        fireEvent.click(screen.getByRole('combobox', { name: /Siklus gaji/ }));
        fireEvent.click(screen.getByRole('option', { name: 'Mingguan' }));
        fireEvent.click(screen.getByRole('button', { name: 'Buat draf' }));
        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'post',
            url: '/kelola/karyawan/gaji',
            data: { Siklus: 'Mingguan', Dari: '2026-10-19', Sampai: '2026-10-25', Karyawan: [] },
        });
    });

    it('draf upah harian: hari masuk tampil di baris dan dikirim saat diubah (D-219)', () => {
        const harian: BarisGajiKaryawan = { ...baris, GajiPokok: '450000.00', UpahHarian: '75000.00', HariMasuk: 6 };
        const props = PropsDetail();
        RenderUji(
            <HalamanDetailRekapGaji
                {...props}
                Rekap={{
                    ...props.Rekap,
                    Siklus: 'Mingguan',
                    LabelSiklus: 'Mingguan',
                    LabelPeriode: '19–25 Oktober 2026',
                    JumlahHari: 7,
                }}
                Baris={[harian]}
            />,
        );
        expect(screen.getByText('6 hari × Rp 75.000')).toBeTruthy();
        BukaMenu(screen.getAllByRole('button', { name: /Aksi gaji Dewi Junior/ })[0] as HTMLElement);
        fireEvent.click(screen.getByRole('menuitem', { name: 'Ubah tambahan & potongan' }));
        fireEvent.change(screen.getByRole('textbox', { name: /Hari masuk/ }), { target: { value: '5' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan gaji' }));
        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            url: '/kelola/karyawan/gaji/R1/baris/KR1',
            data: { HariMasuk: '5' },
        });
    });

    it('D-376 draf: tanpa tombol bayar. Penyetuju melihat Setujui rekap, yang lain diberi tahu menunggu persetujuan', () => {
        RenderUji(<HalamanDetailRekapGaji {...PropsDetail('Draf')} />);
        expect(screen.queryByRole('button', { name: 'Bayar gaji' })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Setujui rekap' }));
        expect(screen.getByText(/gaji bersih Rp 3\.650\.000/)).toBeTruthy();
        fireEvent.click(screen.getAllByRole('button', { name: 'Setujui rekap' }).at(-1) as HTMLElement);
        expect(tiruanRouter.post).toHaveBeenLastCalledWith('/kelola/karyawan/gaji/R1/setujui', {}, expect.anything());
        cleanup();

        RenderUji(<HalamanDetailRekapGaji {...PropsDetail('Draf', false)} />);
        expect(screen.queryByRole('button', { name: 'Setujui rekap' })).toBeNull();
        expect(screen.getByText(/Menunggu persetujuan Pemilik atau Admin/)).toBeTruthy();
    });

    it('D-376 disetujui: terkunci (tanpa ubah baris & hapus), bisa dibayar atau dikembalikan ke draf', () => {
        RenderUji(<HalamanDetailRekapGaji {...PropsDetail('Disetujui')} />);
        expect(screen.getByRole('button', { name: 'Bayar gaji' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Hapus draf' })).toBeNull();
        BukaMenu(screen.getAllByRole('button', { name: /Aksi gaji Dewi Junior/ })[0] as HTMLElement);
        expect(screen.queryByRole('menuitem', { name: 'Ubah tambahan & potongan' })).toBeNull();
    });

    it('D-440: hari masuk dan jam lembur tampil, dan jam lembur dikirim sebagai menit', () => {
        RenderUji(
            <HalamanDetailRekapGaji {...PropsDetail()} Baris={[{ ...baris, HariMasuk: 17, LemburMenit: 129 }]} />,
        );
        expect(screen.getByText('17 hari')).toBeTruthy();
        expect(screen.getByText('2 jam 9 menit')).toBeTruthy();
        BukaMenu(screen.getAllByRole('button', { name: /Aksi gaji Dewi Junior/ })[0] as HTMLElement);
        fireEvent.click(screen.getByRole('menuitem', { name: 'Ubah tambahan & potongan' }));
        fireEvent.change(screen.getByRole('textbox', { name: /Lembur \(jam\)/ }), { target: { value: '5' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan gaji' }));
        expect(kirimanForm.at(-1)).toMatchObject({ data: { LemburMenit: 309, HariMasuk: '' } });
    });

    it('draf: ubah baris mengirim nilai tanpa desimal nol. Bayar memilih akun beban gaji 6-1000', () => {
        RenderUji(<HalamanDetailRekapGaji {...PropsDetail()} />);
        BukaMenu(screen.getAllByRole('button', { name: /Aksi gaji Dewi Junior/ })[0] as HTMLElement);
        fireEvent.click(screen.getByRole('menuitem', { name: 'Ubah tambahan & potongan' }));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan gaji' }));
        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            url: '/kelola/karyawan/gaji/R1/baris/KR1',
            data: { Tambahan: '500000', PotonganKasbon: '800000', PotonganLain: '50000', Catatan: 'Lembur 5 hari' },
        });
        cleanup();
        RenderUji(<HalamanDetailRekapGaji {...PropsDetail('Disetujui')} />);
        fireEvent.click(screen.getByRole('button', { name: 'Bayar gaji' }));
        fireEvent.click(screen.getByRole('button', { name: 'Bayar dan jurnal' }));
        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'post',
            url: '/kelola/karyawan/gaji/R1/bayar',
            data: { AkunKasBank: 'A1', AkunBeban: 'B1' },
        });
    });

    it('sudah dibayar: tanpa tombol bayar/hapus & tanpa ubah baris (hanya cetak slip, v3.35). Tautan jurnal tampil', () => {
        RenderUji(<HalamanDetailRekapGaji {...PropsDetail('Dibayar')} />);
        expect(screen.queryByRole('button', { name: 'Bayar gaji' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Hapus draf' })).toBeNull();
        const [aksi] = screen.getAllByRole('button', { name: /Aksi gaji/ });
        expect(aksi).toBeTruthy();
        fireEvent.keyDown(aksi as HTMLElement, { key: 'Enter' });
        expect(screen.queryByRole('menuitem', { name: 'Ubah tambahan & potongan' })).toBeNull();
        expect(screen.getByRole('menuitem', { name: 'Cetak slip gaji' }).getAttribute('href')).toMatch(
            /\/kelola\/karyawan\/gaji\/.+\/slip\?karyawan=/,
        );
        expect(screen.getByRole('link', { name: 'Cetak semua slip' }).getAttribute('href')).toMatch(/\/slip$/);
        expect(screen.getByRole('link', { name: 'JU-2610-0001' }).getAttribute('href')).toBe(
            '/kelola/akuntansi/jurnal/J1',
        );
    });
});
