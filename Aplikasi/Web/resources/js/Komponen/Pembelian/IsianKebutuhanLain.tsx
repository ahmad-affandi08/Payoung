import { PlusIcon, Trash2Icon } from 'lucide-react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import Tombol from '@/Komponen/Formulir/Tombol';
import BidangJumlah from '@/Komponen/Katalog/BidangJumlah';
import { BuatKunciBaris } from '@/Komponen/Pembelian/AturanPembelian';
import { Button } from '@/Komponen/Ui/button';
import { CekDesimalValid } from '@/Pustaka/MasukanJumlah';
import type { BarisKebutuhanLain, OpsiKategoriBiaya } from '@/Tipe/Pembelian';

type PropsIsianKebutuhanLain = {
    baris: BarisKebutuhanLain[];
    saatBerubah: (baris: BarisKebutuhanLain[]) => void;
    opsiKategori: OpsiKategoriBiaya[];
    tanpaHarga: boolean;
    periksa: boolean;
    galatServer: Record<string, string>;
    maksimal: number;
};

/** Kategori bawaan baris baru: "Perlengkapan toko" bila ada (kebutuhan habis pakai), selain itu yang pertama. */
export function BuatBarisKebutuhanLain(opsiKategori: OpsiKategoriBiaya[]): BarisKebutuhanLain {
    const bawaan = opsiKategori.find((k) => k.Nama === 'Perlengkapan toko') ?? opsiKategori[0];

    return {
        Kunci: BuatKunciBaris(),
        Nama: '',
        Satuan: '',
        Jumlah: '',
        Harga: '',
        UuidKategori: bawaan?.Uuid ?? '',
    };
}

/** Galat isian satu baris kebutuhan lain (kunci = nama bidang), kosong bila valid. */
export function PeriksaKebutuhanLain(b: BarisKebutuhanLain): Record<string, string> {
    const galat: Record<string, string> = {};

    if (b.Nama.trim() === '') {
        galat.Nama = 'Isi nama kebutuhannya.';
    }

    if (!CekDesimalValid(b.Jumlah) || Number(b.Jumlah) <= 0) {
        galat.Jumlah = 'Isi jumlah lebih dari 0.';
    }

    if (b.Harga !== '' && !CekDesimalValid(b.Harga)) {
        galat.Harga = 'Harga harus angka.';
    }

    if (b.UuidKategori === '') {
        galat.UuidKategori = 'Pilih kategori biaya.';
    }

    return galat;
}

/**
 * D-436: kebutuhan yang bukan produk stok (sabun, tisu, gas, servis). Nama diketik sendiri, tanpa mendaftarkan produk.
 * Kategori biaya menentukan akun bebannya saat dibeli dan dicatat sebagai pengeluaran.
 */
export default function IsianKebutuhanLain({
    baris,
    saatBerubah,
    opsiKategori,
    tanpaHarga,
    periksa,
    galatServer,
    maksimal,
}: PropsIsianKebutuhanLain) {
    const Ubah = (kunci: string, perubahan: Partial<BarisKebutuhanLain>) =>
        saatBerubah(baris.map((b) => (b.Kunci === kunci ? { ...b, ...perubahan } : b)));

    return (
        <div className="flex flex-col gap-3">
            {baris.length === 0 ? (
                <p className="text-isi text-teks-sekunder">
                    Belum ada. Tambahkan bila perlu sabun, tisu, gas, atau barang lain yang tidak dipantau stoknya.
                </p>
            ) : (
                <ul className="flex flex-col gap-3" aria-label="Kebutuhan lain">
                    {baris.map((b, i) => {
                        const lokal = periksa ? PeriksaKebutuhanLain(b) : {};
                        const AmbilGalat = (bidang: string) =>
                            galatServer[`BarisBebas.${String(i)}.${bidang}`] ?? lokal[bidang];

                        return (
                            <li
                                key={b.Kunci}
                                className="grid gap-3 rounded-panel border border-garis bg-permukaan p-3 sm:grid-cols-2 lg:grid-cols-12"
                            >
                                <div className="sm:col-span-2 lg:col-span-4">
                                    <BidangTeks
                                        label="Nama kebutuhan"
                                        nilai={b.Nama}
                                        saatBerubah={(nilai) => Ubah(b.Kunci, { Nama: nilai })}
                                        galat={AmbilGalat('Nama')}
                                        maxLength={150}
                                        required
                                    />
                                </div>
                                <div className="lg:col-span-2">
                                    <BidangJumlah
                                        label="Jumlah"
                                        nilai={b.Jumlah}
                                        saatBerubah={(nilai) => Ubah(b.Kunci, { Jumlah: nilai })}
                                        galat={AmbilGalat('Jumlah')}
                                        required
                                    />
                                </div>
                                <div className="lg:col-span-2">
                                    <BidangTeks
                                        label="Satuan"
                                        nilai={b.Satuan}
                                        saatBerubah={(nilai) => Ubah(b.Kunci, { Satuan: nilai })}
                                        keterangan="Contoh: botol, roll"
                                        maxLength={20}
                                    />
                                </div>
                                <div className={tanpaHarga ? 'lg:col-span-3' : 'lg:col-span-2'}>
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
                                {tanpaHarga ? null : (
                                    <div className="lg:col-span-2">
                                        <BidangUang
                                            label="Perkiraan harga per satuan"
                                            nilai={b.Harga}
                                            saatBerubah={(nilai) => Ubah(b.Kunci, { Harga: nilai })}
                                            galat={AmbilGalat('Harga')}
                                        />
                                    </div>
                                )}
                                <div className="flex items-end justify-end lg:col-span-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={`Hapus kebutuhan ${b.Nama.trim() === '' ? String(i + 1) : b.Nama}`}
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
                    onClick={() => saatBerubah([...baris, BuatBarisKebutuhanLain(opsiKategori)])}
                >
                    <PlusIcon aria-hidden="true" />
                    Tambah kebutuhan lain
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
