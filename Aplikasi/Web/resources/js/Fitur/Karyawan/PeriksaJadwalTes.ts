import { describe, expect, it } from 'vitest';

import { BuatIsian } from '@/Fitur/Karyawan/LogikaJadwal';
import {
    CariJamKurangStaf,
    FormatDurasi,
    HitungBiayaMenit,
    HitungHariKerja,
    HitungMenitMinggu,
    HitungPersenBiaya,
    LabelMinggu,
    PeriksaBatasJam,
    PeriksaLiburMinimal,
    PeriksaSel,
    SusunBlokSel,
    SusunRingkasanHari,
} from '@/Fitur/Karyawan/PeriksaJadwal';
import type { BarisJadwal, DataJadwalMingguan, SelJadwal } from '@/Tipe/Karyawan';

/*
 * F-18 D-361: peringatan jadwal (batas jam seminggu, jeda istirahat, cuti, waktu tidak bisa), perkiraan biaya staf
 * terhadap penjualan, dan jam ramai yang kurang staf. Semua peringatan, bukan penolakan.
 */

const Hari = ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'];

function Shift(JamMulai: string, JamSelesai: string, tambahan: Partial<SelJadwal> = {}): SelJadwal {
    return {
        Uuid: `01J9JDW${JamMulai.replace(':', '')}${JamSelesai.replace(':', '')}0000000000000`.slice(0, 26),
        JamMulai,
        JamSelesai,
        OutletLain: false,
        UuidShift: null,
        Draf: false,
        Konfirmasi: null,
        AlasanTolak: null,
        ...tambahan,
    };
}

function Karyawan(jadwal: Record<string, SelJadwal[]>, tambahan: Partial<BarisJadwal> = {}): BarisJadwal {
    return {
        Uuid: '01J9KRY0000000000000000001',
        Nama: 'Siti Nurhaliza Rahmawati',
        Jabatan: 'Kasir',
        Aktif: true,
        Jadwal: { ...Object.fromEntries(Hari.map((t) => [t, []])), ...jadwal },
        Cuti: {},
        TidakBisa: [],
        HariLibur: [],
        UpahSejam: null,
        ...tambahan,
    };
}

function DataUji(baris: BarisJadwal[], aturan: Partial<DataJadwalMingguan['Aturan']> = {}): DataJadwalMingguan {
    return {
        Hari,
        Baris: baris,
        ShiftKerja: [],
        Kebutuhan: [],
        Kekurangan: [],
        TukarShift: [],
        ShiftTerbuka: [],
        JumlahDraf: 0,
        Aturan: {
            BatasJamMingguan: 40,
            JedaIstirahatMinimalJam: 8,
            LiburMinimalPerMinggu: null,
            JadwalPerluTerbit: false,
            TargetPersenBiayaStaf: null,
            ...aturan,
        },
    };
}

describe('Periksa jadwal (D-361)', () => {
    it('durasi dan label minggu dalam bahasa sehari-hari', () => {
        expect([FormatDurasi(480), FormatDurasi(450), FormatDurasi(485), FormatDurasi(20), FormatDurasi(0)]).toEqual([
            '8 jam',
            '7,5 jam',
            '8 jam 5 menit',
            '20 menit',
            '0 jam',
        ]);
        expect(LabelMinggu('2026-12-07', '2026-12-13')).toBe('7–13 Des 2026');
        expect(LabelMinggu('2026-09-28', '2026-10-04')).toBe('28 Sep – 4 Okt 2026');
        expect(LabelMinggu('2026-12-28', '2027-01-03')).toBe('28 Des 2026 – 3 Jan 2027');
    });

    it('jam seminggu menghitung shift malam dan outlet lain, lalu memperingatkan bila melewati batas', () => {
        const b = Karyawan({
            '2026-12-07': [Shift('08:00', '20:00')],
            '2026-12-08': [Shift('20:00', '08:00')],
            '2026-12-09': [Shift('08:00', '20:00', { OutletLain: true })],
            '2026-12-10': [Shift('08:00', '13:00')],
        });
        const menit = HitungMenitMinggu(b, BuatIsian([b]), Hari);

        expect(menit).toBe(41 * 60);
        expect(PeriksaBatasJam(menit, 40)?.Teks).toBe('41 jam seminggu, melewati batas 40 jam');
        expect(PeriksaBatasJam(menit, 48)).toBeNull();
        expect(PeriksaBatasJam(menit, null)).toBeNull();
    });

    it('jeda pendek setelah shift malam, cuti, dan waktu tidak bisa diperingatkan, hari libur tidak', () => {
        const b = Karyawan(
            {
                '2026-12-07': [Shift('16:00', '00:00')],
                '2026-12-08': [Shift('06:00', '14:00')],
                '2026-12-09': [Shift('08:00', '12:00')],
                '2026-12-10': [Shift('10:00', '18:00')],
            },
            {
                Cuti: {
                    '2026-12-09': { Jenis: 'Sakit', Berbayar: true },
                    '2026-12-11': { Jenis: 'Cuti', Berbayar: true },
                },
                TidakBisa: [
                    { HariKe: 4, JamMulai: '07:00', JamSelesai: '11:00', Catatan: 'Kuliah' },
                    { HariKe: 3, JamMulai: '13:00', JamSelesai: '15:00', Catatan: null },
                ],
            },
        );
        const isian = BuatIsian([b]);

        expect(PeriksaSel(b, isian, Hari, '2026-12-08', 8).map((p) => p.Teks)).toEqual([
            'Jeda dari shift kemarin hanya 6 jam',
        ]);
        expect(PeriksaSel(b, isian, Hari, '2026-12-08', 6)).toEqual([]);
        expect(PeriksaSel(b, isian, Hari, '2026-12-08', null)).toEqual([]);
        expect(PeriksaSel(b, isian, Hari, '2026-12-09', 8).map((p) => p.Jenis)).toEqual(['Cuti']);
        expect(PeriksaSel(b, isian, Hari, '2026-12-10', 8).map((p) => p.Teks)).toEqual([
            'Biasanya tidak bisa 07:00–11:00 (Kuliah)',
        ]);
        expect(PeriksaSel(b, isian, Hari, '2026-12-11', 8)).toEqual([]);
    });

    it('D-369: shift di hari libur tetap dan libur seminggu kurang dari minimal diperingatkan', () => {
        const enamHari = Object.fromEntries(Hari.slice(0, 6).map((t) => [t, [Shift('08:00', '16:00')]]));
        const b = Karyawan(enamHari, { HariLibur: [1, 7] });
        const isian = BuatIsian([b]);

        expect(PeriksaSel(b, isian, Hari, '2026-12-07', null).map((p) => p.Teks)).toEqual(['Hari libur tetapnya']);
        expect(PeriksaSel(b, isian, Hari, '2026-12-08', null)).toEqual([]);
        // Minggu tanpa shift: hari libur tetap yang kosong tidak diperingatkan.
        expect(PeriksaSel(b, isian, Hari, '2026-12-13', null)).toEqual([]);
        expect(HitungHariKerja(b, isian, Hari)).toBe(6);
        expect(PeriksaLiburMinimal(6, 1)).toBeNull();
        expect(PeriksaLiburMinimal(6, 2)?.Teks).toBe('Masuk 6 hari, libur kurang dari 2 hari');
        expect(PeriksaLiburMinimal(7, 1)?.Jenis).toBe('KurangLibur');
        expect(PeriksaLiburMinimal(7, null)).toBeNull();
    });

    it('biaya staf = upah sejam × jam, dibulatkan ke sen, dan persen terhadap penjualan', () => {
        expect(HitungBiayaMenit('20000.00', 450)).toBe('150000.00');
        expect(HitungBiayaMenit('17341.04', 1)).toBe('289.02');
        expect(HitungPersenBiaya('150000.00', '600000.00')).toBe('25.0');
        expect(HitungPersenBiaya('100000.00', '300000.00')).toBe('33.3');
        expect(HitungPersenBiaya('100000.00', '0.00')).toBeNull();
    });

    it('ringkasan hari: staf, jam, biaya (hanya upah yang diketahui), penjualan, dan tanda melewati target', () => {
        const a = Karyawan({ '2026-12-07': [Shift('08:00', '16:00')] }, { UpahSejam: '20000.00' });
        const b = Karyawan(
            { '2026-12-07': [Shift('12:00', '20:00')] },
            { Uuid: '01J9KRY0000000000000000002', UpahSejam: null },
        );
        const data = DataUji([a, b], { TargetPersenBiayaStaf: '20.00' });
        const ringkasan = SusunRingkasanHari(
            data,
            BuatIsian([a, b]),
            { PerkiraanHarian: { '1': '500000.00' }, SaranPerJam: [], TransaksiPerStafPerJam: null },
            true,
        );

        expect(ringkasan[0]).toEqual({
            Tanggal: '2026-12-07',
            Staf: 2,
            Menit: 960,
            Biaya: '160000.00',
            Penjualan: '500000.00',
            Persen: '32.0',
            LewatTarget: true,
        });
        expect(ringkasan[1]).toMatchObject({
            Staf: 0,
            Biaya: '0.00',
            Penjualan: '0.00',
            Persen: null,
            LewatTarget: false,
        });
        expect(SusunRingkasanHari(data, BuatIsian([a, b]), null, false)[0]).toMatchObject({
            Biaya: null,
            Penjualan: null,
            Persen: null,
        });
    });

    it('jam ramai kurang staf: jam berurutan digabung, yang cuti tidak dihitung', () => {
        const a = Karyawan({ '2026-12-07': [Shift('08:00', '16:00')] });
        const b = Karyawan(
            { '2026-12-07': [Shift('10:00', '18:00')] },
            { Uuid: '01J9KRY0000000000000000002', Cuti: { '2026-12-07': { Jenis: 'Izin', Berbayar: false } } },
        );
        const saran = [11, 12, 13, 17].map((Jam) => ({ HariKe: 1, Jam, RataTransaksi: '30.0', Saran: 2 }));

        expect(
            CariJamKurangStaf(DataUji([a, b]), BuatIsian([a, b]), {
                PerkiraanHarian: {},
                SaranPerJam: saran,
                TransaksiPerStafPerJam: 15,
            }),
        ).toEqual([
            { Tanggal: '2026-12-07', JamMulai: '11:00', JamSelesai: '14:00', Saran: 2, Terjadwal: 1 },
            { Tanggal: '2026-12-07', JamMulai: '17:00', JamSelesai: '18:00', Saran: 2, Terjadwal: 0 },
        ]);
    });

    it('blok sel membawa status draf, belum disimpan, konfirmasi, dan shift outlet lain', () => {
        const b = Karyawan({
            '2026-12-07': [
                Shift('08:00', '12:00', { Draf: true }),
                Shift('13:00', '17:00', { Konfirmasi: 'Ditolak', AlasanTolak: 'Kuliah' }),
                Shift('18:00', '22:00', { OutletLain: true }),
            ],
        });
        const isian = {
            [b.Uuid]: {
                '2026-12-07': [
                    { JamMulai: '08:00', JamSelesai: '12:00', UuidShift: null },
                    { JamMulai: '13:00', JamSelesai: '17:00', UuidShift: null },
                    { JamMulai: '06:00', JamSelesai: '07:00', UuidShift: null },
                ],
            },
        };

        expect(
            SusunBlokSel(b, isian, '2026-12-07').map((x) => [x.JamMulai, x.Status, x.Konfirmasi, x.OutletLain]),
        ).toEqual([
            ['06:00', 'Diubah', null, false],
            ['08:00', 'Draf', null, false],
            ['13:00', 'Tersimpan', 'Ditolak', false],
            ['18:00', 'Tersimpan', null, true],
        ]);
    });
});
