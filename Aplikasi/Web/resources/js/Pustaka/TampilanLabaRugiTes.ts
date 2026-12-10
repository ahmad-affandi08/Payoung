import { afterEach, describe, expect, it } from 'vitest';

import { BacaTampilanLabaRugi, SimpanTampilanLabaRugi, SusunTampilanRingkas } from '@/Pustaka/TampilanLabaRugi';
import type { BarisLabaRugi } from '@/Tipe/Akuntansi';

function Baris(sebagian: Partial<BarisLabaRugi> & Pick<BarisLabaRugi, 'Id' | 'Jenis' | 'Label'>): BarisLabaRugi {
    return { Kelompok: 'Beban', Kode: null, Nilai: null, NilaiSebelumnya: null, ...sebagian };
}

describe('D-394 tampilan ringkas laba rugi', () => {
    afterEach(() => window.localStorage.clear());

    it('kode akun disembunyikan, akun bernilai nol di kedua periode dibuang, istilah diganti, angka tidak berubah', () => {
        const hasil = SusunTampilanRingkas([
            Baris({ Id: 'k1', Jenis: 'Kepala', Label: 'Harga pokok penjualan', Kelompok: 'Hpp' }),
            Baris({
                Id: 'a1',
                Jenis: 'Akun',
                Kelompok: 'Hpp',
                Label: 'HPP Penjualan',
                Kode: '5-1100',
                Nilai: '3000000.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({
                Id: 's1',
                Jenis: 'Subtotal',
                Kelompok: 'Hpp',
                Label: 'Total HPP',
                Nilai: '3000000.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({ Id: 'k2', Jenis: 'Kepala', Label: 'Beban' }),
            Baris({
                Id: 'a2',
                Jenis: 'Akun',
                Label: 'Beban Listrik',
                Kode: '6-2100',
                Nilai: '0.00',
                NilaiSebelumnya: '450000.00',
            }),
            Baris({
                Id: 'a3',
                Jenis: 'Akun',
                Label: 'Beban Sewa',
                Kode: '6-2200',
                Nilai: '0.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({ Id: 's2', Jenis: 'Subtotal', Label: 'Total beban', Nilai: '0.00', NilaiSebelumnya: '450000.00' }),
            Baris({
                Id: 'l1',
                Jenis: 'Laba',
                Label: 'Laba bersih',
                Nilai: '-3000000.00',
                NilaiSebelumnya: '-450000.00',
            }),
        ]);

        expect(hasil.map((b) => b.Id)).toEqual(['k1', 'a1', 's1', 'k2', 'a2', 's2', 'l1']);
        expect(hasil.map((b) => b.Label)).toEqual([
            'Modal barang yang terjual (HPP)',
            'HPP Penjualan',
            'Total modal barang terjual',
            'Biaya usaha',
            'Beban Listrik',
            'Total biaya usaha',
            'Laba bersih',
        ]);
        expect(hasil.every((b) => b.Kode === null)).toBe(true);
        expect(hasil.find((b) => b.Id === 'a2')?.NilaiSebelumnya).toBe('450000.00');
        expect(hasil.find((b) => b.Id === 'l1')?.Nilai).toBe('-3000000.00');
    });

    it('kepala dan jumlah kelompok yang semua akunnya nol ikut disembunyikan, baris laba tetap ada', () => {
        const hasil = SusunTampilanRingkas([
            Baris({ Id: 'k1', Jenis: 'Kepala', Label: 'Harga pokok penjualan', Kelompok: 'Hpp' }),
            Baris({
                Id: 'a1',
                Jenis: 'Akun',
                Label: 'HPP Penjualan',
                Kelompok: 'Hpp',
                Nilai: '0.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({
                Id: 's1',
                Jenis: 'Subtotal',
                Label: 'Total HPP',
                Kelompok: 'Hpp',
                Nilai: '0.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({ Id: 'k2', Jenis: 'Kepala', Label: 'Beban', Kelompok: 'Beban' }),
            Baris({
                Id: 'a2',
                Jenis: 'Akun',
                Label: 'Beban Listrik',
                Kelompok: 'Beban',
                Nilai: '450000.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({
                Id: 's2',
                Jenis: 'Subtotal',
                Label: 'Total beban',
                Kelompok: 'Beban',
                Nilai: '450000.00',
                NilaiSebelumnya: '0.00',
            }),
            Baris({
                Id: 'l1',
                Jenis: 'Laba',
                Label: 'Laba kotor',
                Kelompok: 'LabaKotor',
                Nilai: '0.00',
                NilaiSebelumnya: '0.00',
            }),
        ]);

        expect(hasil.map((b) => b.Id)).toEqual(['k2', 'a2', 's2', 'l1']);
    });

    it('pilihan tampilan diingat dan bawaannya ringkas, termasuk saat penyimpanan peramban tidak bisa dibaca', () => {
        expect(BacaTampilanLabaRugi()).toBe('ringkas');
        SimpanTampilanLabaRugi('akuntan');
        expect(BacaTampilanLabaRugi()).toBe('akuntan');
        SimpanTampilanLabaRugi('ringkas');
        expect(BacaTampilanLabaRugi()).toBe('ringkas');
    });
});
