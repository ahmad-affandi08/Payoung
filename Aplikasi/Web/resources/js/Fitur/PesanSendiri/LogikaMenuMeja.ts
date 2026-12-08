/**
 * Logika murni halaman pesan dari meja (D-373): bagian menu per kategori (tab menggulir ke bagiannya, bukan menyaring),
 * pencarian nama, kalimat pilihan di baris menu, alamat foto besar untuk lembar pilih menu, dan langkah perjalanan
 * pesanan. Tidak menghitung harga: harga dan total tetap dari server.
 */

export type ProdukBagian = {
    Uuid: string;
    Nama: string;
    UuidKategori: string | null;
    KelompokPilihan: unknown[];
    NamaAtributVarian?: string | null;
    Varian?: unknown[];
    Favorit?: boolean;
};

export type BagianMenu<P> = { Kunci: string; Nama: string; Produk: P[] };

export const KUNCI_FAVORIT = 'favorit';
export const KUNCI_LAINNYA = 'lainnya';

/** Teks pencarian dinormalkan: huruf kecil, spasi dirapikan. */
function Normalkan(teks: string): string {
    return teks.toLocaleLowerCase('id-ID').replace(/\s+/g, ' ').trim();
}

/** Produk yang namanya memuat semua kata yang dicari (urutan kata bebas). Cari kosong = semua produk. */
export function SaringCari<P extends ProdukBagian>(produk: P[], cari: string): P[] {
    const kata = Normalkan(cari).split(' ').filter(Boolean);

    if (kata.length === 0) {
        return produk;
    }

    return produk.filter((p) => {
        const nama = Normalkan(p.Nama);

        return kata.every((k) => nama.includes(k));
    });
}

/**
 * Bagian menu urut kategori server: kategori tanpa produk dilewati, produk tanpa kategori masuk "Lainnya" di akhir.
 * Favorit (pilihan toko) tidak dijadikan bagian di sini, karena tampil sebagai deret kartu di atasnya.
 */
export function SusunBagianMenu<P extends ProdukBagian>(
    kategori: { Uuid: string; Nama: string }[],
    produk: P[],
): BagianMenu<P>[] {
    const bagian = kategori
        .map((k) => ({ Kunci: k.Uuid, Nama: k.Nama, Produk: produk.filter((p) => p.UuidKategori === k.Uuid) }))
        .filter((b) => b.Produk.length > 0);
    const dikenal = new Set(kategori.map((k) => k.Uuid));
    const lain = produk.filter((p) => p.UuidKategori === null || !dikenal.has(p.UuidKategori));

    return lain.length > 0 ? [...bagian, { Kunci: KUNCI_LAINNYA, Nama: 'Lainnya', Produk: lain }] : bagian;
}

/** Keterangan singkat di bawah nama menu: pilih varian, atur pilihan, atau tidak ada. */
export function KeteranganPilihan(p: ProdukBagian): string | null {
    if ((p.Varian?.length ?? 0) > 0) {
        return `Pilih ${(p.NamaAtributVarian ?? 'varian').toLocaleLowerCase('id-ID')}`;
    }

    return p.KelompokPilihan.length > 0 ? 'Bisa atur pilihan' : null;
}

export function Berpilihan(p: ProdukBagian): boolean {
    return p.KelompokPilihan.length > 0 || (p.Varian?.length ?? 0) > 0;
}

/** Foto ukuran besar untuk lembar pilih menu: alamat gambar meja memakai `?ukuran=kecil|besar`. */
export function UrlGambarBesar(url: string | null): string | null {
    return url === null ? null : url.replace(/([?&])ukuran=kecil(?=&|$)/, '$1ukuran=besar');
}

/** Kunci bagian yang sedang terlihat: bagian terakhir yang bagian atasnya sudah melewati garis `batas` (px). */
export function PilihBagianAktif(posisiAtas: { Kunci: string; Atas: number }[], batas: number): string | null {
    let aktif: string | null = posisiAtas[0]?.Kunci ?? null;

    for (const b of posisiAtas) {
        if (b.Atas <= batas) {
            aktif = b.Kunci;
        }
    }

    return aktif;
}

export type KeadaanLangkah = 'selesai' | 'sekarang' | 'menunggu' | 'gagal';

export type LangkahPesanan = { Judul: string; Keterangan: string | null; Keadaan: KeadaanLangkah };

/**
 * Perjalanan pesanan bayar di kasir (D-338): terkirim, diterima kasir, lalu dibayar di kasir. Ditolak, kedaluwarsa,
 * dan tagihan dibatalkan menghentikan perjalanan di langkah itu dengan keterangannya.
 */
export function SusunLangkahPesanan(pesanan: {
    Status: 'MenungguKonfirmasi' | 'Diterima' | 'Ditolak' | 'Kedaluwarsa';
    Pembayaran?: 'BelumDibayar' | 'Dibayar' | 'Dibatalkan' | null;
    AlasanTolak: string | null;
}): LangkahPesanan[] {
    const terkirim: LangkahPesanan = { Judul: 'Pesanan terkirim', Keterangan: null, Keadaan: 'selesai' };
    const diterima = LangkahDiterima(pesanan.Status, pesanan.AlasanTolak);
    const bayar: LangkahPesanan =
        pesanan.Status !== 'Diterima'
            ? { Judul: 'Bayar di kasir', Keterangan: null, Keadaan: 'menunggu' }
            : pesanan.Pembayaran === 'Dibayar'
              ? { Judul: 'Sudah dibayar', Keterangan: null, Keadaan: 'selesai' }
              : pesanan.Pembayaran === 'Dibatalkan'
                ? { Judul: 'Tagihan dibatalkan', Keterangan: 'Panggil staf bila ada yang keliru', Keadaan: 'gagal' }
                : { Judul: 'Bayar di kasir', Keterangan: 'Bayar setelah selesai makan', Keadaan: 'sekarang' };

    return [terkirim, diterima, bayar];
}

function LangkahDiterima(status: string, alasanTolak: string | null): LangkahPesanan {
    switch (status) {
        case 'MenungguKonfirmasi':
            return { Judul: 'Diterima kasir', Keterangan: 'Menunggu kasir menerima pesanan', Keadaan: 'sekarang' };
        case 'Ditolak':
            return {
                Judul: 'Ditolak kasir',
                Keterangan: alasanTolak ? `Alasan: ${alasanTolak}` : null,
                Keadaan: 'gagal',
            };
        case 'Kedaluwarsa':
            return { Judul: 'Tidak diterima kasir', Keterangan: 'Tidak dikonfirmasi dalam 30 menit', Keadaan: 'gagal' };
        default:
            return { Judul: 'Diterima kasir', Keterangan: 'Pesanan diteruskan ke dapur', Keadaan: 'selesai' };
    }
}
