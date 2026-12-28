import { describe, expect, it } from 'vitest';

import {
    AdaShiftNanti,
    AmbilInisial,
    FormatJamBerjalan,
    FormatMenitRingkas,
    HitungProgres,
    HitungSisaShift,
    PilihShift,
    SusunHariMinggu,
    TentukanStatusShift,
} from '@/Fitur/Absensi/LogikaHariIni';

const pagi = { JamMulai: '08:00', JamSelesai: '16:00', NamaOutlet: null };
const malam = { JamMulai: '22:00', JamSelesai: '06:00', NamaOutlet: null };

describe('Logika halaman Absen (D-370)', () => {
    it('memilih shift yang sedang berjalan, lalu yang berikutnya, lalu yang terakhir', () => {
        expect(PilihShift([malam, pagi], 9 * 60)).toBe(pagi);
        expect(PilihShift([malam, pagi], 18 * 60)).toBe(malam);
        expect(PilihShift([pagi], 18 * 60)).toBe(pagi);
        expect(PilihShift([], 9 * 60)).toBeNull();
        expect(AdaShiftNanti([pagi, malam], 17 * 60)).toBe(true);
        expect(AdaShiftNanti([pagi], 17 * 60)).toBe(false);
    });

    it('status shift: hitung mundur, terlambat belum masuk, tepat waktu, terlambat masuk, selesai', () => {
        expect(TentukanStatusShift(pagi, 7 * 60 + 42, null, false)).toEqual({
            Teks: 'Mulai 18 menit lagi',
            Nada: 'netral',
        });
        expect(TentukanStatusShift(pagi, 6 * 60 + 30, null, false).Teks).toBe('Mulai 1 jam 30 menit lagi');
        expect(TentukanStatusShift(pagi, 8 * 60 + 20, null, false)).toEqual({
            Teks: 'Terlambat 20 menit',
            Nada: 'peringatan',
        });
        expect(TentukanStatusShift(pagi, 9 * 60, 7 * 60 + 58, false)).toEqual({ Teks: 'Tepat waktu', Nada: 'sukses' });
        expect(TentukanStatusShift(pagi, 9 * 60, 8 * 60 + 5, false).Teks).toBe('Terlambat 5 menit');
        expect(TentukanStatusShift(pagi, 17 * 60, null, false).Teks).toBe('Shift sudah lewat');
        expect(TentukanStatusShift(pagi, 17 * 60, null, true)).toEqual({ Teks: 'Selesai', Nada: 'sukses' });
    });

    it('progres dibatasi 0–1, menit ringkas, inisial', () => {
        expect(HitungProgres(3 * 3600, 480)).toBeCloseTo(0.375);
        expect(HitungProgres(10 * 3600, 480)).toBe(1);
        expect(HitungProgres(100, 0)).toBe(0);
        expect([FormatMenitRingkas(678), FormatMenitRingkas(60), FormatMenitRingkas(5)]).toEqual([
            '11j 18m',
            '1j',
            '5m',
        ]);
        expect(AmbilInisial('  Rina Kartika Sari ')).toBe('RK');
    });

    it('D-459 sisa shift dihitung dari jam masuk, juga untuk shift lewat tengah malam', () => {
        expect(HitungSisaShift(pagi, 8 * 60, 2 * 3600)).toEqual({ SisaMenit: 360, Progres: 0.25 });
        expect(HitungSisaShift(pagi, 8 * 60, 9 * 3600)).toEqual({ SisaMenit: 0, Progres: 1 });
        expect(HitungSisaShift(malam, 22 * 60, 4 * 3600)).toEqual({ SisaMenit: 240, Progres: 0.5 });
        // Terlambat masuk pukul 02.00 untuk shift 22:00–06:00: tersisa 4 jam dari saat masuk.
        expect(HitungSisaShift(malam, 2 * 60, 0).SisaMenit).toBe(240);
        expect(FormatJamBerjalan(13_392)).toBe('3:43:12');
    });

    it('hari minggu ini: hari ini menang, lalu hadir, libur tetap tanpa jadwal, berjadwal, kosong', () => {
        const hari = SusunHariMinggu(
            {
                Senin: '2026-12-07',
                Menit: 0,
                Hadir: ['2026-12-07'],
                Terjadwal: ['2026-12-09', '2026-12-12'],
                Libur: [6, 7],
            },
            '2026-12-08',
        );
        expect(hari.map((h) => [h.Label, h.Angka, h.Keadaan])).toEqual([
            ['Sen', 7, 'hadir'],
            ['Sel', 8, 'hari-ini'],
            ['Rab', 9, 'terjadwal'],
            ['Kam', 10, 'kosong'],
            ['Jum', 11, 'kosong'],
            ['Sab', 12, 'terjadwal'],
            ['Min', 13, 'libur'],
        ]);
    });
});
