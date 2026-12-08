import { describe, expect, it } from 'vitest';

import { JenisStatusRekap, KeteranganStatusRekap } from '@/Fitur/Karyawan/StatusRekapGaji';

describe('status rekap gaji (D-376)', () => {
    it('warna label mengikuti status', () => {
        expect(JenisStatusRekap('Draf')).toBe('peringatan');
        expect(JenisStatusRekap('Disetujui')).toBe('netral');
        expect(JenisStatusRekap('Dibayar')).toBe('sukses');
    });

    it('keterangan draf berbeda bagi yang bisa menyetujui dan yang menunggu', () => {
        expect(KeteranganStatusRekap('Draf', true)).toContain('setujui sebelum dibayar');
        expect(KeteranganStatusRekap('Draf', false)).toContain('Menunggu persetujuan');
        expect(KeteranganStatusRekap('Disetujui', false)).toContain('siap dibayar');
    });
});
