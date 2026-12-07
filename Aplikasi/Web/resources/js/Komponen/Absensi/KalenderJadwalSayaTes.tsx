import { cleanup, fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import KalenderJadwalSaya from '@/Komponen/Absensi/KalenderJadwalSaya';
import { AturHalamanUji, RenderUji, tiruanRouter } from '@/Komponen/Katalog/TiruanInertia';
import type { HariKalender, KalenderJadwal } from '@/Tipe/Karyawan';

const KirimJsonTiruan = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);
vi.mock('@/Pustaka/PermintaanJson', () => ({ KirimJson: KirimJsonTiruan }));

const Pagi = (uuid: string, ubah = {}) => ({
    Uuid: uuid,
    Nama: 'Pagi',
    JamMulai: '08:00',
    JamSelesai: '16:00',
    NamaOutlet: 'Outlet Solo',
    Konfirmasi: null,
    AlasanTolak: null,
    Rekan: [],
    ...ubah,
});

function BuatKalender(): KalenderJadwal {
    const hari: HariKalender[] = Array.from({ length: 31 }, (_, i) => ({
        Tanggal: `2026-12-${String(i + 1).padStart(2, '0')}`,
        LiburTetap: (i + 1) % 7 === 6,
        Cuti: null,
        Status: null,
        Shift: [],
        Absen: [],
        ShiftKosong: [],
    }));
    const Atur = (i: number, ubah: Partial<HariKalender>) => {
        hari[i] = { ...(hari[i] as HariKalender), ...ubah };
    };
    Atur(1, {
        Shift: [Pagi('01JLEWAT000000000000000002')],
        Status: 'Terlambat',
        Absen: [{ JamMasuk: '08:07', JamKeluar: '16:02', TerlambatMenit: 7, DurasiMenit: 475, KeluarOtomatis: false }],
    });
    Atur(7, { Shift: [Pagi('01JKINI0000000000000000008', { Rekan: ['Dimas', 'Sari'] })] });
    Atur(11, {
        Shift: [Pagi('01JDEPAN00000000000000012', { Nama: 'Siang', JamMulai: '14:00', JamSelesai: '22:00' })],
        ShiftKosong: [
            {
                Uuid: '01JKOSONG0000000000000012',
                JamMulai: '08:00',
                JamSelesai: '16:00',
                NamaOutlet: null,
                Status: 'Terbuka',
                Label: 'Terbuka',
            },
        ],
    });
    Atur(23, { Cuti: 'Sakit' });

    return { Bulan: '2026-12', BulanMin: '2025-12', BulanMaks: '2027-03', HariIni: '2026-12-08', Hari: hari };
}

const SaatTukar = vi.fn();

function Tampilkan(kalender = BuatKalender()) {
    return RenderUji(
        <KalenderJadwalSaya
            kalender={kalender}
            alamatDasar="/kelola/absen"
            uuidBisaTukar={['01JDEPAN00000000000000012']}
            saatTukar={SaatTukar}
        />,
    );
}

beforeEach(() => {
    AturHalamanUji({}, '/kelola/absen');
    KirimJsonTiruan.mockReset();
    vi.clearAllMocks();
});

afterEach(() => cleanup());

/* D-371: kalender jadwal sebulan di tab Jadwal halaman Absen. */
describe('Kalender jadwal saya', () => {
    it('kisi bulan berlabel shift, hari ini terpilih, sel punya label pembaca layar, ringkasan bulan', () => {
        Tampilkan();

        expect(screen.getByRole('heading', { name: 'Desember 2026' })).toBeTruthy();
        const kini = screen.getByRole('button', { name: 'Selasa 8 Desember, Pagi 08:00–16:00' });
        expect(kini.getAttribute('aria-pressed')).toBe('true');
        expect(kini.getAttribute('aria-current')).toBe('date');
        expect(screen.getByRole('button', { name: 'Rabu 2 Desember, Pagi 08:00–16:00, terlambat' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Kamis 24 Desember, Sakit' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Minggu 6 Desember, libur tetap' })).toBeTruthy();
        expect(screen.getByText('Hari ini | Selasa, 8 Desember')).toBeTruthy();
        expect(screen.getByText('Dimas, Sari juga shift ini')).toBeTruthy();
        // Hari ini tanpa absen: masih bisa dijawab.
        expect(screen.getByText('Belum dijawab')).toBeTruthy();
        const ringkas = screen.getByLabelText('Ringkasan bulan');
        expect(ringkas.textContent).toContain('shift3');
        expect(ringkas.textContent).toContain('terjadwal24j');
    });

    it('hari yang lewat: jam masuk & pulang, lama kerja, status terlambat, dan minta koreksi berisi tanggal', async () => {
        KirimJsonTiruan.mockResolvedValue({});
        Tampilkan();

        fireEvent.click(screen.getByRole('button', { name: /^Rabu 2 Desember/ }));
        expect(screen.getByText('Terlambat 7 menit')).toBeTruthy();
        expect(screen.getByText('08.07')).toBeTruthy();
        expect(screen.getByText('16.02')).toBeTruthy();
        expect(screen.getByText('7j 55m')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Bisa' })).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Minta koreksi' }));
        const alasan = screen.getByLabelText(/Alasan/) as HTMLTextAreaElement;
        expect(alasan.value).toBe('Absen Rabu, 2 Desember: ');
        fireEvent.change(alasan, { target: { value: 'Absen Rabu, 2 Desember: macet di jalan, sudah izin' } });
        fireEvent.click(screen.getByRole('button', { name: 'Kirim permintaan' }));
        await waitFor(() =>
            expect(KirimJsonTiruan).toHaveBeenCalledWith('/kelola/absen/minta-koreksi', {
                Jenis: 'Masuk',
                Alasan: 'Absen Rabu, 2 Desember: macet di jalan, sudah izin',
            }),
        );
    });

    it('hari depan: jawab Bisa, Tukar membuka daftar, ambil shift kosong', async () => {
        KirimJsonTiruan.mockResolvedValue({});
        Tampilkan();

        fireEvent.click(screen.getByRole('button', { name: /^Sabtu 12 Desember/ }));
        expect(screen.getByText('Sabtu, 12 Desember | 4 hari lagi')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Bisa' }));
        await waitFor(() =>
            expect(KirimJsonTiruan).toHaveBeenCalledWith('/kelola/absen/jadwal/01JDEPAN00000000000000012/konfirmasi', {
                Terima: true,
                Alasan: '',
            }),
        );
        expect(tiruanRouter.reload).toHaveBeenCalledWith({ only: ['KalenderJadwal', 'JadwalSaya'] });

        fireEvent.click(screen.getByRole('button', { name: 'Tukar' }));
        expect(SaatTukar).toHaveBeenCalledWith('01JDEPAN00000000000000012');

        fireEvent.click(screen.getByRole('button', { name: 'Ambil shift' }));
        await waitFor(() =>
            expect(KirimJsonTiruan).toHaveBeenCalledWith(
                '/kelola/absen/shift-kosong/01JKOSONG0000000000000012/ambil',
                {},
            ),
        );
    });

    it('pindah bulan memuat ulang hanya kalender dengan ?bulan=, tombol dimatikan di batas', () => {
        Tampilkan({ ...BuatKalender(), BulanMaks: '2026-12' });

        fireEvent.click(screen.getByRole('button', { name: 'Bulan sebelumnya' }));
        expect(tiruanRouter.reload).toHaveBeenCalledWith(
            expect.objectContaining({ only: ['KalenderJadwal'], data: { bulan: '2026-11' } }),
        );
        expect((screen.getByRole('button', { name: 'Bulan berikutnya' }) as HTMLButtonElement).disabled).toBe(true);
        // Bulan ini sedang tampil: tombol Hari ini tidak perlu.
        expect(screen.queryByRole('button', { name: 'Hari ini' })).toBeNull();
    });
});
