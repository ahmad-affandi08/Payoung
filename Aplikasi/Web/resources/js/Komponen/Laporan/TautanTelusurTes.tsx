import { describe, expect, it } from 'vitest';

import { BuatAlamatFakturPemasok } from '@/Halaman/Kelola/Laporan/Pembelian';
import { BuatAlamatTelusur } from '@/Komponen/Laporan/TautanTelusur';

describe('telusur angka laporan (D-448)', () => {
    it('mempertahankan periode dan outlet, membuang keadaan tabel asal', () => {
        const alamat = BuatAlamatTelusur(
            '/kelola/laporan/penjualan?tab=kasir&dari=2026-12-01&sampai=2026-12-24&outlet=A&urut=-Bersih&halaman=3',
            { tab: 'detail', kasir: 'K1' },
        );

        expect(alamat).toBe('/kelola/laporan/penjualan?tab=detail&dari=2026-12-01&sampai=2026-12-24&outlet=A&kasir=K1');
    });

    it('nama produk berkarakter khusus tetap utuh di alamat', () => {
        const alamat = BuatAlamatTelusur('/kelola/laporan/penjualan', { tab: 'detail', cari: 'Kopi & Susu 50%' });

        expect(new URLSearchParams(alamat.split('?')[1]).get('cari')).toBe('Kopi & Susu 50%');
    });

    it('pemasok membuka faktur periode yang sama', () => {
        const query = new URLSearchParams(BuatAlamatFakturPemasok('U1', '2026-12-01', '2026-12-24').split('?')[1]);

        expect(query.get('saring[Pemasok]')).toBe('U1');
        expect(query.get('saring[Tanggal]')).toBe('2026-12-01..2026-12-24');
    });
});
