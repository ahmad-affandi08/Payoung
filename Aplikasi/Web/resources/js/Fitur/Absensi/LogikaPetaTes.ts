import { describe, expect, it } from 'vitest';

import { FormatJarak, HitungJarakMeter, PilihToko, SusunPeta } from '@/Fitur/Absensi/LogikaPeta';

/* D-459: peta toko di halaman Absen. Titik uji: Solo, 0,0001 derajat lintang = ±11 m. */
const solo = { Lintang: -7.5666, Bujur: 110.8166 };
const Toko = (Nama: string, Lintang: string, RadiusMeter = 100) => ({
    Nama,
    Lintang,
    Bujur: '110.8166000',
    RadiusMeter,
});

describe('Peta toko halaman Absen (D-459)', () => {
    it('jarak dihitung dalam meter dan ditulis singkat', () => {
        expect(HitungJarakMeter(solo, solo)).toBe(0);
        expect(HitungJarakMeter(solo, { ...solo, Lintang: -7.5676 })).toBe(111);
        expect(FormatJarak(4)).toBe('4 m');
        expect(FormatJarak(1240)).toBe('1,2 km');
    });

    it('memilih toko yang radiusnya memuat posisi, selain itu urutan server. Tanpa titik lokasi = tanpa peta', () => {
        const daftar = [Toko('Jadwal', '-7.6000000'), Toko('Dekat', '-7.5667000')];
        expect(PilihToko(daftar, null)?.Toko.Nama).toBe('Jadwal');
        expect(PilihToko(daftar, null)?.JarakMeter).toBeNull();
        const dekat = PilihToko(daftar, solo);
        expect(dekat?.Toko.Nama).toBe('Dekat');
        expect(dekat?.DiToko).toBe(true);
        expect(PilihToko(daftar.slice(0, 1), solo)?.DiToko).toBe(false);
        expect(PilihToko([], solo)).toBeNull();
    });

    it('ubin menutupi seluruh kotak, radius muat, dan karyawan digambar di arah yang benar', () => {
        const peta = SusunPeta(solo, 100, { ...solo, Lintang: solo.Lintang + 0.0005 }, 358, 176);
        const kiri = Math.min(...peta.Ubin.map((u) => u.Kiri));
        const atas = Math.min(...peta.Ubin.map((u) => u.Atas));
        const kanan = Math.max(...peta.Ubin.map((u) => u.Kiri)) + peta.UkuranUbin;
        const bawah = Math.max(...peta.Ubin.map((u) => u.Atas)) + peta.UkuranUbin;

        expect(kiri).toBeLessThanOrEqual(0);
        expect(atas).toBeLessThanOrEqual(0);
        expect(kanan).toBeGreaterThanOrEqual(358);
        expect(bawah).toBeGreaterThanOrEqual(176);
        expect(peta.RadiusPiksel).toBeLessThanOrEqual(62);
        expect(peta.RadiusPiksel).toBeGreaterThan(40);
        // Lebih ke utara = di atas pusat; 55 m dari radius 100 m = sekitar separuh lingkaran.
        expect(peta.Karyawan?.X).toBeCloseTo(0, 5);
        expect((peta.Karyawan?.Y ?? 0) / peta.RadiusPiksel).toBeCloseTo(-0.557, 1);
    });

    it('ubin yang diminta hanya mengikuti toko: posisi karyawan yang jauh tidak mengubahnya dan tidak digambar', () => {
        const tanpa = SusunPeta(solo, 100, null, 358, 176);
        const jauh = SusunPeta(solo, 100, { Lintang: -7.7, Bujur: 110.9 }, 358, 176);

        expect(jauh.Ubin).toEqual(tanpa.Ubin);
        expect(jauh.Karyawan).toBeNull();
    });
});
