import { PlusIcon, Trash2Icon } from 'lucide-react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import Tombol from '@/Komponen/Formulir/Tombol';
import { BuatKunciBaris } from '@/Komponen/Pembelian/AturanPembelian';
import TabelForm from '@/Komponen/TabelData/TabelForm';
import { Button } from '@/Komponen/Ui/button';
import { TableBody, TableCaption, TableCell, TableHead, TableHeader, TableRow } from '@/Komponen/Ui/table';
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

const kelasSel = 'px-2 py-2 align-top whitespace-normal';
const kelasKepala = 'px-2 text-label text-teks-sekunder';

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
 * tanpa mendaftarkan produk. Tabelnya bergaya sama dengan tabel barang stok di atasnya. Dicatat sebagai pengeluaran biaya dari akun kas/bank belanja ini dan tidak menambah stok.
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
            {baris.length === 0 ? null : (
                <TabelForm tumpuk label="Barang bukan stok" lebar="dokumen">
                    <TableCaption className="sr-only">Barang bukan stok</TableCaption>
                    <TableHeader>
                        <TableRow className="border-garis hover:bg-transparent">
                            <TableHead scope="col" className={kelasKepala}>
                                Barang bukan stok
                            </TableHead>
                            <TableHead scope="col" className={`${kelasKepala} w-72`}>
                                Kategori biaya
                            </TableHead>
                            <TableHead scope="col" className={`${kelasKepala} w-40 text-right`}>
                                Total
                            </TableHead>
                            <TableHead scope="col" className="w-12 px-2">
                                <span className="sr-only">Aksi</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {baris.map((b, i) => {
                            const lokal = periksa ? PeriksaBarangBukanStok(b) : {};
                            const AmbilGalat = (bidang: string) =>
                                galatServer[`BarangBukanStok.${String(i)}.${bidang}`] ?? lokal[bidang];
                            const sebutan = b.Nama.trim() === '' ? `bukan stok ${String(i + 1)}` : b.Nama;

                            return (
                                <TableRow key={b.Kunci} className="border-garis">
                                    <TableCell data-label="Barang bukan stok" data-penuh className={kelasSel}>
                                        <BidangTeks
                                            label={`Nama barang bukan stok ${String(i + 1)}`}
                                            labelTersembunyi
                                            nilai={b.Nama}
                                            saatBerubah={(nilai) => Ubah(b.Kunci, { Nama: nilai })}
                                            galat={AmbilGalat('Nama')}
                                            maxLength={150}
                                            required
                                        />
                                    </TableCell>
                                    <TableCell data-label="Kategori biaya" className={kelasSel}>
                                        <BidangPilihan
                                            label={`Kategori biaya ${sebutan}`}
                                            labelTersembunyi
                                            nilai={b.UuidKategori}
                                            kosong="Pilih kategori"
                                            opsi={opsiKategori.map((k) => ({ Nilai: k.Uuid, Label: k.Nama }))}
                                            saatBerubah={(nilai) => Ubah(b.Kunci, { UuidKategori: nilai })}
                                            galat={AmbilGalat('UuidKategori')}
                                            required
                                        />
                                    </TableCell>
                                    <TableCell data-label="Total" className={kelasSel}>
                                        <BidangUang
                                            label={`Total ${sebutan}`}
                                            labelTersembunyi
                                            nilai={b.Jumlah}
                                            saatBerubah={(nilai) => Ubah(b.Kunci, { Jumlah: nilai })}
                                            galat={AmbilGalat('Jumlah')}
                                            required
                                        />
                                    </TableCell>
                                    <TableCell data-aksi className={`${kelasSel} text-right`}>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            aria-label={`Hapus barang ${sebutan}`}
                                            onClick={() => saatBerubah(baris.filter((x) => x.Kunci !== b.Kunci))}
                                        >
                                            <Trash2Icon aria-hidden="true" />
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </TabelForm>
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
