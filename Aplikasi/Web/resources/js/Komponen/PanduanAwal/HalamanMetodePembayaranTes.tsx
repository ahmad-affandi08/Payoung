import { cleanup, fireEvent, screen, waitFor } from '@testing-library/react';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanMetodePembayaran from '@/Halaman/Kelola/PanduanAwal/MetodePembayaran';
import { AturHalamanUji, kirimanForm, RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import { BacaQrDariBerkas } from '@/Pustaka/PembacaQris';
import type { PropsMetodePembayaranPanduan } from '@/Tipe/PanduanAwal';

import { BuatProgresContoh } from './DataUjiPanduan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);
vi.mock('@/Pustaka/PembacaQris', () => ({ BacaQrDariBerkas: vi.fn() }));

/*
 * Audit kemudahan pakai: halaman Metode pembayaran tetap punya rumah setelah panduan selesai (Pengaturan › Kasir &
 * struk) — tampil di tata letak back-office biasa, bukan sebagai langkah panduan.
 */
function BuatProps(selesaiPada: string | null): PropsMetodePembayaranPanduan {
    return {
        Progres: { ...BuatProgresContoh(), SelesaiPada: selesaiPada },
        MetodePembayaran: [],
        JenisTersedia: [{ Nilai: 'QrisStatis', Label: 'QRIS statis' }],
        Bank: [],
        BatasGambarQris: { UkuranMaksimalKb: 1024, Ekstensi: ['png'] },
        GerbangPembayaran: { Aktif: false, Penyedia: null },
    };
}

beforeEach(() => AturHalamanUji({}, '/kelola/panduan-awal/metode-pembayaran'));
afterEach(cleanup);

describe('Halaman metode pembayaran', () => {
    it('panduan sudah selesai: tampil sebagai halaman Pengaturan, tanpa tombol langkah panduan', () => {
        RenderUji(<HalamanMetodePembayaran {...BuatProps('2026-10-01T01:00:00Z')} />);

        expect(screen.getAllByText('Metode pembayaran').length).toBeGreaterThan(0);
        expect(screen.queryByRole('button', { name: 'Lanjutkan' })).toBeNull();
    });

    it('form tambah tidak terpampang di bawah tabel: muncul di dialog lewat tombol Tambah metode pembayaran', () => {
        RenderUji(<HalamanMetodePembayaran {...BuatProps('2026-10-01T01:00:00Z')} />);

        expect(screen.queryByLabelText(/Nama di kasir/)).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Tambah metode pembayaran' }));

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(screen.getByLabelText(/Nama di kasir/)).not.toBeNull();
    });

    it('form tambah selalu mulai kosong: isian yang ditutup tanpa simpan tidak terbawa ke pembukaan berikutnya', () => {
        RenderUji(<HalamanMetodePembayaran {...BuatProps('2026-10-01T01:00:00Z')} />);

        fireEvent.click(screen.getByRole('button', { name: 'Tambah metode pembayaran' }));
        fireEvent.change(screen.getByLabelText(/Nama di kasir/), { target: { value: 'QRIS Setengah Jadi' } });
        fireEvent.click(screen.getByRole('button', { name: 'Batal' }));
        expect(screen.queryByLabelText(/Nama di kasir/)).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Tambah metode pembayaran' }));

        expect((screen.getByLabelText(/Nama di kasir/) as HTMLInputElement).value).toBe('');
    });

    it('panduan belum selesai: tetap langkah panduan dengan tombol Lanjutkan', () => {
        RenderUji(<HalamanMetodePembayaran {...BuatProps(null)} />);

        expect(screen.getByRole('button', { name: 'Lanjutkan' })).not.toBeNull();
    });
});

/*
 * D-189: QRIS statis toko dibuat berperilaku seperti dinamis. Gambar yang dipilih dibaca di peramban; hanya QRIS statis
 * yang sah yang membuat kasir menampilkan QRIS dengan nominal terisi.
 */
describe('QRIS statis dengan nominal otomatis', () => {
    const vektor = JSON.parse(
        readFileSync(resolve(process.cwd(), '../../Spesifikasi/VektorUjiQris/QrisDinamis.json'), 'utf8'),
    ) as { Kasus: { Statis: string }[]; TidakSah: { Teks: string }[] };

    beforeEach(() => {
        URL.createObjectURL = vi.fn(() => 'blob:pratinjau');
        URL.revokeObjectURL = vi.fn();
    });

    function BukaFormTambah() {
        fireEvent.click(screen.getByRole('button', { name: 'Tambah metode pembayaran' }));
    }

    function PilihGambar() {
        const masukan = screen.getByLabelText(/Gambar QRIS/);
        fireEvent.change(masukan, { target: { files: [new File(['x'], 'qris.png', { type: 'image/png' })] } });
    }

    it('gambar terbaca dan sah: pemilik diberi tahu nama merchant dan nominal akan terisi otomatis', async () => {
        vi.mocked(BacaQrDariBerkas).mockResolvedValue(vektor.Kasus[0]?.Statis ?? '');
        RenderUji(<HalamanMetodePembayaran {...BuatProps('2026-10-01T01:00:00Z')} />);
        BukaFormTambah();

        PilihGambar();

        expect(await screen.findByText('QRIS terbaca, nominal akan terisi otomatis')).not.toBeNull();
        expect(screen.getByText(/TOKO SEMBAKO MAJU JAYA/)).not.toBeNull();
    });

    it('gambar tidak terbaca, atau bukan QRIS statis yang sah: peringatan jelas, gambar tetap boleh dipakai', async () => {
        vi.mocked(BacaQrDariBerkas).mockResolvedValueOnce(null);
        RenderUji(<HalamanMetodePembayaran {...BuatProps('2026-10-01T01:00:00Z')} />);
        BukaFormTambah();
        PilihGambar();
        expect(await screen.findByText('Nominal belum bisa otomatis')).not.toBeNull();
        expect(screen.getByText(/Kode QR belum terbaca/)).not.toBeNull();

        vi.mocked(BacaQrDariBerkas).mockResolvedValueOnce(vektor.TidakSah[3]?.Teks ?? '');
        PilihGambar();
        await waitFor(() => expect(screen.getByText(/isinya tidak utuh/)).not.toBeNull());
    });

    it('daftar metode: QRIS statis lama menawarkan "Isi nominal otomatis"; yang sudah aktif menawarkan "Matikan"', () => {
        const dasar = {
            Jenis: 'QrisStatis' as const,
            LabelJenis: 'QRIS statis',
            NamaBank: null,
            NomorRekening: null,
            NamaPemilikRekening: null,
            PersenBiaya: '0',
            TautanGambarQris: null,
            Aktif: true,
            Wajib: false,
        };
        const props = BuatProps('2026-10-01T01:00:00Z');
        RenderUji(
            <HalamanMetodePembayaran
                {...props}
                MetodePembayaran={[
                    { ...dasar, Uuid: 'a', Nama: 'QRIS Toko Lama', NominalOtomatis: false },
                    { ...dasar, Uuid: 'b', Nama: 'QRIS Toko Baru', NominalOtomatis: true },
                ]}
            />,
        );

        expect(screen.getByText(/Pelanggan mengetik nominal sendiri/)).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Isi nominal otomatis' })).not.toBeNull();
        expect(screen.getByText(/Nominal terisi otomatis di kasir/)).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Matikan' })).not.toBeNull();
        // BR-08.9 (D-355): tiap QRIS statis mengingatkan bahwa deteksi otomatis hanya aman untuk satu kasir.
        expect(screen.getAllByText('Deteksi otomatis dari notifikasi bank hanya aman untuk satu kasir.')).toHaveLength(
            2,
        );
    });
});

/*
 * D-353: gambar QRIS statis tidak wajib, dan QRIS yang dibayar lewat mesin EDC punya jenis sendiri (bukan Kartu EDC).
 */
describe('QRIS statis opsional dan QRIS (EDC)', () => {
    function BukaFormTambah() {
        fireEvent.click(screen.getByRole('button', { name: 'Tambah metode pembayaran' }));
    }

    it('QRIS statis: gambar berlabel opsional dan form terkirim tanpa gambar', () => {
        RenderUji(<HalamanMetodePembayaran {...BuatProps('2026-10-01T01:00:00Z')} />);
        BukaFormTambah();

        expect(screen.getByLabelText(/Gambar QRIS \(opsional\)/)).not.toBeNull();
        expect(screen.getByText('Deteksi otomatis hanya aman untuk satu kasir')).not.toBeNull();
        fireEvent.change(screen.getByLabelText(/Nama di kasir/), { target: { value: 'QRIS Toko' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan metode pembayaran' }));

        expect(kirimanForm.at(-1)).toMatchObject({
            metode: 'post',
            data: { Jenis: 'QrisStatis', Nama: 'QRIS Toko', GambarQris: null },
        });
    });

    it('QRIS (EDC): meminta bank mesin EDC, tanpa gambar QRIS, dengan contoh nama sendiri', () => {
        const props = BuatProps('2026-10-01T01:00:00Z');
        RenderUji(
            <HalamanMetodePembayaran
                {...props}
                JenisTersedia={[
                    { Nilai: 'Edc', Label: 'Kartu (EDC)' },
                    { Nilai: 'QrisEdc', Label: 'QRIS (EDC)' },
                ]}
                Bank={[{ Kode: 'BCA', Nama: 'Bank Central Asia', Jenis: 'Bank' }]}
            />,
        );
        BukaFormTambah();
        fireEvent.click(screen.getByRole('combobox', { name: /Jenis/ }));
        fireEvent.click(screen.getByRole('option', { name: 'QRIS (EDC)' }));

        expect(screen.getByText('Misal "QRIS EDC BCA". Tampil sebagai tombol di kasir.')).not.toBeNull();
        expect(screen.getByRole('combobox', { name: /Bank penerbit mesin EDC/ })).not.toBeNull();
        expect(screen.queryByLabelText(/Gambar QRIS/)).toBeNull();
    });
});
