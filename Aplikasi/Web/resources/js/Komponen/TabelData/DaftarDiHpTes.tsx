import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import { PenyediaAksiHalaman } from '@/Komponen/Kelola/KonteksAksiHalaman';
import { BukaMenu } from '@/Pengujian/InteraksiRadix';
import { JejakHalaman } from '@/TataLetak/BagianTataLetak';

import TabelData from './TabelData';
import type { KolomTabel } from './Tipe';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/*
 * Daftar di HP (D-228). Sebelum ini halaman daftar membuka dengan dua sampai empat baris tombol sebelum satu
 * baris data pun terlihat. Sekarang: baris 1 kotak cari, baris 2 Filter + menu "Lainnya" + satu-satunya tombol
 * berwarna (aksi utama halaman). Baris data (D-360): status di kanan judul, pasangan label-nilai dalam kisi dua kolom.
 */

type Barang = { Uuid: string; Nama: string; Harga: string; Sku: string; Merek: string | null; Status: string };

const kolom: KolomTabel<Barang>[] = [
    {
        accessorKey: 'Nama',
        header: 'Nama',
        meta: { label: 'Nama', prioritas: 'utama', wajib: true },
        cell: ({ row }) => (
            <>
                <span className="block">{row.original.Nama}</span>
                <span className="block text-keterangan text-teks-sekunder">{`Kode ${row.original.Sku}`}</span>
            </>
        ),
    },
    { accessorKey: 'Sku', header: 'SKU', meta: { label: 'SKU', prioritas: 'penting' } },
    { accessorKey: 'Harga', header: 'Harga', meta: { label: 'Harga', angka: true, prioritas: 'penting' } },
    {
        id: 'Merek',
        accessorFn: (b) => b.Merek ?? '',
        header: 'Merek',
        meta: { label: 'Merek', prioritas: 'penting' },
        cell: ({ row }) => row.original.Merek ?? '—',
    },
    {
        id: 'Status',
        accessorKey: 'Status',
        header: 'Status',
        meta: { label: 'Status', prioritas: 'penting', sembunyiDiHpBila: 'Aktif' },
        cell: ({ row }) => <span data-testid={`status-${row.original.Uuid}`}>{row.original.Status}</span>,
    },
];

const awal = {
    Data: [
        { Uuid: '1', Nama: 'Air Mineral', Harga: '8000', Sku: 'PRD-1', Merek: null, Status: 'Aktif' },
        { Uuid: '2', Nama: 'Teh Botol', Harga: '5000', Sku: 'PRD-2', Merek: 'Sosro', Status: 'Nonaktif' },
    ],
    Meta: { Halaman: 1, PerHalaman: 25, Total: 2, JumlahHalaman: 1 },
};

function AturLebar(lebar: 'hp' | 'desktop') {
    window.matchMedia = (kueri: string) =>
        ({
            matches:
                (kueri === '(max-width: 639px)' && lebar === 'hp') ||
                (kueri === '(max-width: 1023px)' && lebar !== 'desktop'),
            media: kueri,
            onchange: null,
            addEventListener: () => undefined,
            removeEventListener: () => undefined,
            addListener: () => undefined,
            removeListener: () => undefined,
            dispatchEvent: () => false,
        }) as MediaQueryList;
}

const MatchMediaAsli = window.matchMedia;

function Halaman({ adaTabel = true }: { adaTabel?: boolean }) {
    return (
        <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
            <PenyediaAksiHalaman>
                <AksiHalaman
                    utama={<button type="button">Tambah barang</button>}
                    lainnya={[{ label: 'Impor dari Excel', href: '/kelola/barang/impor' }]}
                />
                {adaTabel ? (
                    <TabelData
                        id="barang"
                        label="Daftar barang"
                        kolom={kolom}
                        sumber={{ mode: 'server', alamat: '/kelola/barang', awal }}
                        ambilIdBaris={(b) => b.Uuid}
                        cari="Cari barang"
                        ekspor={{ alamat: '/kelola/barang/ekspor', label: 'Ekspor ke Excel' }}
                        saring={[
                            {
                                id: 'Status',
                                label: 'Status',
                                jenis: 'pilihanBanyak',
                                opsi: [{ nilai: 'A', label: 'A' }],
                            },
                        ]}
                        kosong={{ judul: 'Belum ada barang.' }}
                    />
                ) : null}
            </PenyediaAksiHalaman>
        </QueryClientProvider>
    );
}

afterEach(() => {
    cleanup();
    window.matchMedia = MatchMediaAsli;
});

describe('Daftar di HP (D-228)', () => {
    it('aksi utama pindah ke baris Filter bilah alat, aksi sekunder dan ekspor masuk menu Lainnya', () => {
        AturLebar('hp');
        render(<Halaman />);

        const slot = document.querySelector('[data-slot="aksi-utama-halaman"]');
        expect(slot).not.toBeNull();
        expect(within(slot as HTMLElement).getByRole('button', { name: 'Tambah barang' })).toBeTruthy();

        // Tidak ada tombol Impor/Ekspor berwarna sendiri-sendiri: keduanya hanya muncul di menu.
        expect(screen.queryByRole('link', { name: 'Impor dari Excel' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Ekspor ke Excel' })).toBeNull();

        BukaMenu(screen.getByRole('button', { name: 'Aksi lainnya' }));
        expect(screen.getByRole('menuitem', { name: 'Impor dari Excel' }).getAttribute('href')).toBe(
            '/kelola/barang/impor',
        );
        expect(screen.getByRole('menuitem', { name: 'Ekspor ke Excel' }).getAttribute('href')).toBe(
            '/kelola/barang/ekspor',
        );
    });

    it('di layar lebar aksi tetap tombol di atas tabel dan bilah alat tidak punya wadah aksi utama', () => {
        AturLebar('desktop');
        render(<Halaman />);

        expect(document.querySelector('[data-slot="aksi-utama-halaman"]')).toBeNull();
        expect(screen.getByRole('button', { name: 'Tambah barang' })).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Impor dari Excel' }).getAttribute('href')).toBe(
            '/kelola/barang/impor',
        );
        expect(screen.queryByRole('button', { name: 'Aksi lainnya' })).toBeNull();
    });

    it('halaman tanpa tabel memakai satu baris: aksi utama + menu Lainnya', () => {
        AturLebar('hp');
        render(<Halaman adaTabel={false} />);

        expect(screen.getByRole('button', { name: 'Tambah barang' })).toBeTruthy();
        BukaMenu(screen.getByRole('button', { name: 'Aksi lainnya' }));
        expect(screen.getByRole('menuitem', { name: 'Impor dari Excel' })).toBeTruthy();
    });

    it('D-360: pasangan label-nilai jadi kisi dua kolom, label kecil di atas nilai, bentuk kartu seragam', () => {
        AturLebar('hp');
        render(<Halaman />);

        const daftar = screen.getByRole('list', { name: 'Daftar barang' });
        const pasangan = daftar.querySelector('dl');

        expect(pasangan?.className).toContain('grid-cols-2');
        expect(pasangan?.className).not.toContain('flex-wrap');
        expect(within(daftar).getAllByText('SKU').length).toBe(2);
        expect(within(daftar).getByText('PRD-1')).toBeTruthy();
    });

    it('D-360: status keadaan biasa tidak diulang, status lain jadi lencana di kanan judul, nilai kosong dilewati', () => {
        AturLebar('hp');
        render(<Halaman />);

        const [airMineral, tehBotol] = screen.getByRole('list', { name: 'Daftar barang' }).querySelectorAll('li');

        expect(within(airMineral as HTMLElement).queryByTestId('status-1')).toBeNull();
        expect(within(airMineral as HTMLElement).queryByText('Merek')).toBeNull();
        expect(within(airMineral as HTMLElement).queryByText('—')).toBeNull();

        const status = within(tehBotol as HTMLElement).getByTestId('status-2');
        expect(status.closest('dl')).toBeNull();
        expect(status.parentElement?.className).toContain('shrink-0');
        // Status berketerangan panjang harus bisa turun baris, bukan menjepit judul.
        expect(status.parentElement?.className).toContain('max-w-full');
        expect(status.parentElement?.parentElement?.className).toContain('flex-wrap');
        expect(within(tehBotol as HTMLElement).getByText('Sosro')).toBeTruthy();
    });

    it('D-360: subjudul di dalam sel utama tidak ikut tebal', () => {
        AturLebar('hp');
        render(<Halaman />);

        const judul = screen.getByText('Kode PRD-1').parentElement;

        expect(judul?.className).toContain('font-semibold');
        expect(judul?.className).toContain('[&_.text-keterangan]:font-normal');
    });
});

describe('Aksi sekunder: tab baru dan nonaktif (D-228)', () => {
    function HalamanAksi() {
        return (
            <PenyediaAksiHalaman>
                <AksiHalaman
                    lainnya={[
                        { label: 'Lihat status', href: '/status', tabBaru: true },
                        { label: 'Susutkan', saatKlik: () => undefined, nonaktif: true },
                    ]}
                />
            </PenyediaAksiHalaman>
        );
    }

    it('layar lebar: tautan tab baru memakai target _blank dan aksi nonaktif tidak bisa ditekan', () => {
        AturLebar('desktop');
        render(<HalamanAksi />);

        const tautan = screen.getByRole('link', { name: 'Lihat status' });
        expect(tautan.getAttribute('target')).toBe('_blank');
        expect(tautan.getAttribute('rel')).toBe('noreferrer');
        expect((screen.getByRole('button', { name: 'Susutkan' }) as HTMLButtonElement).disabled).toBe(true);
    });

    it('HP: butir yang sama ada di menu Lainnya, tautan tab baru tetap target _blank', () => {
        AturLebar('hp');
        render(<HalamanAksi />);

        BukaMenu(screen.getByRole('button', { name: 'Aksi lainnya' }));
        expect(screen.getByRole('menuitem', { name: 'Lihat status' }).getAttribute('target')).toBe('_blank');
        expect(screen.getByRole('menuitem', { name: 'Susutkan' }).getAttribute('aria-disabled')).toBe('true');
    });
});

describe('Halaman rincian: langkah berikutnya + menu Lainnya (D-228)', () => {
    function HalamanRincian() {
        return (
            <PenyediaAksiHalaman>
                <AksiHalaman
                    langkah={[
                        { label: 'Konfirmasi pesanan', saatKlik: () => undefined },
                        { label: 'Kirim barang', saatKlik: () => undefined },
                    ]}
                    lainnya={[
                        { label: 'Ubah draf', href: '/ubah' },
                        { label: 'Batalkan', saatKlik: () => undefined, bahaya: true },
                    ]}
                />
            </PenyediaAksiHalaman>
        );
    }

    it('layar lebar: semua aksi tetap tombol, aksi merusak berteks merah', () => {
        AturLebar('desktop');
        render(<HalamanRincian />);

        expect(screen.getByRole('button', { name: 'Konfirmasi pesanan' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Kirim barang' })).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Ubah draf' }).getAttribute('href')).toBe('/ubah');
        expect(screen.getByRole('button', { name: 'Batalkan' }).className).toContain('text-bahaya');
    });

    it('HP: hanya langkah pertama jadi tombol, langkah lain, ubah, dan batalkan masuk menu Lainnya', () => {
        AturLebar('hp');
        render(<HalamanRincian />);

        expect(screen.getByRole('button', { name: 'Konfirmasi pesanan' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Kirim barang' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Batalkan' })).toBeNull();

        BukaMenu(screen.getByRole('button', { name: 'Aksi lainnya' }));
        expect(screen.getByRole('menuitem', { name: 'Kirim barang' })).toBeTruthy();
        expect(screen.getByRole('menuitem', { name: 'Ubah draf' })).toBeTruthy();
        expect(screen.getByRole('menuitem', { name: 'Batalkan' }).className).toContain('text-bahaya');
    });
});

describe('Halaman rincian dengan tabel di HP (D-228)', () => {
    it('aksi rincian tetap di bawah judul, tidak dipindah ke bilah alat tabel rincian barang', () => {
        AturLebar('hp');
        render(
            <QueryClientProvider client={new QueryClient()}>
                <PenyediaAksiHalaman>
                    <AksiHalaman
                        keterangan={<span>Draf</span>}
                        langkah={[{ label: 'Kirim transfer', saatKlik: () => undefined }]}
                        lainnya={[{ label: 'Batalkan draf', saatKlik: () => undefined, bahaya: true }]}
                    />
                    <TabelData
                        id="barang-rincian"
                        label="Daftar barang"
                        kolom={kolom}
                        sumber={{ mode: 'lokal', data: awal.Data }}
                        ambilIdBaris={(b) => b.Uuid}
                        kosong={{ judul: 'Kosong' }}
                    />
                </PenyediaAksiHalaman>
            </QueryClientProvider>,
        );

        const slot = document.querySelector('[data-slot="aksi-utama-halaman"]') as HTMLElement;
        expect(within(slot).queryByRole('button', { name: 'Kirim transfer' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Kirim transfer' })).toBeTruthy();
        expect(screen.getByText('Draf')).toBeTruthy();
        BukaMenu(screen.getAllByRole('button', { name: 'Aksi lainnya' })[0] as HTMLElement);
        expect(screen.getByRole('menuitem', { name: 'Batalkan draf' })).toBeTruthy();
    });
});

describe('Tombol banyak tidak terpotong di HP (D-228)', () => {
    it('wadah aksi utama membungkus dan setiap tombol punya lebar minimum, jadi tidak ada yang keluar layar', () => {
        AturLebar('hp');
        render(
            <QueryClientProvider client={new QueryClient()}>
                <PenyediaAksiHalaman>
                    <AksiHalaman>
                        <button type="button">Permintaan stok</button>
                        <button type="button">Retur ke Gudang</button>
                        <button type="button">Buat transfer</button>
                    </AksiHalaman>
                    <TabelData
                        id="barang-banyak"
                        label="Daftar barang"
                        kolom={kolom}
                        sumber={{ mode: 'lokal', data: awal.Data }}
                        ambilIdBaris={(b) => b.Uuid}
                        kosong={{ judul: 'Kosong' }}
                    />
                </PenyediaAksiHalaman>
            </QueryClientProvider>,
        );

        const slot = document.querySelector('[data-slot="aksi-utama-halaman"]') as HTMLElement;
        expect(within(slot).getAllByRole('button')).toHaveLength(3);
        expect(slot.className).toContain('flex-wrap');
        expect(slot.className).toContain('[&>*]:min-w-28');
    });
});

describe('Jejak halaman di HP (D-228)', () => {
    it('jejak tanpa tautan disembunyikan di HP, jejak yang punya jalan kembali tetap tampil', () => {
        const bagian = render(<JejakHalaman jejak={[{ label: 'Kopi Nusantara' }, { label: 'Produk' }]} />);
        expect(screen.getByRole('navigation', { name: 'Jejak halaman' }).className).toContain('max-sm:hidden');
        bagian.unmount();

        const bagianBeranda = render(
            <JejakHalaman jejak={[{ label: 'Kopi Nusantara' }, { label: 'Pengaturan', href: '/kelola/pengaturan' }]} />,
        );
        expect(screen.getByRole('navigation', { name: 'Jejak halaman' }).className).not.toContain('max-sm:hidden');
        // D-274: tautan Beranda otomatis di butir pertama tidak dihitung sebagai jalan kembali.
        bagianBeranda.unmount();
        render(<JejakHalaman jejak={[{ label: 'Beranda', href: '/kelola' }, { label: 'Produk' }]} />);
        expect(screen.getByRole('navigation', { name: 'Jejak halaman' }).className).toContain('max-sm:hidden');
    });
});
