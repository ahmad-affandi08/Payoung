import { Head } from '@inertiajs/react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import {
    ArrowLeftIcon,
    CheckIcon,
    ChevronRightIcon,
    MinusIcon,
    NotebookPenIcon,
    PlusIcon,
    QrCodeIcon,
    SearchIcon,
    Trash2Icon,
    UtensilsIcon,
    WalletIcon,
    WifiOffIcon,
    XIcon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';

import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangTeksPanjang from '@/Komponen/Formulir/BidangTeksPanjang';
import Tombol from '@/Komponen/Formulir/Tombol';
import GambarProduk from '@/Komponen/Katalog/GambarProduk';
import { LogoToko } from '@/Komponen/TokoOnline/KepalaToko';
import KeadaanKosong from '@/Komponen/Katalog/KeadaanKosong';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Komponen/Ui/sheet';
import { Skeleton } from '@/Komponen/Ui/skeleton';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import {
    AlihkanPilihan,
    BacaKeranjang,
    BacaRiwayatPesanan,
    BATAS_JUMLAH,
    CatatRiwayatPesanan,
    HapusRiwayatPesanan,
    HitungJumlahItem,
    PeriksaPilihan,
    SimpanKeranjang,
    TambahKeKeranjang,
    TandaiRiwayatSelesai,
    UbahJumlah,
    type BarisKeranjang,
    type KelompokPilihanMenu,
} from '@/Fitur/PesanSendiri/Keranjang';
import {
    Berpilihan,
    KeteranganPilihan,
    KUNCI_FAVORIT,
    PilihBagianAktif,
    SaringCari,
    SusunBagianMenu,
    SusunLangkahPesanan,
    UrlGambarBesar,
    type KeadaanLangkah,
} from '@/Fitur/PesanSendiri/LogikaMenuMeja';
import { cn } from '@/Komponen/Ui/utils';
import { FormatRupiah } from '@/Pustaka/Format';
import { KunciKueri } from '@/Pustaka/KunciKueri';
import { BuatUlid } from '@/Pustaka/Ulid';

/** PRD v2.06: varian produk (anak varian); `Harga` null = belum berharga (tidak bisa dipilih). */
export type VarianMenu = {
    Uuid: string;
    Nama: string;
    Atribut: { Nama: string; Nilai: string }[];
    Harga: string | null;
    Tersedia: boolean;
};

export type ProdukMenu = {
    Uuid: string;
    /** Null untuk induk varian (satuan milik anak varian). */
    UuidProdukSatuan: string | null;
    Nama: string;
    UuidKategori: string | null;
    /** Induk varian: harga varian termurah. */
    Harga: string;
    UrlGambar: string | null;
    /** K-16: pilihan pemilik toko, tampil di deret Favorit (D-373). */
    Favorit?: boolean;
    KelompokPilihan: KelompokPilihanMenu[];
    NamaAtributVarian?: string | null;
    Varian?: VarianMenu[];
};

export type PropsPesanSendiri = {
    Aktif: boolean;
    Toko: { Nama: string; NamaOutlet: string; UrlLogo?: string | null } | null;
    Meja: { Nama: string } | null;
    Token: string;
    Slug: string;
    Menu: { Kategori: { Uuid: string; Nama: string }[]; Produk: ProdukMenu[] };
    /** SLS-04: `Qris` true bila gerbang & sakelar QRIS toko siap, sehingga tamu bisa bayar dari HP. */
    Pembayaran?: { Qris: boolean };
};

type TagihanQrisMeja = {
    Jumlah: string;
    Status: string;
    SudahDibayar: boolean;
    KedaluwarsaPada: string;
    Qr: string | null;
    UrlBayar: string | null;
};

type PesananQrisMeja = {
    KodeAkses: string;
    Nomor: string;
    Status: string;
    LabelStatus: string;
    PerluBayar: boolean;
    SudahDibayar: boolean;
    Total: string;
};

/** Menu disegarkan tiap 30 detik (BR-17.2: produk yang ditandai habis di POS langsung hilang dari HP tamu). */
const JEDA_MENU_MS = 30000;

/** Perkiraan total dari server (PRD v2.06); pesanan lama tanpa perkiraan = null. */
export type PerkiraanTotal = {
    Diskon: string;
    BiayaLayanan: string;
    Pajak: { Kode: string; Nama: string; Tarif: string; Jumlah: string }[];
    PajakTermasukHarga: string;
    Pembulatan: string;
    Total: string;
};

type HasilHitung = {
    Baris: {
        UuidProduk: string;
        NamaProduk: string;
        Jumlah: string;
        HargaSatuan: string;
        HargaPilihan: string;
        Total: string;
    }[];
    Subtotal: string;
    Catatan: string;
} & Partial<PerkiraanTotal>;

export type StatusPesanan = 'MenungguKonfirmasi' | 'Diterima' | 'Ditolak' | 'Kedaluwarsa';

/** D-338: keadaan tagihan meja setelah kasir menerima pesanan. Null atau tidak ada = belum diterima atau server lama. */
export type PembayaranPesanan = 'BelumDibayar' | 'Dibayar' | 'Dibatalkan';

type PesananTamu = {
    Uuid: string;
    Nomor: string;
    Status: StatusPesanan;
    Pembayaran?: PembayaranPesanan | null;
    Baris: { Uuid: string; NamaProduk: string; Jumlah: string; Pilihan: { Nama: string }[]; Catatan: string | null }[];
    Subtotal: string;
    Perkiraan?: PerkiraanTotal | null;
    AlasanTolak: string | null;
};

/** Galat berformat `{"Galat": {"Kode", "Pesan"}}` dari server. */
export class GalatPesanSendiri extends Error {
    constructor(
        public readonly kode: string,
        pesan: string,
        public readonly status: number,
    ) {
        super(pesan);
    }
}

const JEDA_POLLING_MS = 5000;
const JEDA_POLLING_BAYAR_MS = 15000;

function CekNol(nilai: string | undefined): boolean {
    return nilai === undefined || /^-?0+(\.0+)?$/.test(nilai);
}

/**
 * Rincian perkiraan total (PRD v2.06): subtotal, diskon, biaya layanan, pajak per jenis, total. Semua angka dari
 * server; halaman tidak menghitung sendiri.
 */
export function RincianPerkiraan({ subtotal, perkiraan }: { subtotal: string; perkiraan: Partial<PerkiraanTotal> }) {
    const baris: { label: string; nilai: string; kurang?: boolean }[] = [
        { label: 'Subtotal', nilai: subtotal },
        ...(CekNol(perkiraan.Diskon) ? [] : [{ label: 'Diskon', nilai: perkiraan.Diskon ?? '0', kurang: true }]),
        ...(CekNol(perkiraan.BiayaLayanan) ? [] : [{ label: 'Biaya layanan', nilai: perkiraan.BiayaLayanan ?? '0' }]),
        ...(perkiraan.Pajak ?? []).map((p) => ({ label: `${p.Nama} ${p.Tarif}%`, nilai: p.Jumlah })),
    ];

    return (
        <dl className="flex flex-col gap-1">
            {baris.map((b) => (
                <div key={b.label} className="flex items-center justify-between gap-3 text-isi text-teks-sekunder">
                    <dt>{b.label}</dt>
                    <dd className="tabular-nums">
                        {b.kurang ? '−' : ''}
                        {FormatRupiah(b.nilai)}
                    </dd>
                </div>
            ))}
            {CekNol(perkiraan.PajakTermasukHarga) ? null : (
                <p className="text-keterangan text-teks-sekunder">
                    Harga sudah termasuk pajak {FormatRupiah(perkiraan.PajakTermasukHarga ?? '0')}.
                </p>
            )}
            <div className="flex items-center justify-between gap-3 pt-1 text-judul font-extrabold text-teks-utama">
                <dt>Perkiraan total</dt>
                <dd className="tabular-nums">{FormatRupiah(perkiraan.Total ?? subtotal)}</dd>
            </div>
        </dl>
    );
}

/** Nama varian tampil untuk baris keranjang (null bila bukan varian). */
function AmbilNamaVarian(produk: ProdukMenu | undefined, uuidVarian: string | undefined): string | null {
    return uuidVarian === undefined ? null : (produk?.Varian?.find((v) => v.Uuid === uuidVarian)?.Nama ?? null);
}

async function KirimJson<T>(url: string, badan: unknown, sinyal?: AbortSignal): Promise<T> {
    let respons: Response;

    try {
        respons = await fetch(url, {
            method: badan === undefined ? 'GET' : 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            ...(badan === undefined ? {} : { body: JSON.stringify(badan) }),
            ...(sinyal ? { signal: sinyal } : {}),
        });
    } catch {
        throw new GalatPesanSendiri('TanpaKoneksi', 'Tidak ada koneksi internet. Periksa sinyal lalu coba lagi.', 0);
    }

    const isi = (await respons.json().catch(() => null)) as { Galat?: { Kode: string; Pesan: string } } | null;

    if (!respons.ok) {
        throw new GalatPesanSendiri(
            isi?.Galat?.Kode ?? 'GalatServer',
            isi?.Galat?.Pesan ?? 'Terjadi masalah. Coba lagi sebentar lagi.',
            respons.status,
        );
    }

    return isi as T;
}

/** Jumlah tanpa nol desimal ("2.0000" → "2"). */
function FormatJumlah(nilai: string): string {
    return nilai.includes('.') ? nilai.replace(/\.?0+$/, '') : nilai;
}

function useDaring(): boolean {
    const [daring, AturDaring] = useState(() => (typeof navigator === 'undefined' ? true : navigator.onLine));

    useEffect(() => {
        const Hidup = () => AturDaring(true);
        const Mati = () => AturDaring(false);
        window.addEventListener('online', Hidup);
        window.addEventListener('offline', Mati);

        return () => {
            window.removeEventListener('online', Hidup);
            window.removeEventListener('offline', Mati);
        };
    }, []);

    return daring;
}

const infoStatus: Record<
    StatusPesanan,
    { jenis: 'sukses' | 'peringatan' | 'bahaya' | 'netral'; label: string; pesan: string }
> = {
    MenungguKonfirmasi: {
        jenis: 'peringatan',
        label: 'Menunggu konfirmasi',
        pesan: 'Menunggu konfirmasi staf. Halaman ini diperbarui otomatis.',
    },
    Diterima: {
        jenis: 'sukses',
        label: 'Diterima',
        pesan: 'Pesanan diteruskan ke dapur. Bayar di kasir setelah selesai.',
    },
    Ditolak: { jenis: 'bahaya', label: 'Ditolak', pesan: 'Pesanan ditolak staf.' },
    Kedaluwarsa: {
        jenis: 'netral',
        label: 'Kedaluwarsa',
        pesan: 'Pesanan tidak dikonfirmasi dalam 30 menit. Silakan pesan ulang atau panggil staf.',
    },
};

type InfoPesanan = {
    jenis: 'sukses' | 'peringatan' | 'bahaya' | 'netral';
    label: string;
    pesan: string;
    selesai: boolean;
};

/**
 * Label, pesan, dan apakah pesanan sudah dalam keadaan akhir (D-338). Pesanan yang diterima kasir mengikuti keadaan
 * tagihan mejanya: dibayar → "Sudah dibayar", dibatalkan → "Dibatalkan", selain itu masih "Diterima, bayar di kasir".
 * Keadaan akhir (termasuk ditolak dan kedaluwarsa) membuat kartu "Pesanan terakhir" hilang pada pembukaan berikutnya.
 */
export function InfoPesananTamu(pesanan: Pick<PesananTamu, 'Status' | 'Pembayaran'>): InfoPesanan {
    if (pesanan.Status === 'Diterima' && pesanan.Pembayaran === 'Dibayar') {
        return {
            jenis: 'sukses',
            label: 'Sudah dibayar',
            pesan: 'Pesanan sudah dibayar. Terima kasih sudah memesan!',
            selesai: true,
        };
    }

    if (pesanan.Status === 'Diterima' && pesanan.Pembayaran === 'Dibatalkan') {
        return {
            jenis: 'netral',
            label: 'Dibatalkan',
            pesan: 'Tagihan meja ini dibatalkan oleh kasir. Panggil staf bila ada yang keliru.',
            selesai: true,
        };
    }

    return {
        ...infoStatus[pesanan.Status],
        selesai: pesanan.Status !== 'MenungguKonfirmasi' && pesanan.Status !== 'Diterima',
    };
}

/**
 * F-17 Self-Order QR Meja (X12, SLS-04): halaman publik ringan tanpa login. Menu per kategori → keranjang (disimpan di
 * perangkat tamu) → nama & catatan opsional → "Kirim pesanan" → status dipantau tiap 5 detik sampai staf menerima
 * atau menolak. Harga, subtotal, dan validasi pilihan selalu dari server (web publik tidak menghitung harga).
 */
export default function HalamanPesanSendiri({ Aktif, Toko, Meja, Token, Slug, Menu, Pembayaran }: PropsPesanSendiri) {
    const alamat = `/${Slug}/meja/${Token}`;
    const daring = useDaring();

    if (Meja === null || Toko === null) {
        return (
            <KerangkaPublik judul="QR meja tidak dikenal">
                <section className="flex flex-col gap-2 py-10">
                    <JudulHalaman skala="ringkas">QR meja tidak dikenal</JudulHalaman>
                    <p className="text-isi text-teks-sekunder">
                        QR ini sudah diganti atau tautannya salah. Minta QR terbaru ke staf, atau pesan langsung ke
                        staf.
                    </p>
                </section>
            </KerangkaPublik>
        );
    }

    return (
        <KerangkaPublik
            judul={`Meja ${Meja.Nama} | ${Toko.Nama}`}
            kepala={
                <>
                    {/* D-373: kepala pendek (toko & outlet), nomor meja di kartu putih yang menumpang di bawahnya. */}
                    <header className="bg-brand-gelap text-permukaan">
                        <div className="mx-auto flex max-w-2xl items-center gap-3 px-4 pt-4 pb-14">
                            <LogoToko nama={Toko.Nama} url={Toko.UrlLogo} />
                            <div className="min-w-0">
                                <p className="truncate text-subjudul font-bold">{Toko.Nama}</p>
                                <p className="truncate text-label text-brand-gelap-teks">{Toko.NamaOutlet}</p>
                            </div>
                        </div>
                    </header>
                    <div className="relative mx-auto -mt-10 max-w-2xl px-4">
                        <section
                            aria-label="Meja"
                            className="flex items-center gap-3 rounded-panel border border-garis bg-permukaan p-3"
                        >
                            <span
                                aria-hidden="true"
                                className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-panel bg-brand-lembut px-1 text-subjudul font-bold text-brand-gelap tabular-nums"
                            >
                                {Meja.Nama.length <= 3 ? Meja.Nama : <UtensilsIcon className="size-5" />}
                            </span>
                            <div className="min-w-0 flex-1">
                                <JudulHalaman skala="ringkas">Meja {Meja.Nama}</JudulHalaman>
                                <p className="text-keterangan text-teks-sekunder">
                                    {Aktif
                                        ? 'Pesan dari HP, langsung terkirim ke kasir'
                                        : 'Belum menerima pesanan lewat QR'}
                                </p>
                            </div>
                            {Aktif ? (
                                <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-brand-lembut px-2.5 py-1 text-keterangan font-bold text-brand-gelap">
                                    {Pembayaran?.Qris === true ? (
                                        <QrCodeIcon aria-hidden="true" className="size-3.5" />
                                    ) : (
                                        <WalletIcon aria-hidden="true" className="size-3.5" />
                                    )}
                                    {Pembayaran?.Qris === true ? 'Kasir / QRIS' : 'Bayar di kasir'}
                                </span>
                            ) : null}
                        </section>
                    </div>
                </>
            }
        >
            {daring ? null : (
                <div
                    role="status"
                    className="flex items-center gap-2 rounded-3xl border border-peringatan bg-peringatan-lembut p-3 text-label text-teks-utama"
                >
                    <WifiOffIcon aria-hidden="true" className="size-4 shrink-0 text-peringatan" />
                    Tidak ada koneksi internet. Keranjang tetap tersimpan. Kirim pesanan setelah tersambung lagi.
                </div>
            )}
            {Aktif ? (
                <PemesananAktif
                    alamat={alamat}
                    token={Token}
                    menuAwal={Menu}
                    daring={daring}
                    qris={Pembayaran?.Qris === true}
                />
            ) : (
                <Pemberitahuan jenis="info" judul="Pesan sendiri belum aktif">
                    Outlet ini belum menerima pesanan lewat QR. Silakan pesan langsung ke staf.
                </Pemberitahuan>
            )}
        </KerangkaPublik>
    );
}

function KerangkaPublik({ judul, kepala, children }: { judul: string; kepala?: ReactNode; children: ReactNode }) {
    return (
        <>
            <Head title={judul} />
            <div className="min-h-screen bg-latar text-isi text-teks-utama">
                {kepala}
                <main className="mx-auto flex w-full max-w-2xl flex-col gap-4 px-4 pt-4 pb-32">{children}</main>
            </div>
        </>
    );
}

type PropsPemesanan = {
    alamat: string;
    token: string;
    menuAwal: PropsPesanSendiri['Menu'];
    daring: boolean;
    qris: boolean;
};

function useMenuTersegarkan(alamat: string, token: string, menuAwal: PropsPesanSendiri['Menu'], daring: boolean) {
    const kueri = useQuery({
        queryKey: KunciKueri.PesanSendiri.Menu(token),
        queryFn: ({ signal }) => KirimJson<PropsPesanSendiri['Menu']>(`${alamat}/menu`, undefined, signal),
        initialData: menuAwal,
        staleTime: JEDA_MENU_MS,
        refetchInterval: daring ? JEDA_MENU_MS : false,
        refetchOnWindowFocus: true,
        retry: false,
    });

    return kueri.data;
}

function PemesananAktif({ alamat, token, menuAwal, daring, qris }: PropsPemesanan) {
    const menu = useMenuTersegarkan(alamat, token, menuAwal, daring);
    const [bayarQris, AturBayarQris] = useState<string | null>(null);
    const [keranjang, AturKeranjang] = useState<BarisKeranjang[]>(() => BacaKeranjang(token));
    const [riwayat, AturRiwayat] = useState<string[]>(() => BacaRiwayatPesanan(token));
    const [cari, AturCari] = useState('');
    const [produkDipilih, AturProdukDipilih] = useState<ProdukMenu | null>(null);
    const [keranjangTerbuka, AturKeranjangTerbuka] = useState(false);
    const [lihatStatus, AturLihatStatus] = useState<string | null>(null);
    const produkPerUuid = useMemo(() => new Map(menu.Produk.map((p) => [p.Uuid, p])), [menu.Produk]);

    useEffect(() => SimpanKeranjang(token, keranjang), [token, keranjang]);

    const hitung = useHitungKeranjang(alamat, token, keranjang);
    const jumlahItem = HitungJumlahItem(keranjang);
    const jumlahPerProduk = useMemo(() => {
        const peta = new Map<string, number>();

        for (const b of keranjang) {
            peta.set(b.UuidProduk, (peta.get(b.UuidProduk) ?? 0) + b.Jumlah);
        }

        return peta;
    }, [keranjang]);

    const TambahProduk = (produk: ProdukMenu) => {
        if (Berpilihan(produk)) {
            AturProdukDipilih(produk);
            return;
        }

        AturKeranjang((lama) =>
            TambahKeKeranjang(lama, { Uuid: BuatUlid(), UuidProduk: produk.Uuid, Jumlah: 1, Pilihan: [], Catatan: '' }),
        );
    };
    // Pengatur jumlah di baris menu (hanya menu tanpa pilihan): mengurangi baris terakhir menu itu di keranjang.
    const UbahJumlahMenu = (produk: ProdukMenu, jumlahBaru: number) => {
        const sekarang = jumlahPerProduk.get(produk.Uuid) ?? 0;

        if (jumlahBaru > sekarang) {
            TambahProduk(produk);
            return;
        }

        AturKeranjang((lama) => {
            const terakhir = lama.filter((b) => b.UuidProduk === produk.Uuid).at(-1);

            return terakhir ? UbahJumlah(lama, terakhir.Uuid, terakhir.Jumlah - 1) : lama;
        });
    };

    // Kartu "Pesanan terakhir" ditutup tamu, atau pesanannya sudah tidak dikenal server.
    const TutupRiwayatTerakhir = () => {
        const terakhir = riwayat[0];

        if (terakhir !== undefined) {
            AturRiwayat(HapusRiwayatPesanan(token, terakhir));
        }
    };

    if (bayarQris !== null) {
        return (
            <PanelBayarQris
                alamat={alamat}
                token={token}
                kodeAkses={bayarQris}
                saatKembali={() => AturBayarQris(null)}
            />
        );
    }

    if (lihatStatus !== null) {
        return (
            <PanelStatusPesanan
                alamat={alamat}
                token={token}
                uuid={lihatStatus}
                saatKembali={() => AturLihatStatus(null)}
            />
        );
    }

    if (keranjangTerbuka) {
        return (
            <PanelPesanan
                alamat={alamat}
                keranjang={keranjang}
                produkPerUuid={produkPerUuid}
                hitung={hitung}
                daring={daring}
                qris={qris}
                aturKeranjang={AturKeranjang}
                saatTutup={() => AturKeranjangTerbuka(false)}
                saatBayarQris={(kodeAkses) => {
                    AturKeranjang([]);
                    AturKeranjangTerbuka(false);
                    AturBayarQris(kodeAkses);
                }}
                saatTerkirim={(uuid) => {
                    AturRiwayat(CatatRiwayatPesanan(token, uuid));
                    AturKeranjang([]);
                    AturKeranjangTerbuka(false);
                    AturLihatStatus(uuid);
                }}
            />
        );
    }

    return (
        <>
            {riwayat[0] ? (
                <RingkasanPesananTerakhir
                    alamat={alamat}
                    token={token}
                    uuid={riwayat[0]}
                    saatLihat={() => AturLihatStatus(riwayat[0] ?? null)}
                    saatTutup={TutupRiwayatTerakhir}
                />
            ) : null}

            {menu.Produk.length === 0 ? (
                <KeadaanKosong judul="Menu belum tersedia" ilustrasi>
                    Belum ada menu yang bisa dipesan lewat QR. Silakan pesan langsung ke staf.
                </KeadaanKosong>
            ) : (
                <DaftarMenu
                    menu={menu}
                    cari={cari}
                    aturCari={AturCari}
                    jumlahPerProduk={jumlahPerProduk}
                    saatTambah={TambahProduk}
                    saatUbahJumlah={UbahJumlahMenu}
                />
            )}

            {produkDipilih ? (
                <LembarPilihan
                    produk={produkDipilih}
                    saatTutup={() => AturProdukDipilih(null)}
                    saatTambah={(baris) => {
                        AturKeranjang((lama) => TambahKeKeranjang(lama, baris));
                        AturProdukDipilih(null);
                    }}
                />
            ) : null}

            {jumlahItem > 0 ? (
                <div className="fixed inset-x-0 bottom-0 z-40 px-3 pt-2 pb-3 tepi-bawah-aman">
                    <button
                        type="button"
                        onClick={() => AturKeranjangTerbuka(true)}
                        aria-label={`Lihat pesanan | ${String(jumlahItem)} item`}
                        className="mx-auto flex w-full max-w-2xl items-center gap-3 rounded-panel bg-brand-gelap p-2.5 pr-4 text-left text-permukaan focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <span
                            aria-hidden="true"
                            className="grid size-11 shrink-0 place-items-center rounded-kontrol bg-aksen text-subjudul font-extrabold text-teks-utama tabular-nums"
                        >
                            {jumlahItem}
                        </span>
                        <span className="flex min-w-0 flex-1 flex-col">
                            <span className="text-subjudul font-bold tabular-nums">
                                {hitung.data ? FormatRupiah(hitung.data.Total ?? hitung.data.Subtotal) : 'Menghitung…'}
                            </span>
                            <span className="text-keterangan text-brand-gelap-teks">Perkiraan total</span>
                        </span>
                        <span className="flex shrink-0 items-center gap-1 text-isi font-bold">
                            Lihat pesanan
                            <ChevronRightIcon aria-hidden="true" className="size-5" />
                        </span>
                    </button>
                </div>
            ) : null}
        </>
    );
}

type PropsDaftarMenu = {
    menu: PropsPesanSendiri['Menu'];
    cari: string;
    aturCari: (cari: string) => void;
    jumlahPerProduk: Map<string, number>;
    saatTambah: (produk: ProdukMenu) => void;
    saatUbahJumlah: (produk: ProdukMenu, jumlah: number) => void;
};

/**
 * Daftar menu (D-373, pola halaman merchant GoFood/GrabFood): cari, tab kategori menempel yang menggulir ke bagiannya
 * dan ikut menyala saat bagian itu terlihat, deret Favorit bergambar, lalu satu bagian per kategori berisi baris menu
 * dengan foto di kanan.
 */
function DaftarMenu({ menu, cari, aturCari, jumlahPerProduk, saatTambah, saatUbahJumlah }: PropsDaftarMenu) {
    const favorit = menu.Produk.filter((p) => p.Favorit === true);
    const bagian = SusunBagianMenu(menu.Kategori, menu.Produk);
    const tab = [
        ...(favorit.length > 0 ? [{ Kunci: KUNCI_FAVORIT, Nama: 'Favorit' }] : []),
        ...bagian.map((b) => ({ Kunci: b.Kunci, Nama: b.Nama })),
    ];
    const mencari = cari.trim() !== '';
    const hasil = mencari ? SaringCari(menu.Produk, cari) : [];
    const [aktif, AturAktif] = useState<string | null>(tab[0]?.Kunci ?? null);
    const navRef = useRef<HTMLElement | null>(null);

    // Tab menyala mengikuti bagian yang sedang terlihat di bawah bilah tab.
    useEffect(() => {
        if (mencari) {
            return;
        }

        let bingkai = 0;
        const Periksa = () => {
            bingkai = 0;
            const batas = (navRef.current?.getBoundingClientRect().bottom ?? 0) + 8;
            const posisi = Array.from(document.querySelectorAll<HTMLElement>('[data-bagian-menu]')).map((el) => ({
                Kunci: el.dataset.bagianMenu ?? '',
                Atas: el.getBoundingClientRect().top,
            }));
            const kunci = PilihBagianAktif(posisi, batas);

            if (kunci !== null) {
                AturAktif(kunci);
            }
        };
        const SaatGulir = () => {
            if (bingkai === 0) {
                bingkai = window.requestAnimationFrame(Periksa);
            }
        };
        window.addEventListener('scroll', SaatGulir, { passive: true });

        return () => {
            window.removeEventListener('scroll', SaatGulir);
            window.cancelAnimationFrame(bingkai);
        };
    }, [mencari]);

    // Tab aktif digeser ke dalam pandangan bila bilah tab lebih lebar dari layar.
    useEffect(() => {
        const nav = navRef.current;
        const tombol = nav?.querySelector<HTMLElement>(`[data-tab-menu="${aktif ?? ''}"]`);

        if (nav && tombol && typeof nav.scrollTo === 'function') {
            nav.scrollTo({ left: Math.max(0, tombol.offsetLeft - 16), behavior: 'smooth' });
        }
    }, [aktif]);

    const KeBagian = (kunci: string) => {
        AturAktif(kunci);
        document.getElementById(`bagian-menu-${kunci}`)?.scrollIntoView?.({ behavior: 'smooth', block: 'start' });
    };

    const Baris = (produk: ProdukMenu) => (
        <BarisMenu
            key={produk.Uuid}
            produk={produk}
            jumlah={jumlahPerProduk.get(produk.Uuid) ?? 0}
            saatTambah={() => saatTambah(produk)}
            saatUbahJumlah={(n) => saatUbahJumlah(produk, n)}
        />
    );

    return (
        <div className="flex flex-col gap-4">
            <label className="relative block">
                <span className="sr-only">Cari menu</span>
                <SearchIcon
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-teks-sekunder"
                />
                <input
                    type="search"
                    value={cari}
                    onChange={(e) => aturCari(e.target.value)}
                    placeholder="Cari menu"
                    className="h-12 w-full rounded-panel border border-garis bg-permukaan pr-4 pl-11 text-subjudul text-teks-utama placeholder:text-teks-sekunder focus-visible:border-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                />
            </label>

            {mencari ? (
                <section aria-label="Hasil pencarian" className="flex flex-col gap-2">
                    <p className="text-label text-teks-sekunder" role="status" aria-live="polite">
                        {hasil.length > 0
                            ? `${String(hasil.length)} menu ditemukan`
                            : `Menu "${cari.trim()}" tidak ada`}
                    </p>
                    {hasil.length > 0 ? (
                        <ul aria-label="Daftar menu" className={kelasDaftarBaris}>
                            {hasil.map(Baris)}
                        </ul>
                    ) : (
                        <div>
                            <Tombol varian="sekunder" onClick={() => aturCari('')}>
                                Lihat semua menu
                            </Tombol>
                        </div>
                    )}
                </section>
            ) : (
                <>
                    {tab.length > 1 ? (
                        <nav
                            ref={navRef}
                            aria-label="Kategori menu"
                            className="sticky top-0 z-10 -mx-4 overflow-x-auto border-b border-garis bg-latar px-4"
                        >
                            <div className="flex w-max gap-5">
                                {tab.map((t) => (
                                    <button
                                        key={t.Kunci}
                                        type="button"
                                        data-tab-menu={t.Kunci}
                                        aria-current={aktif === t.Kunci ? 'true' : undefined}
                                        onClick={() => KeBagian(t.Kunci)}
                                        className={cn(
                                            'min-h-11 border-b-[3px] text-isi font-bold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none',
                                            aktif === t.Kunci
                                                ? 'border-brand-gelap text-teks-utama'
                                                : 'border-transparent text-teks-sekunder',
                                        )}
                                    >
                                        {t.Nama}
                                    </button>
                                ))}
                            </div>
                        </nav>
                    ) : null}

                    {favorit.length > 0 ? (
                        <section
                            id={`bagian-menu-${KUNCI_FAVORIT}`}
                            data-bagian-menu={KUNCI_FAVORIT}
                            aria-labelledby="judul-bagian-favorit"
                            className="flex scroll-mt-16 flex-col gap-2"
                        >
                            <div className="flex items-baseline justify-between gap-3">
                                <h2 id="judul-bagian-favorit" className="text-subjudul font-bold text-teks-utama">
                                    Favorit
                                </h2>
                                <span className="text-keterangan text-teks-sekunder">Pilihan toko</span>
                            </div>
                            <ul aria-label="Menu favorit" className="-mx-4 flex gap-3 overflow-x-auto px-4 pb-1">
                                {favorit.map((produk) => (
                                    <KartuFavorit
                                        key={produk.Uuid}
                                        produk={produk}
                                        jumlah={jumlahPerProduk.get(produk.Uuid) ?? 0}
                                        saatTambah={() => saatTambah(produk)}
                                    />
                                ))}
                            </ul>
                        </section>
                    ) : null}

                    {bagian.map((b) => (
                        <section
                            key={b.Kunci}
                            id={`bagian-menu-${b.Kunci}`}
                            data-bagian-menu={b.Kunci}
                            aria-labelledby={`judul-bagian-${b.Kunci}`}
                            className="flex scroll-mt-16 flex-col gap-2"
                        >
                            <div className="flex items-baseline justify-between gap-3">
                                <h2 id={`judul-bagian-${b.Kunci}`} className="text-subjudul font-bold text-teks-utama">
                                    {b.Nama}
                                </h2>
                                <span className="text-keterangan text-teks-sekunder">{b.Produk.length} menu</span>
                            </div>
                            <ul aria-label={`Menu ${b.Nama}`} className={kelasDaftarBaris}>
                                {b.Produk.map(Baris)}
                            </ul>
                        </section>
                    ))}
                </>
            )}
        </div>
    );
}

const kelasDaftarBaris =
    '-mx-4 flex flex-col divide-y divide-garis border-y border-garis bg-permukaan sm:mx-0 sm:rounded-panel sm:border-x';

type PropsBarisMenu = {
    produk: ProdukMenu;
    jumlah: number;
    saatTambah: () => void;
    saatUbahJumlah: (jumlah: number) => void;
};

/**
 * Satu menu: nama, keterangan pilihan, harga di kiri, foto di kanan dengan tombol Tambah menempel di bawahnya. Menu
 * tanpa pilihan yang sudah di pesanan berganti pengatur jumlah. Menu berpilihan tetap Tambah (membuka lembar pilihan)
 * dan menyebut jumlahnya di pesanan.
 */
function BarisMenu({ produk, jumlah, saatTambah, saatUbahJumlah }: PropsBarisMenu) {
    const keterangan = KeteranganPilihan(produk);
    const berpilihan = Berpilihan(produk);

    return (
        <li className="relative flex gap-3 px-4 pt-3.5 pb-5">
            {jumlah > 0 ? (
                <span aria-hidden="true" className="absolute inset-y-3.5 left-0 w-1 rounded-r-full bg-aksen" />
            ) : null}
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <p className="text-subjudul font-bold break-words text-teks-utama">{produk.Nama}</p>
                {keterangan ? <p className="text-keterangan text-teks-sekunder">{keterangan}</p> : null}
                <p className="mt-auto pt-2 text-isi font-bold whitespace-nowrap text-teks-utama tabular-nums">
                    {(produk.Varian?.length ?? 0) > 0 ? 'Mulai ' : ''}
                    {FormatRupiah(produk.Harga)}
                </p>
                {jumlah > 0 && berpilihan ? (
                    <p className="text-keterangan font-bold text-brand">{jumlah} di pesanan</p>
                ) : null}
            </div>
            <div className="relative size-24 shrink-0">
                <GambarProduk
                    nama={produk.Nama}
                    url={produk.UrlGambar}
                    ukuran="besar"
                    className="flex size-24 rounded-panel bg-brand-lembut"
                />
                <div className="absolute inset-x-0 -bottom-5 flex justify-center">
                    {jumlah > 0 && !berpilihan ? (
                        <PengaturJumlah label={produk.Nama} jumlah={jumlah} saatUbah={saatUbahJumlah} ringkas />
                    ) : (
                        <button
                            type="button"
                            onClick={saatTambah}
                            aria-label={`Tambah ${produk.Nama}`}
                            className="group grid min-h-11 place-items-center px-1 focus-visible:outline-none"
                        >
                            <span className="rounded-full border-2 border-brand-gelap bg-permukaan px-4 py-1 text-label font-bold text-brand-gelap group-focus-visible:ring-2 group-focus-visible:ring-brand">
                                Tambah
                            </span>
                        </button>
                    )}
                </div>
            </div>
        </li>
    );
}

/** Kartu deret Favorit: foto besar, nama dua baris, harga, dan tombol + (angka jumlah bila sudah di pesanan). */
function KartuFavorit({ produk, jumlah, saatTambah }: { produk: ProdukMenu; jumlah: number; saatTambah: () => void }) {
    return (
        <li className="w-40 shrink-0 overflow-hidden rounded-panel border border-garis bg-permukaan">
            <div className="relative">
                <GambarProduk
                    nama={produk.Nama}
                    url={produk.UrlGambar}
                    ukuran="besar"
                    className="flex aspect-[4/3] w-full bg-brand-lembut"
                />
                <button
                    type="button"
                    onClick={saatTambah}
                    aria-label={`Tambah ${produk.Nama}`}
                    className={cn(
                        'absolute right-1 bottom-1 grid size-11 place-items-center rounded-full focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none',
                    )}
                >
                    <span
                        className={cn(
                            'grid size-8 place-items-center rounded-full border-2 text-label font-bold tabular-nums',
                            jumlah > 0
                                ? 'border-brand-gelap bg-brand-gelap text-permukaan'
                                : 'border-brand-gelap bg-permukaan text-brand-gelap',
                        )}
                    >
                        {jumlah > 0 ? jumlah : <PlusIcon aria-hidden="true" className="size-4" />}
                    </span>
                </button>
            </div>
            <div className="flex flex-col gap-1 p-2.5">
                <p className="line-clamp-2 min-h-10 text-label font-bold text-teks-utama">{produk.Nama}</p>
                <p className="text-label font-bold text-teks-utama tabular-nums">
                    {(produk.Varian?.length ?? 0) > 0 ? 'Mulai ' : ''}
                    {FormatRupiah(produk.Harga)}
                </p>
            </div>
        </li>
    );
}

const JEDA_HITUNG_MS = 300;

/** Nilai yang baru diteruskan setelah tidak berubah selama `jeda` ms (ketukan +/− beruntun = satu permintaan). */
function useNilaiTertunda<T>(nilai: T, jeda: number): T {
    const [tertunda, AturTertunda] = useState(nilai);

    useEffect(() => {
        const pewaktu = window.setTimeout(() => AturTertunda(nilai), jeda);

        return () => window.clearTimeout(pewaktu);
    }, [nilai, jeda]);

    return tertunda;
}

function useHitungKeranjang(alamat: string, token: string, keranjang: BarisKeranjang[]) {
    const tanda = useNilaiTertunda(
        JSON.stringify(
            keranjang.map((b) => ({
                UuidProduk: b.UuidProduk,
                ...(b.UuidVarian ? { UuidVarian: b.UuidVarian } : {}),
                Jumlah: b.Jumlah,
                Pilihan: b.Pilihan,
            })),
        ),
        JEDA_HITUNG_MS,
    );
    const kosong = tanda === '[]';

    return useQuery({
        queryKey: KunciKueri.PesanSendiri.Hitung(token, tanda),
        queryFn: ({ signal }) =>
            KirimJson<HasilHitung>(`${alamat}/hitung`, { Baris: JSON.parse(tanda) as unknown }, signal),
        enabled: !kosong,
        placeholderData: keepPreviousData,
        staleTime: 30_000,
        retry: false,
    });
}

export type PropsLembarPilihan = {
    produk: ProdukMenu;
    saatTutup: () => void;
    saatTambah: (baris: BarisKeranjang) => void;
};

export function LembarPilihan({ produk, saatTutup, saatTambah }: PropsLembarPilihan) {
    const [dipilih, AturDipilih] = useState<string[]>([]);
    const [jumlah, AturJumlah] = useState(1);
    const [catatan, AturCatatan] = useState('');
    const [coba, AturCoba] = useState(false);
    const daftarVarian = produk.Varian ?? [];
    const [varian, AturVarian] = useState<string | null>(() =>
        daftarVarian.filter((v) => v.Tersedia).length === 1
            ? (daftarVarian.find((v) => v.Tersedia)?.Uuid ?? null)
            : null,
    );
    const varianDipilih = daftarVarian.find((v) => v.Uuid === varian);
    const labelVarian = produk.NamaAtributVarian ?? 'Varian';
    const masalah =
        daftarVarian.length > 0 && !varianDipilih
            ? `Pilih ${labelVarian.toLowerCase()} dulu.`
            : PeriksaPilihan(produk.KelompokPilihan, dipilih);

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        AturCoba(true);

        if (masalah === null) {
            saatTambah({
                Uuid: BuatUlid(),
                UuidProduk: produk.Uuid,
                ...(varianDipilih ? { UuidVarian: varianDipilih.Uuid } : {}),
                Jumlah: jumlah,
                Pilihan: dipilih,
                Catatan: catatan.trim(),
            });
        }
    };

    return (
        <Sheet open onOpenChange={(terbuka) => (terbuka ? undefined : saatTutup())}>
            <SheetContent
                side="bottom"
                showCloseButton={false}
                className="mx-auto max-h-[92vh] w-full max-w-2xl gap-0 overflow-y-auto rounded-t-3xl p-0"
            >
                <SheetClose asChild>
                    <button
                        type="button"
                        aria-label="Tutup"
                        className="absolute top-3 right-3 z-10 grid size-11 place-items-center rounded-full border border-garis bg-permukaan text-teks-utama focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                    >
                        <XIcon aria-hidden="true" className="size-5" />
                    </button>
                </SheetClose>
                {produk.UrlGambar ? (
                    <GambarProduk
                        nama={produk.Nama}
                        url={UrlGambarBesar(produk.UrlGambar)}
                        ukuran="besar"
                        className="flex aspect-[16/10] max-h-64 w-full shrink-0 bg-brand-lembut"
                    />
                ) : null}
                <SheetHeader className="px-4 pt-4 pb-3">
                    <SheetTitle className={cn('text-judul font-bold text-teks-utama', produk.UrlGambar ? '' : 'pr-12')}>
                        {produk.Nama}
                    </SheetTitle>
                    <SheetDescription className="text-subjudul font-bold text-teks-utama tabular-nums">
                        {varianDipilih?.Harga
                            ? FormatRupiah(varianDipilih.Harga)
                            : `${daftarVarian.length > 0 ? 'Mulai ' : ''}${FormatRupiah(produk.Harga)}`}
                    </SheetDescription>
                </SheetHeader>
                <form onSubmit={Kirim} noValidate className="flex flex-col">
                    {daftarVarian.length > 0 ? (
                        <fieldset className="flex flex-col border-t-8 border-latar px-4 py-3">
                            <legend className="contents">
                                <span className="flex items-center justify-between gap-3 pb-1">
                                    <span className="text-subjudul font-bold text-teks-utama">{labelVarian}</span>
                                    <LabelAturan wajib maks={1} />
                                </span>
                            </legend>
                            {daftarVarian.map((v) => (
                                <label
                                    key={v.Uuid}
                                    className={cn(
                                        'flex min-h-12 items-center justify-between gap-3 border-b border-latar text-subjudul last:border-b-0 has-focus-visible:ring-2 has-focus-visible:ring-brand',
                                        v.Tersedia ? 'text-teks-utama' : 'text-teks-sekunder',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name={`varian-${produk.Uuid}`}
                                        checked={varian === v.Uuid}
                                        disabled={!v.Tersedia}
                                        onChange={() => AturVarian(v.Uuid)}
                                        className="sr-only"
                                    />
                                    <span>{v.Nama}</span>
                                    <span className="flex items-center gap-3">
                                        <span className="text-isi text-teks-sekunder tabular-nums">
                                            {v.Tersedia && v.Harga ? FormatRupiah(v.Harga) : 'Habis'}
                                        </span>
                                        <TandaPilih aktif={varian === v.Uuid} bulat />
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                    ) : null}
                    {produk.KelompokPilihan.map((k) => (
                        <fieldset key={k.Uuid} className="flex flex-col border-t-8 border-latar px-4 py-3">
                            <legend className="contents">
                                <span className="flex items-center justify-between gap-3 pb-1">
                                    <span className="text-subjudul font-bold text-teks-utama">{k.Nama}</span>
                                    <LabelAturan wajib={k.MinimalPilih > 0} maks={k.MaksimalPilih} />
                                </span>
                            </legend>
                            {k.Pilihan.map((p) => (
                                <label
                                    key={p.Uuid}
                                    className="flex min-h-12 items-center justify-between gap-3 border-b border-latar text-subjudul text-teks-utama last:border-b-0 has-focus-visible:ring-2 has-focus-visible:ring-brand"
                                >
                                    <input
                                        type={k.MaksimalPilih === 1 ? 'radio' : 'checkbox'}
                                        name={k.Uuid}
                                        checked={dipilih.includes(p.Uuid)}
                                        onChange={() => AturDipilih((lama) => AlihkanPilihan(k, lama, p.Uuid))}
                                        onClick={() => {
                                            // Radio yang sudah terpilih bisa dibatalkan di kelompok opsional.
                                            if (
                                                k.MaksimalPilih === 1 &&
                                                k.MinimalPilih === 0 &&
                                                dipilih.includes(p.Uuid)
                                            ) {
                                                AturDipilih((lama) => lama.filter((u) => u !== p.Uuid));
                                            }
                                        }}
                                        className="sr-only"
                                    />
                                    <span>{p.Nama}</span>
                                    <span className="flex items-center gap-3">
                                        {/^0+(\.0+)?$/.test(p.Harga) ? null : (
                                            <span className="text-isi text-teks-sekunder tabular-nums">
                                                +{FormatRupiah(p.Harga)}
                                            </span>
                                        )}
                                        <TandaPilih aktif={dipilih.includes(p.Uuid)} bulat={k.MaksimalPilih === 1} />
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                    ))}
                    <div className="border-t-8 border-latar px-4 py-3">
                        <BidangTeks
                            label="Catatan untuk dapur (opsional)"
                            nilai={catatan}
                            saatBerubah={AturCatatan}
                            keterangan="Misal tidak pedas atau es dipisah"
                            maxLength={100}
                        />
                    </div>
                    {coba && masalah ? (
                        <div className="px-4 pb-2">
                            <Pemberitahuan jenis="peringatan">{masalah}</Pemberitahuan>
                        </div>
                    ) : null}
                    <div className="sticky bottom-0 flex items-center gap-3 border-t border-garis bg-permukaan px-4 py-3 tepi-bawah-aman">
                        <PengaturJumlah
                            label={produk.Nama}
                            jumlah={jumlah}
                            saatUbah={(n) => AturJumlah(Math.max(1, n))}
                        />
                        <div className="flex-1 [&>button]:w-full">
                            <Tombol type="submit" ukuran="besar">
                                Tambah ke pesanan
                            </Tombol>
                        </div>
                    </div>
                </form>
            </SheetContent>
        </Sheet>
    );
}

/** Label aturan kelompok pilihan: Wajib/Opsional dan berapa yang boleh dipilih. */
function LabelAturan({ wajib, maks }: { wajib: boolean; maks: number }) {
    return (
        <span
            className={cn(
                'shrink-0 rounded-kontrol px-2 py-0.5 text-keterangan font-bold',
                wajib ? 'bg-peringatan-lembut text-peringatan' : 'bg-brand-lembut text-brand-gelap',
            )}
        >
            {wajib ? 'Wajib' : 'Opsional'}
            {maks > 1 ? ` | maks ${String(maks)}` : ' | pilih 1'}
        </span>
    );
}

/** Tanda pilihan di kanan baris (radio bulat / kotak centang); input aslinya `sr-only` di label yang sama. */
function TandaPilih({ aktif, bulat }: { aktif: boolean; bulat: boolean }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'grid size-6 shrink-0 place-items-center border-2',
                bulat ? 'rounded-full' : 'rounded-md',
                aktif ? 'border-brand-gelap bg-brand-gelap text-permukaan' : 'border-garis-input',
            )}
        >
            {aktif ? <CheckIcon className="size-3.5" /> : null}
        </span>
    );
}

export function PengaturJumlah({
    label,
    jumlah,
    saatUbah,
    ringkas = false,
}: {
    label: string;
    jumlah: number;
    saatUbah: (jumlah: number) => void;
    /** Ukuran kecil untuk baris menu & isi pesanan; area ketuk tetap 44px di layar sentuh. */
    ringkas?: boolean;
}) {
    const ukuranTombol = ringkas ? 'size-9 pointer-coarse:size-11' : 'size-11';

    return (
        <div
            className="flex w-fit items-center rounded-full bg-brand-gelap p-0.5 text-permukaan"
            role="group"
            aria-label={`Jumlah ${label}`}
        >
            <button
                type="button"
                onClick={() => saatUbah(jumlah - 1)}
                aria-label={`Kurangi ${label}`}
                className={`flex ${ukuranTombol} items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-aksen focus-visible:outline-none`}
            >
                <MinusIcon aria-hidden="true" className="size-4" />
            </button>
            <span className="min-w-7 text-center font-bold tabular-nums" aria-live="polite">
                {jumlah}
            </span>
            <button
                type="button"
                onClick={() => saatUbah(jumlah + 1)}
                disabled={jumlah >= BATAS_JUMLAH}
                aria-label={`Tambah ${label}`}
                className={`flex ${ukuranTombol} items-center justify-center rounded-full bg-aksen text-teks-utama focus-visible:ring-2 focus-visible:ring-permukaan focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60`}
            >
                <PlusIcon aria-hidden="true" className="size-4" />
            </button>
        </div>
    );
}

type PropsPanelPesanan = {
    alamat: string;
    keranjang: BarisKeranjang[];
    produkPerUuid: Map<string, ProdukMenu>;
    hitung: ReturnType<typeof useHitungKeranjang>;
    daring: boolean;
    qris: boolean;
    aturKeranjang: (ubah: (lama: BarisKeranjang[]) => BarisKeranjang[]) => void;
    saatTutup: () => void;
    saatTerkirim: (uuid: string) => void;
    saatBayarQris: (kodeAkses: string) => void;
};

type CaraBayar = 'Kasir' | 'Qris';

/** Gulir ke atas saat berganti layar (status, pesanan, QRIS); peramban uji tanpa `scrollTo` dilewati. */
function useGulirKeAtas() {
    useEffect(() => {
        try {
            window.scrollTo({ top: 0 });
        } catch {
            // Lingkungan tanpa scrollTo.
        }
    }, []);
}

/** Kepala layar turunan (pesanan, status, QRIS): tombol kembali ke menu + judul bagian. */
function KepalaLayar({ judul, saatKembali }: { judul: string; saatKembali: () => void }) {
    return (
        <div className="flex items-center gap-1">
            <button
                type="button"
                onClick={saatKembali}
                aria-label="Kembali"
                className="-ml-2 grid size-11 shrink-0 place-items-center rounded-full text-teks-utama hover:bg-permukaan-redup focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
            >
                <ArrowLeftIcon aria-hidden="true" className="size-5" />
            </button>
            <h2 className="text-judul font-bold text-teks-utama">{judul}</h2>
        </div>
    );
}

/**
 * Halaman pesanan (D-373): isi pesanan dengan pengatur jumlah, catatan per menu, tambah menu lain, nama & catatan
 * untuk kasir, cara bayar (kasir atau QRIS) sebagai pilihan, rincian perkiraan dari server, dan satu tombol kirim
 * yang menempel di bawah.
 */
function PanelPesanan({
    alamat,
    keranjang,
    produkPerUuid,
    hitung,
    daring,
    qris,
    aturKeranjang,
    saatTutup,
    saatTerkirim,
    saatBayarQris,
}: PropsPanelPesanan) {
    const [nama, AturNama] = useState('');
    const [catatan, AturCatatan] = useState('');
    const [cara, AturCara] = useState<CaraBayar>(qris ? 'Qris' : 'Kasir');
    const [catatanTerbuka, AturCatatanTerbuka] = useState<string[]>([]);
    // Uuid kiriman tetap sama saat dicoba ulang (idempoten), dan diganti bila keranjang, nama, atau catatan berubah.
    const kiriman = useRef<{ tanda: string; uuid: string } | null>(null);
    useGulirKeAtas();

    const BuatBadan = () => {
        const tanda = JSON.stringify([keranjang, nama.trim(), catatan.trim()]);

        if (kiriman.current?.tanda !== tanda) {
            kiriman.current = { tanda, uuid: BuatUlid() };
        }

        return {
            Uuid: kiriman.current.uuid,
            NamaPemesan: nama.trim() === '' ? null : nama.trim(),
            Catatan: catatan.trim() === '' ? null : catatan.trim(),
            Baris: keranjang.map((b) => ({
                Uuid: b.Uuid,
                UuidProduk: b.UuidProduk,
                ...(b.UuidVarian ? { UuidVarian: b.UuidVarian } : {}),
                Jumlah: b.Jumlah,
                Pilihan: b.Pilihan,
                Catatan: b.Catatan === '' ? null : b.Catatan,
            })),
        };
    };

    const kirim = useMutation({
        mutationFn: () =>
            KirimJson<{ Uuid: string; Nomor: string; Status: StatusPesanan }>(`${alamat}/pesan`, BuatBadan()),
        onSuccess: (hasil) => saatTerkirim(hasil.Uuid),
    });
    // SLS-04: bayar sekarang dengan QRIS dari HP; pesanan dibuat menunggu pembayaran lalu layar QR dibuka.
    const kirimQris = useMutation({
        mutationFn: () => KirimJson<PesananQrisMeja>(`${alamat}/pesan-qris`, BuatBadan()),
        onSuccess: (hasil) => saatBayarQris(hasil.KodeAkses),
    });
    const pakaiQris = qris && cara === 'Qris';
    const sibuk = kirim.isPending || kirimQris.isPending;

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();

        if (sibuk) {
            return;
        }

        if (pakaiQris) {
            kirimQris.mutate();
        } else {
            kirim.mutate();
        }
    };

    const galatHitung = hitung.error instanceof GalatPesanSendiri ? hitung.error.message : null;
    const galatKirim = kirim.error ?? kirimQris.error;
    const total = hitung.data ? FormatRupiah(hitung.data.Total ?? hitung.data.Subtotal) : null;

    return (
        <section aria-label="Pesanan Anda" className="flex flex-col gap-3">
            <KepalaLayar judul="Pesanan Anda" saatKembali={saatTutup} />
            <form onSubmit={Kirim} noValidate className="flex flex-col gap-3">
                <div className="rounded-panel border border-garis bg-permukaan px-4 py-1">
                    {keranjang.length === 0 ? (
                        <p className="py-3 text-teks-sekunder">Pesanan masih kosong. Tambah menu dulu.</p>
                    ) : (
                        <ul aria-label="Isi pesanan" className="flex flex-col divide-y divide-garis">
                            {keranjang.map((b, i) => {
                                const produk = produkPerUuid.get(b.UuidProduk);
                                const namaPilihan = (produk?.KelompokPilihan ?? [])
                                    .flatMap((k) => k.Pilihan)
                                    .filter((p) => b.Pilihan.includes(p.Uuid))
                                    .map((p) => p.Nama);
                                const totalBaris = hitung.data?.Baris[i]?.Total;
                                const namaVarian = AmbilNamaVarian(produk, b.UuidVarian);
                                const namaTampil = produk
                                    ? `${produk.Nama}${namaVarian ? ` — ${namaVarian}` : ''}`
                                    : 'Menu tidak tersedia';
                                const bukaCatatan = b.Catatan !== '' || catatanTerbuka.includes(b.Uuid);

                                return (
                                    <li key={b.Uuid} className="flex gap-3 py-3">
                                        <GambarProduk
                                            nama={produk?.Nama ?? '?'}
                                            url={produk?.UrlGambar ?? null}
                                            className="flex size-14 shrink-0 rounded-kontrol bg-brand-lembut"
                                        />
                                        <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <p className="text-subjudul font-bold break-words">{namaTampil}</p>
                                                    {namaPilihan.length > 0 ? (
                                                        <p className="text-keterangan text-teks-sekunder">
                                                            {namaPilihan.join(', ')}
                                                        </p>
                                                    ) : null}
                                                </div>
                                                <span className="shrink-0 text-right text-isi font-bold tabular-nums">
                                                    {totalBaris ? FormatRupiah(totalBaris) : '…'}
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between gap-2">
                                                <PengaturJumlah
                                                    label={namaTampil}
                                                    jumlah={b.Jumlah}
                                                    ringkas
                                                    saatUbah={(n) =>
                                                        aturKeranjang((lama) => UbahJumlah(lama, b.Uuid, n))
                                                    }
                                                />
                                                <div className="flex items-center">
                                                    {bukaCatatan ? null : (
                                                        <button
                                                            type="button"
                                                            onClick={() => AturCatatanTerbuka((l) => [...l, b.Uuid])}
                                                            aria-label={`Tambah catatan ${namaTampil}`}
                                                            title="Tambah catatan"
                                                            className="grid size-11 place-items-center rounded-full text-brand hover:bg-permukaan-redup focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                                                        >
                                                            <NotebookPenIcon aria-hidden="true" className="size-5" />
                                                        </button>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            aturKeranjang((lama) => UbahJumlah(lama, b.Uuid, 0))
                                                        }
                                                        aria-label={`Hapus ${namaTampil}`}
                                                        title="Hapus"
                                                        className="grid size-11 place-items-center rounded-full text-bahaya hover:bg-permukaan-redup focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                                                    >
                                                        <Trash2Icon aria-hidden="true" className="size-5" />
                                                    </button>
                                                </div>
                                            </div>
                                            {bukaCatatan ? (
                                                <BidangTeks
                                                    label={`Catatan ${namaTampil} (opsional)`}
                                                    nilai={b.Catatan}
                                                    saatBerubah={(nilai) =>
                                                        aturKeranjang((lama) =>
                                                            lama.map((x) =>
                                                                x.Uuid === b.Uuid ? { ...x, Catatan: nilai } : x,
                                                            ),
                                                        )
                                                    }
                                                    maxLength={100}
                                                />
                                            ) : null}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <button
                        type="button"
                        onClick={saatTutup}
                        className="flex min-h-12 w-full items-center gap-2 border-t border-garis text-isi font-bold text-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                    >
                        <PlusIcon aria-hidden="true" className="size-4" />
                        Tambah menu lain
                    </button>
                </div>

                <div className="flex flex-col gap-3 rounded-panel border border-garis bg-permukaan p-4">
                    <BidangTeks
                        label="Nama pemesan (opsional)"
                        nilai={nama}
                        saatBerubah={AturNama}
                        maxLength={60}
                        autoComplete="name"
                    />
                    <BidangTeksPanjang
                        label="Catatan pesanan (opsional)"
                        nilai={catatan}
                        saatBerubah={AturCatatan}
                        maksimal={200}
                        baris={2}
                    />
                </div>

                {qris ? (
                    <fieldset className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-4">
                        <legend className="contents">
                            <span className="text-subjudul font-bold text-teks-utama">Cara bayar</span>
                        </legend>
                        {(
                            [
                                {
                                    Nilai: 'Qris',
                                    Judul: 'Bayar QRIS sekarang',
                                    Keterangan: 'Bayar dari HP, pesanan langsung diteruskan',
                                    Ikon: QrCodeIcon,
                                },
                                {
                                    Nilai: 'Kasir',
                                    Judul: 'Bayar di kasir',
                                    Keterangan: 'Kasir menerima pesanan dulu, bayar setelah selesai',
                                    Ikon: WalletIcon,
                                },
                            ] as const
                        ).map((c) => (
                            <label
                                key={c.Nilai}
                                className={cn(
                                    'flex min-h-14 cursor-pointer items-center gap-3 rounded-panel border-2 px-3 py-2.5 has-focus-visible:ring-2 has-focus-visible:ring-brand',
                                    cara === c.Nilai ? 'border-brand-gelap bg-brand-lembut' : 'border-garis',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="cara-bayar"
                                    checked={cara === c.Nilai}
                                    onChange={() => AturCara(c.Nilai)}
                                    className="sr-only"
                                />
                                <TandaPilih aktif={cara === c.Nilai} bulat />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="text-subjudul font-bold text-teks-utama">{c.Judul}</span>
                                    <span className="text-keterangan text-teks-sekunder">{c.Keterangan}</span>
                                </span>
                                <c.Ikon aria-hidden="true" className="size-5 shrink-0 text-brand" />
                            </label>
                        ))}
                    </fieldset>
                ) : null}

                <div className="flex flex-col gap-1 rounded-panel border border-garis bg-permukaan p-4">
                    {hitung.isPending && keranjang.length > 0 ? (
                        <Skeleton className="h-5 w-full" aria-label="Menghitung total" />
                    ) : hitung.data ? (
                        <RincianPerkiraan subtotal={hitung.data.Subtotal} perkiraan={hitung.data} />
                    ) : (
                        <div className="flex items-center justify-between gap-3 text-subjudul font-semibold">
                            <span>Perkiraan total</span>
                            <span className="tabular-nums">–</span>
                        </div>
                    )}
                    <p className="text-keterangan text-teks-sekunder">
                        {hitung.data?.Catatan ?? 'Perkiraan. Total akhir mengikuti tagihan di kasir.'}
                    </p>
                </div>

                {galatHitung ? <Pemberitahuan jenis="bahaya">{galatHitung}</Pemberitahuan> : null}
                {galatKirim ? (
                    <Pemberitahuan jenis="bahaya">
                        {galatKirim instanceof GalatPesanSendiri
                            ? galatKirim.message
                            : 'Pesanan gagal dikirim. Coba lagi.'}
                    </Pemberitahuan>
                ) : null}
                {daring ? null : (
                    <p className="text-keterangan text-teks-sekunder">Menunggu koneksi internet untuk mengirim.</p>
                )}

                <div className="fixed inset-x-0 bottom-0 z-40 border-t border-garis bg-permukaan px-4 pt-3 pb-3 tepi-bawah-aman">
                    <div className="mx-auto max-w-2xl [&>button]:w-full">
                        <Tombol
                            type="submit"
                            ukuran="besar"
                            memproses={sibuk}
                            disabled={keranjang.length === 0 || !daring || galatHitung !== null}
                        >
                            {pakaiQris ? 'Pesan dan bayar QRIS' : 'Kirim pesanan'}
                            {total ? ` | ${total}` : ''}
                        </Tombol>
                    </div>
                </div>
            </form>
        </section>
    );
}

function useStatusPesanan(alamat: string, token: string, uuid: string) {
    return useQuery({
        queryKey: KunciKueri.PesanSendiri.Status(token, uuid),
        queryFn: ({ signal }) => KirimJson<PesananTamu>(`${alamat}/pesanan/${uuid}`, undefined, signal),
        // Terus dipantau sampai ada keputusan kasir, lalu (pelan) sampai tagihan meja dibayar atau dibatalkan.
        refetchInterval: (kueri) => {
            const data = kueri.state.data;

            if (!data || data.Status === 'MenungguKonfirmasi') {
                return JEDA_POLLING_MS;
            }

            return data.Status === 'Diterima' && data.Pembayaran === 'BelumDibayar' ? JEDA_POLLING_BAYAR_MS : false;
        },
        retry: false,
    });
}

function RingkasanPesananTerakhir({
    alamat,
    token,
    uuid,
    saatLihat,
    saatTutup,
}: {
    alamat: string;
    token: string;
    uuid: string;
    saatLihat: () => void;
    saatTutup: () => void;
}) {
    const status = useStatusPesanan(alamat, token, uuid);
    const info = status.data ? InfoPesananTamu(status.data) : null;
    const selesai = info?.selesai === true;
    // Pesanan yang tidak dikenal lagi (meja diganti, data dibersihkan) tidak perlu diingat.
    const hilang = status.error instanceof GalatPesanSendiri && status.error.status === 404;

    // Keadaan akhir cukup ditampilkan sekali: pada pembukaan halaman berikutnya kartunya sudah tidak ada.
    useEffect(() => {
        if (selesai) {
            TandaiRiwayatSelesai(token, uuid);
        }
    }, [selesai, token, uuid]);

    useEffect(() => {
        if (hilang) {
            saatTutup();
        }
    }, [hilang, saatTutup]);

    if (!status.data || info === null) {
        return null;
    }

    return (
        <section
            aria-label="Pesanan terakhir"
            className="flex flex-wrap items-center justify-between gap-2 rounded-3xl bg-permukaan p-4"
        >
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <p className="font-mono text-label">{status.data.Nomor}</p>
                <div className="flex flex-wrap items-center gap-2">
                    <LabelStatus jenis={info.jenis} teks={info.label} />
                    {selesai && status.data.Status === 'Diterima' ? (
                        <span className="text-keterangan text-teks-sekunder">
                            {status.data.Pembayaran === 'Dibayar' ? 'Terima kasih!' : 'Meja ini sudah selesai.'}
                        </span>
                    ) : null}
                </div>
            </div>
            <div className="flex items-center gap-2">
                <Tombol varian="sekunder" onClick={saatLihat}>
                    Lihat status
                </Tombol>
                <button
                    type="button"
                    aria-label="Tutup pesanan terakhir"
                    onClick={saatTutup}
                    className="grid size-11 place-items-center rounded-full text-teks-sekunder hover:bg-permukaan-redup focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                >
                    <XIcon aria-hidden="true" className="size-5" />
                </button>
            </div>
        </section>
    );
}

type PropsPanelStatus = { alamat: string; token: string; uuid: string; saatKembali: () => void };

function PanelStatusPesanan({ alamat, token, uuid, saatKembali }: PropsPanelStatus) {
    const status = useStatusPesanan(alamat, token, uuid);
    const selesai = status.data ? InfoPesananTamu(status.data).selesai : false;
    useGulirKeAtas();

    // Tamu sudah melihat keadaan akhirnya: kartu "Pesanan terakhir" tidak perlu muncul lagi di pembukaan berikutnya.
    useEffect(() => {
        if (selesai) {
            TandaiRiwayatSelesai(token, uuid);
        }
    }, [selesai, token, uuid]);

    if (status.isPending) {
        return (
            <section aria-label="Memuat status pesanan" className="flex flex-col gap-3">
                <KepalaLayar judul="Status pesanan" saatKembali={saatKembali} />
                <Skeleton className="h-32 w-full rounded-panel" />
                <Skeleton className="h-40 w-full rounded-panel" />
            </section>
        );
    }

    if (status.isError || !status.data) {
        return (
            <section className="flex flex-col gap-3">
                <KepalaLayar judul="Status pesanan" saatKembali={saatKembali} />
                <Pemberitahuan jenis="bahaya">
                    {status.error instanceof GalatPesanSendiri ? status.error.message : 'Status pesanan gagal dimuat.'}
                </Pemberitahuan>
                <div className="flex flex-wrap gap-2">
                    <Tombol onClick={() => void status.refetch()}>Coba lagi</Tombol>
                    <Tombol varian="sekunder" onClick={saatKembali}>
                        Kembali ke menu
                    </Tombol>
                </div>
            </section>
        );
    }

    const pesanan = status.data;
    const info = InfoPesananTamu(pesanan);
    const langkah = SusunLangkahPesanan(pesanan);

    return (
        <section aria-label={`Status pesanan ${pesanan.Nomor}`} className="flex flex-col gap-3">
            <KepalaLayar judul="Status pesanan" saatKembali={saatKembali} />
            <div className="flex flex-col items-center gap-2 rounded-panel border border-garis bg-permukaan p-5 text-center">
                <p className="text-keterangan text-teks-sekunder">Nomor pesanan</p>
                <p className="text-judul-bagian-hp font-extrabold break-all text-teks-utama tabular-nums">
                    {pesanan.Nomor}
                </p>
                <LabelStatus jenis={info.jenis} teks={info.label} />
                <p className="text-isi text-teks-utama" role="status" aria-live="polite">
                    {info.pesan}
                </p>
            </div>

            <div className="rounded-panel border border-garis bg-permukaan p-4">
                <h3 className="pb-3 text-subjudul font-bold text-teks-utama">Perjalanan pesanan</h3>
                <ol aria-label="Perjalanan pesanan" className="flex flex-col">
                    {langkah.map((l, i) => (
                        <li key={l.Judul} className="relative flex gap-3 pb-4 last:pb-0">
                            {i < langkah.length - 1 ? (
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'absolute top-7 bottom-0 left-3 w-0.5 -translate-x-1/2',
                                        l.Keadaan === 'selesai' ? 'bg-sukses' : 'bg-garis',
                                    )}
                                />
                            ) : null}
                            <TandaLangkah keadaan={l.Keadaan} />
                            <div className="flex min-w-0 flex-col">
                                <p
                                    className={cn(
                                        'text-isi font-bold',
                                        l.Keadaan === 'menunggu' ? 'text-teks-sekunder' : 'text-teks-utama',
                                    )}
                                >
                                    {l.Judul}
                                    <span className="sr-only">
                                        {` (${l.Keadaan === 'selesai' ? 'selesai' : l.Keadaan === 'sekarang' ? 'sedang berjalan' : l.Keadaan === 'gagal' ? 'berhenti' : 'belum'})`}
                                    </span>
                                </p>
                                {l.Keterangan ? (
                                    <p className="text-keterangan text-teks-sekunder">{l.Keterangan}</p>
                                ) : null}
                            </div>
                        </li>
                    ))}
                </ol>
            </div>

            <div className="rounded-panel border border-garis bg-permukaan">
                <ul aria-label="Isi pesanan" className="flex flex-col divide-y divide-garis">
                    {pesanan.Baris.map((b) => (
                        <li key={b.Uuid} className="flex justify-between gap-3 px-4 py-3">
                            <div className="min-w-0">
                                <p className="break-words">{b.NamaProduk}</p>
                                {b.Pilihan.length > 0 ? (
                                    <p className="text-keterangan text-teks-sekunder">
                                        {b.Pilihan.map((p) => p.Nama).join(', ')}
                                    </p>
                                ) : null}
                                {b.Catatan ? (
                                    <p className="text-keterangan text-teks-sekunder">Catatan: {b.Catatan}</p>
                                ) : null}
                            </div>
                            <span className="shrink-0 tabular-nums">× {FormatJumlah(b.Jumlah)}</span>
                        </li>
                    ))}
                </ul>
                <div className="border-t border-garis px-4 py-3">
                    {pesanan.Perkiraan ? (
                        <RincianPerkiraan subtotal={pesanan.Subtotal} perkiraan={pesanan.Perkiraan} />
                    ) : (
                        <div className="flex justify-between gap-3 font-semibold">
                            <span>Subtotal</span>
                            <span className="tabular-nums">{FormatRupiah(pesanan.Subtotal)}</span>
                        </div>
                    )}
                </div>
            </div>
            <div className="[&>button]:w-full">
                <Tombol
                    ukuran="besar"
                    varian={pesanan.Status === 'MenungguKonfirmasi' ? 'sekunder' : 'utama'}
                    onClick={saatKembali}
                >
                    {pesanan.Status === 'MenungguKonfirmasi' ? 'Kembali ke menu' : 'Pesan lagi'}
                </Tombol>
            </div>
        </section>
    );
}

/** Bulatan langkah: centang (selesai), titik tebal (sekarang), silang (berhenti), kosong (belum). */
function TandaLangkah({ keadaan }: { keadaan: KeadaanLangkah }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'relative z-[1] grid size-6 shrink-0 place-items-center rounded-full border-2',
                keadaan === 'selesai' && 'border-sukses bg-sukses text-permukaan',
                keadaan === 'sekarang' && 'border-[7px] border-brand-gelap bg-permukaan',
                keadaan === 'gagal' && 'border-bahaya bg-bahaya text-permukaan',
                keadaan === 'menunggu' && 'border-garis-input bg-permukaan',
            )}
        >
            {keadaan === 'selesai' ? <CheckIcon className="size-3.5" strokeWidth={3} /> : null}
            {keadaan === 'gagal' ? <XIcon className="size-3.5" strokeWidth={3} /> : null}
        </span>
    );
}

function CekTidakAda(galat: Error | null): boolean {
    return galat instanceof GalatPesanSendiri && galat.status === 404;
}

type PropsPanelBayarQris = { alamat: string; token: string; kodeAkses: string; saatKembali: () => void };

/** SLS-04: layar bayar QRIS dari HP tamu. QR dibuat sekali (idempoten di server), status dipantau tiap 3 detik. */
function PanelBayarQris({ alamat, token, kodeAkses, saatKembali }: PropsPanelBayarQris) {
    useGulirKeAtas();
    const tagihan = useQuery({
        queryKey: KunciKueri.PesanSendiri.StatusQris(token, `${kodeAkses}:tagihan`),
        queryFn: () => KirimJson<TagihanQrisMeja>(`${alamat}/pesan-qris/${kodeAkses}/bayar`, {}),
        staleTime: Infinity,
        retry: false,
    });
    const status = useQuery({
        queryKey: KunciKueri.PesanSendiri.StatusQris(token, kodeAkses),
        queryFn: ({ signal }) =>
            KirimJson<PesananQrisMeja>(`${alamat}/pesan-qris/${kodeAkses}/status`, undefined, signal),
        refetchInterval: (kueri) =>
            CekTidakAda(kueri.state.error) || kueri.state.data?.PerluBayar === false ? false : 3000,
        // Koneksi putus dicoba terus dengan jeda yang makin panjang. Pesanan yang tidak ada (404) berhenti ditanyakan.
        retry: (_, galat) => !CekTidakAda(galat),
    });
    const data = status.data;
    const habis = data !== undefined && ['Kedaluwarsa', 'Dibatalkan', 'Ditolak'].includes(data.Status);
    const lunas = data !== undefined && !data.PerluBayar && !habis;

    return (
        <section aria-label="Bayar dengan QRIS" className="flex flex-col gap-4">
            <KepalaLayar judul="Bayar dengan QRIS" saatKembali={saatKembali} />
            {tagihan.isPending ? (
                <Skeleton className="h-64 w-full" aria-label="Menyiapkan QRIS" />
            ) : tagihan.isError || !tagihan.data ? (
                <Pemberitahuan jenis="bahaya">
                    {tagihan.error instanceof GalatPesanSendiri
                        ? tagihan.error.message
                        : 'QRIS belum bisa ditampilkan. Kembali ke menu dan pilih bayar di kasir.'}
                </Pemberitahuan>
            ) : lunas ? (
                <Pemberitahuan jenis="sukses" judul="Pembayaran diterima">
                    Pesanan {data?.Nomor} sudah dibayar. {data?.LabelStatus}.
                </Pemberitahuan>
            ) : habis ? (
                <Pemberitahuan jenis="bahaya">QR sudah kedaluwarsa. Kembali ke menu untuk memesan lagi.</Pemberitahuan>
            ) : (
                <div className="flex flex-col items-center gap-3 rounded-3xl bg-permukaan p-5 text-center">
                    <p className="text-judul-bagian-hp font-extrabold tabular-nums">
                        {FormatRupiah(tagihan.data.Jumlah)}
                    </p>
                    {tagihan.data.Qr ? (
                        <img
                            alt="Kode QRIS untuk pembayaran"
                            className="size-64 rounded-3xl border-4 border-brand-gelap bg-permukaan p-3"
                            src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(tagihan.data.Qr)}`}
                        />
                    ) : tagihan.data.UrlBayar ? (
                        <a
                            href={tagihan.data.UrlBayar}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex min-h-11 items-center rounded-kontrol bg-brand px-4 text-label font-semibold text-brand-teks"
                        >
                            Buka halaman pembayaran
                        </a>
                    ) : null}
                    <p role="status" aria-live="polite" className="text-keterangan text-teks-sekunder">
                        Pindai dengan aplikasi bank atau dompet digital. Halaman ini berganti sendiri setelah pembayaran
                        diterima.
                    </p>
                </div>
            )}
            <Tombol varian={lunas ? 'utama' : 'sekunder'} onClick={saatKembali}>
                {lunas ? 'Pesan lagi' : 'Kembali ke menu'}
            </Tombol>
        </section>
    );
}
