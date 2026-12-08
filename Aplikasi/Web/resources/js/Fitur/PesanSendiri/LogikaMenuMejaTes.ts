import { describe, expect, it } from 'vitest';

import {
    KeteranganPilihan,
    PilihBagianAktif,
    SaringCari,
    SusunBagianMenu,
    SusunLangkahPesanan,
    UrlGambarBesar,
} from '@/Fitur/PesanSendiri/LogikaMenuMeja';

const P = (Uuid: string, Nama: string, UuidKategori: string | null, ubah = {}) => ({
    Uuid,
    Nama,
    UuidKategori,
    KelompokPilihan: [] as unknown[],
    ...ubah,
});

/* D-373: halaman pesan dari meja. */
describe('logika menu meja', () => {
    it('bagian menu urut kategori server, kategori kosong dilewati, tanpa kategori & kategori tak dikenal masuk Lainnya', () => {
        const bagian = SusunBagianMenu(
            [
                { Uuid: 'K2', Nama: 'Makanan' },
                { Uuid: 'K1', Nama: 'Minuman' },
                { Uuid: 'K3', Nama: 'Kosong' },
            ],
            [P('a', 'Es Teh', 'K1'), P('b', 'Nasi', 'K2'), P('c', 'Kerupuk', null), P('d', 'Lama', 'K9')],
        );
        expect(bagian.map((b) => [b.Kunci, b.Produk.map((p) => p.Uuid)])).toEqual([
            ['K2', ['b']],
            ['K1', ['a']],
            ['lainnya', ['c', 'd']],
        ]);
    });

    it('cari: tanpa beda huruf besar, kata boleh tidak berurutan, kosong = semua', () => {
        const produk = [P('a', 'Nasi Goreng Kampung', 'K'), P('b', 'Mie Goreng', 'K'), P('c', 'Es Teh', 'K')];
        expect(SaringCari(produk, 'GORENG nasi').map((p) => p.Uuid)).toEqual(['a']);
        expect(SaringCari(produk, ' goreng ').map((p) => p.Uuid)).toEqual(['a', 'b']);
        expect(SaringCari(produk, '   ')).toHaveLength(3);
    });

    it('keterangan pilihan, foto besar, dan bagian aktif saat menggulir', () => {
        expect(KeteranganPilihan(P('a', 'Teh', null, { Varian: [{}], NamaAtributVarian: 'Ukuran' }))).toBe(
            'Pilih ukuran',
        );
        expect(KeteranganPilihan(P('a', 'Kopi', null, { KelompokPilihan: [{}] }))).toBe('Bisa atur pilihan');
        expect(KeteranganPilihan(P('a', 'Air', null))).toBeNull();
        expect(UrlGambarBesar('/s/meja/T/gambar/U?ukuran=kecil&versi=3')).toBe(
            '/s/meja/T/gambar/U?ukuran=besar&versi=3',
        );
        expect(UrlGambarBesar(null)).toBeNull();
        const posisi = [
            { Kunci: 'a', Atas: -300 },
            { Kunci: 'b', Atas: 40 },
            { Kunci: 'c', Atas: 600 },
        ];
        expect(PilihBagianAktif(posisi, 60)).toBe('b');
        expect(PilihBagianAktif(posisi, -500)).toBe('a');
        expect(PilihBagianAktif([], 0)).toBeNull();
    });

    it('perjalanan pesanan bayar di kasir: menunggu, diterima, dibayar, ditolak, kedaluwarsa, dibatalkan', () => {
        const Keadaan = (p: Parameters<typeof SusunLangkahPesanan>[0]) => SusunLangkahPesanan(p).map((l) => l.Keadaan);
        expect(Keadaan({ Status: 'MenungguKonfirmasi', AlasanTolak: null })).toEqual([
            'selesai',
            'sekarang',
            'menunggu',
        ]);
        expect(Keadaan({ Status: 'Diterima', Pembayaran: 'BelumDibayar', AlasanTolak: null })).toEqual([
            'selesai',
            'selesai',
            'sekarang',
        ]);
        expect(SusunLangkahPesanan({ Status: 'Diterima', Pembayaran: 'Dibayar', AlasanTolak: null })[2]).toMatchObject({
            Judul: 'Sudah dibayar',
            Keadaan: 'selesai',
        });
        expect(SusunLangkahPesanan({ Status: 'Ditolak', AlasanTolak: 'Habis' })[1]).toMatchObject({
            Judul: 'Ditolak kasir',
            Keterangan: 'Alasan: Habis',
            Keadaan: 'gagal',
        });
        expect(Keadaan({ Status: 'Kedaluwarsa', AlasanTolak: null })).toEqual(['selesai', 'gagal', 'menunggu']);
        expect(Keadaan({ Status: 'Diterima', Pembayaran: 'Dibatalkan', AlasanTolak: null })[2]).toBe('gagal');
    });
});
