import { cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { SusunContohAturan } from '@/Komponen/Karyawan/AturanJadwal';
import HalamanAturanKehadiran from '@/Halaman/Kelola/Karyawan/AturanKehadiran';
import { AturHalamanUji, kirimanForm, RenderUji, TambahPropsHalamanUji } from '@/Komponen/Katalog/TiruanInertia';
import type { PropsAturanKehadiran } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/*
 * F-18 bagian 5 (D-44): halaman Aturan kehadiran. Bawaan longgar; hanya pemegang karyawan.kelola yang bisa menyimpan;
 * peringatan bila WhatsApp belum aktif.
 */

function Props(ubah: Partial<PropsAturanKehadiran> = {}): PropsAturanKehadiran {
    return {
        Aturan: {
            WajibJadwal: false,
            MasukPalingAwalMenit: 60,
            ToleransiTerlambatMenit: 5,
            ToleransiPulangCepatMenit: 5,
            LemburSetelahMenit: 30,
            PengingatShiftAktif: false,
            PengingatShiftMenitSebelum: 30,
            PeringatanPengelolaAktif: false,
            PeringatanPengelolaSetelahMenit: 15,
            SimpanFotoBukti: true,
            TolakDiLuarRadius: false,
            TerimaKeaslianRendah: true,
            TutupOtomatisAktif: true,
            TutupOtomatisSetelahMenit: 300,
            BatasJamMingguan: 40,
            JedaIstirahatMinimalJam: 8,
            JadwalPerluTerbit: false,
            TransaksiPerStafPerJam: null,
            LiburMinimalPerMinggu: 1,
        },
        WhatsappAktif: true,
        Izin: { Kelola: true },
        ...ubah,
    };
}

describe('Aturan kehadiran (F-18 bagian 5)', () => {
    beforeEach(() => {
        AturHalamanUji({}, '/kelola/karyawan/aturan-kehadiran');
        TambahPropsHalamanUji({ WhatsappTersedia: true });
    });
    afterEach(() => cleanup());

    it('menyimpan semua aturan sebagai teks menit. Wajib jadwal dan notifikasi bisa dinyalakan', () => {
        RenderUji(<HalamanAturanKehadiran {...Props()} />);
        fireEvent.click(screen.getByRole('checkbox', { name: 'Wajib punya jadwal kerja untuk absen masuk' }));
        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Beritahu pengelola bila karyawan terlambat atau belum masuk' }),
        );
        fireEvent.change(screen.getByLabelText(/Toleransi terlambat \(menit\)/), { target: { value: '10' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan aturan kehadiran' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            url: '/kelola/karyawan/aturan-kehadiran',
            data: {
                WajibJadwal: true,
                PeringatanPengelolaAktif: true,
                PengingatShiftAktif: false,
                ToleransiTerlambatMenit: '10',
                MasukPalingAwalMenit: '60',
            },
        });
    });

    it('D-250: tutup otomatis absensi yang lupa keluar bisa dimatikan dan batas tunggunya diubah', () => {
        RenderUji(<HalamanAturanKehadiran {...Props()} />);

        expect(
            screen
                .getByRole('checkbox', { name: 'Tutup otomatis absensi yang lupa keluar' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        fireEvent.change(screen.getByLabelText(/Tunggu setelah jam selesai \(menit\)/), { target: { value: '90' } });
        fireEvent.click(screen.getByRole('checkbox', { name: 'Tutup otomatis absensi yang lupa keluar' }));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan aturan kehadiran' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            data: { TutupOtomatisAktif: false, TutupOtomatisSetelahMenit: '90' },
        });
    });

    it('D-361: aturan jadwal per kelompok, saklar Aktif per aturan, satuan di kotak, contoh dampak, dan cara terbit', () => {
        RenderUji(<HalamanAturanKehadiran {...Props()} />);

        expect(screen.getByRole('region', { name: 'Batas wajar untuk karyawan' })).toBeTruthy();
        expect(screen.getByRole('region', { name: 'Saran dari penjualan' })).toBeTruthy();
        expect(screen.getByText('Contoh: 6 hari x 8 jam = 48 jam seminggu diberi tanda.')).toBeTruthy();

        // Mati = tanpa batas (dikirim kosong), nyala = nilai awal yang bisa diubah.
        fireEvent.click(screen.getByRole('switch', { name: 'Batasi jam kerja seminggu' }));
        expect(screen.queryByText(/48 jam seminggu/)).toBeNull();
        fireEvent.change(screen.getByLabelText('Istirahat paling sedikit'), { target: { value: '10' } });
        expect(screen.getByText('Contoh: pulang 23.00, paling cepat masuk lagi 09.00 tanpa tanda.')).toBeTruthy();
        fireEvent.click(screen.getByRole('switch', { name: 'Sarankan jumlah karyawan per jam' }));
        fireEvent.change(screen.getByLabelText('Satu karyawan melayani'), { target: { value: '15x' } });
        expect(screen.getByText('Contoh: jam ramai 40 pembeli, disarankan 3 karyawan.')).toBeTruthy();
        fireEvent.click(screen.getByRole('radio', { name: /Draf dulu, lalu terbitkan/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan aturan kehadiran' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'put',
            data: {
                BatasJamMingguan: '',
                JedaIstirahatMinimalJam: '10',
                TransaksiPerStafPerJam: '15',
                JadwalPerluTerbit: true,
            },
        });
    });

    it('D-361: contoh dampak aturan dihitung dari angka yang diisi, angka tidak sah = tanpa contoh', () => {
        expect(SusunContohAturan('BatasJamMingguan', '48')).toBe(
            'Contoh: 6 hari x 8 jam = 48 jam seminggu masih aman.',
        );
        expect(SusunContohAturan('JedaIstirahatMinimalJam', '8')).toBe(
            'Contoh: pulang 23.00, paling cepat masuk lagi 07.00 tanpa tanda.',
        );
        expect(SusunContohAturan('LiburMinimalPerMinggu', '1')).toBe(
            'Contoh: karyawan paling banyak masuk 6 hari seminggu, yang ke-7 diberi tanda.',
        );
        expect(SusunContohAturan('TransaksiPerStafPerJam', '0')).toBe('');
        expect(SusunContohAturan('TransaksiPerStafPerJam', '')).toBe('');
    });

    it('v7.258: panel kalibrasi wajah ada di halaman ini untuk pemegang karyawan.kelola saja', () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => new Promise<Response>(() => undefined)),
        );
        RenderUji(<HalamanAturanKehadiran {...Props()} />);
        expect(screen.getByRole('region', { name: 'Kalibrasi pencocokan wajah' })).toBeTruthy();

        cleanup();
        RenderUji(<HalamanAturanKehadiran {...Props({ Izin: { Kelola: false } })} />);
        expect(screen.queryByRole('region', { name: 'Kalibrasi pencocokan wajah' })).toBeNull();
        vi.unstubAllGlobals();
    });

    it('isian menit hanya menerima angka', () => {
        RenderUji(<HalamanAturanKehadiran {...Props()} />);
        fireEvent.change(screen.getByLabelText(/Lembur dihitung setelah \(menit\)/), { target: { value: '4a5' } });

        expect((screen.getByLabelText(/Lembur dihitung setelah \(menit\)/) as HTMLInputElement).value).toBe('45');
    });

    it('tanpa izin ubah: bisa dibaca, tanpa tombol simpan, isian dikunci', () => {
        RenderUji(<HalamanAturanKehadiran {...Props({ Izin: { Kelola: false } })} />);

        expect(screen.getByText('Hanya bisa melihat')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Simpan aturan kehadiran' })).toBeNull();
        expect((screen.getByLabelText(/Toleransi terlambat \(menit\)/) as HTMLInputElement).disabled).toBe(true);
    });

    it('D-299: panel Notifikasi WhatsApp hilang total bila layanan WhatsApp tidak tersedia, ada bila tersedia', () => {
        TambahPropsHalamanUji({ WhatsappTersedia: false });
        const { unmount: Tutup } = RenderUji(<HalamanAturanKehadiran {...Props()} />);

        expect(screen.queryByText('Notifikasi WhatsApp')).toBeNull();
        expect(screen.queryByRole('checkbox', { name: 'Ingatkan karyawan sebelum shift dimulai' })).toBeNull();
        expect(
            screen.queryByRole('checkbox', { name: 'Beritahu pengelola bila karyawan terlambat atau belum masuk' }),
        ).toBeNull();
        expect(screen.queryByText(/pengingat WhatsApp/)).toBeNull();
        expect(screen.getByRole('checkbox', { name: 'Tutup otomatis absensi yang lupa keluar' })).toBeTruthy();
        Tutup();

        TambahPropsHalamanUji({ WhatsappTersedia: true });
        RenderUji(<HalamanAturanKehadiran {...Props()} />);

        expect(screen.getByText('Notifikasi WhatsApp')).toBeTruthy();
        expect(screen.getByRole('checkbox', { name: 'Ingatkan karyawan sebelum shift dimulai' })).toBeTruthy();
    });

    it('WhatsApp belum aktif: pengaturan tetap bisa disimpan tetapi ada peringatan', () => {
        RenderUji(<HalamanAturanKehadiran {...Props({ WhatsappAktif: false })} />);

        expect(screen.getByText('WhatsApp belum aktif untuk usaha ini')).toBeTruthy();
    });
});
