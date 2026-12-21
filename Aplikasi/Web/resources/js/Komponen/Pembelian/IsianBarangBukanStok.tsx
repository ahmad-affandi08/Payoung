import { PlusIcon, Trash2Icon } from 'lucide-react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import Tombol from '@/Komponen/Formulir/Tombol';
import { BuatKunciBaris } from '@/Komponen/Pembelian/AturanPembelian';
import { Button } from '@/Komponen/Ui/button';
import { BandingkanDesimal, CekDesimalValid } from '@/Pustaka/HitungDesimal';
import type { BarisBarangBukanStok, OpsiKategoriBiaya } from '@/Tipe/Pembelian';

type PropsIsianBarangBukanStok = {
    baris: BarisBarangBukanStok[];
    saatBerubah: (baris: BarisBarangBukanStok[]) => void;
    opsiKategori: OpsiKategoriBiaya[];
    periksa: boolean;
    galatServer: Record<string, string>;
    maksimal: number;
};

/** Kategori bawaan baris baru: "Perlengkapan toko" bila ada, selain itu yang pertama. */
export function BuatBarisBarangBukanStok(opsiKategori: OpsiKategoriBiaya[]): BarisBarangBukanStok {
    const bawaan = opsiKategori.find((k) => k.Nama === 'Perlengkapan toko') ?? opsiKategori[0];

    return { Kunci: BuatKunciBaris(), Nama: '', UuidKategori: bawaan?.Uuid ?? '', Jumlah: '' };
}

/** Galat isian satu baris barang bukan stok (kunci = nama bidang), kosong bila valid. */
export function PeriksaBarangBukanStok(b: BarisBarangBukanStok): Record<string, string> {
    const galat: Record<string, string> = {};

    if (b.Nama.trim() === '') {
        galat.Nama = 'Isi nama barangnya.';
    }

    if (b.UuidKategori === '') {
        galat.UuidKategori = 'Pilih kategori biaya.';
    }

    if (!CekDesimalValid(b.Jumlah) || BandingkanDesimal(b.Jumlah, '0') <= 0) {
        galat.Jumlah = 'Isi jumlah rupiah sesuai nota.';
    }

    return galat;
}

/**
 * D-444: barang dari nota yang sama tetapi bukan stok (tusukan, sabun, gas). Cukup nama, kategori biaya, dan jumlah rupiah,
 * tanpa mendaftarkan produk. Dicatat sebagai pengeluaran biaya dari akun kas/bank belanja ini dan tidak menambah stok.
 */
export default function IsianBarangBukanStok({
    baris,
    saatBerubah,
    opsiKategori,
    periksa,
    galatServer,
    maksimal,
}: PropsIsianBarangBukanStok) {
    const Ubah = (kunci: string, perubahan: Partial<BarisBarangBukanStok>) =>
        saatBerubah(baris.map((b) => (b.Kunci === kunci ? { ...b, ...perubahan } : b)));

    return (
        <div className="flex flex-col gap-3">
            {baris.length === 0 ? (
                <p className="text-isi text-teks-sekunder">
                    Belum ada. Tambahkan bila di nota yang sama ada tusukan, sabun, gas, atau barang lain yang tidak
                    dipantau stoknya.
                </p>
            ) : (
                <ul className="flex flex-col gap-3" aria-label="Barang bukan stok">
                    {baris.map((b, i) => {
                        const lokal = periksa ? PeriksaBarangBukanStok(b) : {};
                        const AmbilGalat = (bidang: string) =>
                            galatServer[`BarangBukanStok.${String(i)}.${bidang}`] ?? lokal[bidang];

                        return (
                            <li
                                key={b.Kunci}
                                className="grid gap-3 rounded-panel border border-garis bg-permukaan p-3 sm:grid-cols-2 lg:grid-cols-12"
                            >
                                <div className="sm:col-span-2 lg:col-span-5">
                                    <BidangTeks
                                        label="Nama barang"
                                        nilai={b.Nama}
                                        saatBerubah={(nilai) => Ubah(b.Kunci, { Nama: nilai })}
                                        galat={AmbilGalat('Nama')}
                                        maxLength={150}
                                        required
                                    />
                                </div>
                                <div className="lg:col-span-3">
                                    <BidangPilihan
                                        label="Kategori biaya"
                                        nilai={b.UuidKategori}
                                        kosong="Pilih kategori"
                                        opsi={opsiKategori.map((k) => ({ Nilai: k.Uuid, Label: k.Nama }))}
                                        saatBerubah={(nilai) => Ubah(b.Kunci, { UuidKategori: nilai })}
                                        galat={AmbilGalat('UuidKategori')}
                                        required
                                    />
                                </div>
                                <div className="lg:col-span-3">
                                    <BidangUang
                                        label="Jumlah rupiah sesuai nota"
                                        nilai={b.Jumlah}
                                        saatBerubah={(nilai) => Ubah(b.Kunci, { Jumlah: nilai })}
                                        galat={AmbilGalat('Jumlah')}
                                        required
                                    />
                                </div>
                                <div className="flex items-end justify-end lg:col-span-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={`Hapus barang ${b.Nama.trim() === '' ? String(i + 1) : b.Nama}`}
                                        onClick={() => saatBerubah(baris.filter((x) => x.Kunci !== b.Kunci))}
                                    >
                                        <Trash2Icon aria-hidden="true" />
                                    </Button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            <div>
                <Tombol
                    type="button"
                    varian="sekunder"
                    disabled={baris.length >= maksimal || opsiKategori.length === 0}
                    onClick={() => saatBerubah([...baris, BuatBarisBarangBukanStok(opsiKategori)])}
                >
                    <PlusIcon aria-hidden="true" />
                    Tambah barang bukan stok
                </Tombol>
                {opsiKategori.length === 0 ? (
                    <p className="mt-2 text-keterangan text-teks-sekunder">
                        Belum ada kategori biaya. Tambahkan di Kategori kas dulu.
                    </p>
                ) : null}
            </div>
        </div>
    );
}
