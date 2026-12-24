import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import StatusPesananOnline from '@/Halaman/Publik/StatusPesananOnline';
import HalamanTokoOnline from '@/Halaman/Publik/TokoOnline';
import { AturHalamanUji, RenderUji } from '@/Komponen/Katalog/TiruanInertia';

import LembarOpsiProduk from './LembarOpsiProduk';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/* Checkout toko online di jaringan buruk: kiriman ulang idempoten, jawaban lama diabaikan, dan pesan masalah yang jelas. */

const kopi = {
    Uuid: 'P-1',
    Nama: 'Kopi Susu Gula Aren',
    Harga: '25000.00',
    UrlGambar: null,
    UuidKategori: null,
    KelompokPilihan: [],
};
const props = {
    Aktif: true,
    Slug: 'kopi-senja',
    Toko: { Nama: 'Kopi Senja', NamaOutlet: 'Kopi Senja Laweyan', Alamat: null },
    Outlet: [{ Uuid: 'O-1', Nama: 'Kopi Senja Laweyan' }],
    OutletDipilih: 'O-1',
    Pemenuhan: { AmbilSendiri: true, Kirim: false },
    Pembayaran: { BayarSaatAmbil: true, Cod: false, QrisOnline: false },
    MinimalPesanan: '0.00',
    PesanTutup: null,
    Menu: { Kategori: [], Produk: [kopi] },
    WhatsappTersedia: true,
    Akun: { Aktif: false, Pelanggan: null, AlamatTerakhir: null },
};

const Json = (isi: unknown, status = 200) =>
    new Response(JSON.stringify(isi), { status, headers: { 'Content-Type': 'application/json' } });
const Html = (status: number) => new Response('<html>Bad gateway</html>', { status });
const Hasil = (total: string) => ({
    Subtotal: total,
    Diskon: '0.00',
    BiayaLayanan: '0.00',
    Pajak: [],
    Ongkir: '0.00',
    DiskonOngkir: '0.00',
    Total: total,
    Zona: null,
    Voucher: null,
});

beforeEach(() => AturHalamanUji({}, '/kopi-senja'));
afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('checkout toko online', () => {
    it('pesanan yang sama dikirim ulang dengan Uuid yang sama, Uuid baru setelah data penerima berubah', async () => {
        const uuid: string[] = [];
        vi.stubGlobal(
            'fetch',
            vi.fn((url: string, opsi: { body: string }) => {
                if (url.endsWith('/hitung')) return Promise.resolve(Json(Hasil('25000.00')));
                uuid.push((JSON.parse(opsi.body) as { Uuid: string }).Uuid);
                return uuid.length === 1
                    ? Promise.reject(new TypeError('Failed to fetch'))
                    : Promise.resolve(Html(502));
            }),
        );
        RenderUji(<HalamanTokoOnline {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Tambah' }));
        const lanjut = screen.getByRole('button', { name: 'Lanjut ke data pesanan' });
        await waitFor(() => expect(lanjut.hasAttribute('disabled')).toBe(false));
        fireEvent.click(lanjut);
        fireEvent.click(screen.getByRole('checkbox'));
        const formulir = screen.getByRole('form', { name: 'Data pesanan' });

        fireEvent.submit(formulir);
        // Ketukan kedua selama permintaan berjalan diabaikan.
        fireEvent.submit(formulir);
        expect(await screen.findByText(/Pesanan belum terkirim\. Periksa koneksi/)).toBeTruthy();
        expect(uuid).toHaveLength(1);

        fireEvent.submit(formulir);
        expect(await screen.findByText(/Server sedang bermasalah/)).toBeTruthy();
        expect(uuid[1]).toBe(uuid[0]);

        fireEvent.change(screen.getByLabelText(/^Nama/), { target: { value: 'Bu Ratna' } });
        fireEvent.submit(formulir);
        await waitFor(() => expect(uuid).toHaveLength(3));
        expect(uuid[2]).not.toBe(uuid[0]);
        await screen.findByText(/Server sedang bermasalah/);
    });

    it('jawaban hitung yang terlambat tidak menimpa total keranjang terbaru', async () => {
        const jawab: ((r: Response) => void)[] = [];
        vi.stubGlobal(
            'fetch',
            vi.fn(() => new Promise<Response>((selesai) => jawab.push(selesai))),
        );
        RenderUji(<HalamanTokoOnline {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Tambah' }));
        await waitFor(() => expect(jawab).toHaveLength(1));
        fireEvent.click(screen.getByRole('button', { name: 'Tambah satu Kopi Susu Gula Aren' }));
        await waitFor(() => expect(jawab).toHaveLength(2));

        await act(async () => jawab[1]?.(Json(Hasil('50000.00'))));
        await waitFor(() => expect(screen.getAllByText('Rp 50.000').length).toBeGreaterThan(0));
        const sebelum = document.body.textContent;
        await act(async () => jawab[0]?.(Json(Hasil('11111.00'))));
        expect(document.body.textContent).toBe(sebelum);
    });
});

describe('bayar pesanan toko online', () => {
    const pesanan = {
        Nomor: 'ON/1',
        NamaPelanggan: 'Bu Ratna',
        JenisPemenuhan: 'Ambil sendiri',
        Status: 'MenungguPembayaran',
        LabelStatus: 'Menunggu pembayaran',
        Total: '25000.00',
        Ongkir: '0.00',
        DibuatPada: null,
        MetodePembayaran: 'QRIS',
        PerluBayar: true,
        SudahDibayar: false,
        JumlahDibayar: null,
        Baris: [],
        Pengiriman: null,
    };
    const status = <StatusPesananOnline Ditemukan Slug="kopi-senja" KodeAkses="abc" Pesanan={pesanan} />;

    it('jawaban HTML dari server tampil sebagai pesan yang bisa dimengerti', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Html(502)));
        RenderUji(status);
        fireEvent.click(screen.getByRole('button', { name: 'Tampilkan QRIS' }));

        expect(await screen.findByText(/Server sedang bermasalah/)).toBeTruthy();
    });

    it('QR yang kedaluwarsa di server menghentikan pertanyaan status dan mengembalikan tombol', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const Ambil = vi.fn((url: string) =>
            Promise.resolve(
                url.endsWith('/bayar')
                    ? Json({
                          Jumlah: '25000.00',
                          Status: 'Menunggu',
                          SudahDibayar: false,
                          KedaluwarsaPada: '2026-09-26T10:15:00Z',
                          UrlBayar: null,
                          Qr: '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
                      })
                    : Json({ SudahDibayar: false, StatusTagihan: 'Kedaluwarsa' }),
            ),
        );
        vi.stubGlobal('fetch', Ambil);
        RenderUji(status);
        fireEvent.click(screen.getByRole('button', { name: 'Tampilkan QRIS' }));
        await screen.findByAltText('QRIS pembayaran pesanan ON/1');

        await act(async () => {
            await vi.advanceTimersByTimeAsync(5000);
        });
        expect(screen.getByRole('button', { name: 'Tampilkan QRIS' })).toBeTruthy();
        const jumlah = Ambil.mock.calls.length;
        await act(async () => {
            await vi.advanceTimersByTimeAsync(30_000);
        });
        expect(Ambil).toHaveBeenCalledTimes(jumlah);
    });
});

it('lembar opsi: harga bersen dijumlahkan tanpa float', () => {
    const pilihan = { Uuid: 'X', Nama: 'Boba', Harga: '0.20' };
    render(
        <LembarOpsiProduk
            produk={{
                ...kopi,
                Harga: '10000.10',
                KelompokPilihan: [
                    { Uuid: 'G', Nama: 'Topping', MinimalPilih: 0, MaksimalPilih: 1, Pilihan: [pilihan] },
                ],
            }}
            saatTambah={vi.fn()}
            saatTutup={vi.fn()}
        />,
    );
    fireEvent.click(screen.getByLabelText(/Boba/));

    expect(screen.getByRole('button', { name: 'Tambah ke keranjang' }).textContent).toContain('Rp 10.000,30');
});
