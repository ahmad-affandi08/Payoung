import { describe, expect, it } from 'vitest';

import {
    GeserBulan,
    JudulHari,
    LabelAksesSel,
    LabelSel,
    NamaBulanTahun,
    PilihanAwal,
    RingkasBulan,
    SusunJamKerja,
    SusunKisi,
    SusunRiwayatBulan,
} from '@/Fitur/Absensi/LogikaKalender';
import type { HariKalender } from '@/Tipe/Karyawan';

const Hari = (ubah: Partial<HariKalender> = {}): HariKalender => ({
    Tanggal: '2026-12-08',
    LiburTetap: false,
    Cuti: null,
    Status: null,
    Shift: [],
    Absen: [],
    ShiftKosong: [],
    ...ubah,
});

const Pagi = {
    Uuid: 'a',
    Nama: 'Pagi',
    JamMulai: '08:00',
    JamSelesai: '16:00',
    NamaOutlet: 'Outlet Solo',
    Konfirmasi: null,
    AlasanTolak: null,
    Rekan: [],
};

/* D-371: kalender jadwal sebulan di halaman Absen. */
describe('logika kalender jadwal', () => {
    it('nama bulan dan geser bulan melewati pergantian tahun', () => {
        expect(NamaBulanTahun('2026-12')).toBe('Desember 2026');
        expect(GeserBulan('2026-12', 1)).toBe('2027-01');
        expect(GeserBulan('2026-01', -1)).toBe('2025-12');
    });

    it('kisi Senin di depan: Desember 2026 mulai Senin 30 Nov dan lima baris, Februari 2027 pas empat baris', () => {
        const kisi = SusunKisi('2026-12', [Hari()]);
        expect(kisi).toHaveLength(35);
        expect(kisi[0]).toMatchObject({ Tanggal: '2026-11-30', Angka: 30, DiBulan: false, Hari: null });
        expect(kisi[1]).toMatchObject({ Tanggal: '2026-12-01', DiBulan: true });
        expect(kisi.find((s) => s.Tanggal === '2026-12-08')?.Hari).not.toBeNull();
        expect(SusunKisi('2027-02', [])).toHaveLength(28);
    });

    it('label sel: cuti didahulukan, nama shift, jam bila tanpa nama, jumlah shift, libur tetap, kosong', () => {
        expect(LabelSel(Hari({ Cuti: 'Sakit', Shift: [Pagi] }))).toEqual({ Teks: 'Sakit', Nada: 'cuti' });
        expect(LabelSel(Hari({ Shift: [Pagi] }))).toEqual({ Teks: 'Pagi', Nada: 'shift' });
        expect(LabelSel(Hari({ Shift: [{ ...Pagi, Nama: null }] }))?.Teks).toBe('08–16');
        expect(LabelSel(Hari({ Shift: [Pagi, { ...Pagi, Uuid: 'b' }] }))?.Teks).toBe('2 shift');
        expect(LabelSel(Hari({ LiburTetap: true }))).toEqual({ Teks: 'Libur', Nada: 'libur' });
        expect(LabelSel(Hari())).toBeNull();
    });

    it('label pembaca layar menyebut tanggal, shift, status, dan shift kosong', () => {
        expect(
            LabelAksesSel(
                Hari({
                    Shift: [Pagi],
                    Status: 'Terlambat',
                    ShiftKosong: [
                        {
                            Uuid: 'k',
                            JamMulai: '14:00',
                            JamSelesai: '22:00',
                            NamaOutlet: null,
                            Status: 'Terbuka',
                            Label: 'Terbuka',
                        },
                    ],
                }),
            ),
        ).toBe('Selasa 8 Desember, Pagi 08:00–16:00, terlambat, ada shift kosong');
        expect(LabelAksesSel(Hari({ Tanggal: '2026-12-13', LiburTetap: true }))).toBe(
            'Minggu 13 Desember, libur tetap',
        );
    });

    it('ringkasan bulan: shift, jam, hadir termasuk terlambat, tidak hadir, libur', () => {
        const r = RingkasBulan([
            Hari({ Shift: [Pagi], Status: 'Hadir' }),
            Hari({ Shift: [Pagi], Status: 'Terlambat' }),
            Hari({ Shift: [{ ...Pagi, JamMulai: '22:00', JamSelesai: '06:00' }], Status: 'TidakHadir' }),
            Hari({ LiburTetap: true }),
            Hari({ Cuti: 'Cuti' }),
            Hari(),
        ]);
        expect(r).toEqual({ Shift: 3, Menit: 1440, Hadir: 2, Terlambat: 1, TidakHadir: 1, Libur: 2 });
    });

    it('D-459 jam kerja per hari dan baris riwayat sebulan, pulang lewat tengah malam tetap benar', () => {
        const absen = {
            JamMasuk: '22:00',
            JamKeluar: '06:30',
            TerlambatMenit: 0,
            DurasiMenit: 510,
            KeluarOtomatis: false,
        };
        const hari = [
            Hari({ Shift: [Pagi], Status: 'Terlambat', Absen: [absen] }),
            Hari({ Tanggal: '2026-12-09', Absen: [{ ...absen, JamKeluar: null, DurasiMenit: null }] }),
        ];
        expect(SusunJamKerja(hari)).toEqual({
            Batang: [
                { Tanggal: '2026-12-08', Menit: 510, Terlambat: true },
                { Tanggal: '2026-12-09', Menit: 0, Terlambat: false },
            ],
            TotalMenit: 510,
        });
        const riwayat = SusunRiwayatBulan(hari);
        expect(riwayat.map((r) => r.KeluarPada)).toEqual([null, '2026-12-08T23:30:00.000Z']);
        expect(riwayat[1]?.NamaOutlet).toBe('Outlet Solo');
    });

    it('judul hari dan pilihan awal', () => {
        expect(JudulHari('2026-12-08', '2026-12-08')).toBe('Hari ini | Selasa, 8 Desember');
        expect(JudulHari('2026-12-09', '2026-12-08')).toBe('Besok | Rabu, 9 Desember');
        expect(JudulHari('2026-12-12', '2026-12-08')).toBe('Sabtu, 12 Desember | 4 hari lagi');
        expect(JudulHari('2026-12-02', '2026-12-08')).toBe('Rabu, 2 Desember');
        expect(PilihanAwal('2026-12', '2026-12-08')).toBe('2026-12-08');
        expect(PilihanAwal('2027-01', '2026-12-08')).toBe('2027-01-01');
    });
});
