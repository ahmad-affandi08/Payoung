import { Trash2Icon } from 'lucide-react';
import { Fragment } from 'react';

import TabelForm from '@/Komponen/TabelData/TabelForm';
import { GalatBidang } from '@/Komponen/Formulir/BagianBidang';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import PilihanCari from '@/Komponen/Formulir/PilihanCari';
import BidangJumlah from '@/Komponen/Katalog/BidangJumlah';
import BidangNomorSeri from '@/Komponen/Persediaan/BidangNomorSeri';
import { useEntriCepat } from '@/Komponen/Persediaan/EntriCepat';
import PemilihProdukStok from '@/Komponen/Persediaan/PemilihProdukStok';
import PemilihTanggal from '@/Komponen/Tanggal/PemilihTanggal';
import { Button } from '@/Komponen/Ui/button';
import { TableBody, TableCaption, TableCell, TableHead, TableHeader, TableRow } from '@/Komponen/Ui/table';
import { RingkasDesimal } from '@/Pustaka/Format';
import type { BarisIsianBebas, ProdukPembelian } from '@/Tipe/Pembelian';

import {
    AmbilKonversi,
    AmbilSimbol,
    BuatBarisDariProduk,
    BuatUrlCariProdukPembelian,
    HitungHargaDariTotal,
    HitungSubtotal,
    PeriksaBaris,
} from './AturanPembelian';

type PropsIsianBarisPembelian = {
    judul: string;
    baris: BarisIsianBebas[];
    saatBerubah: (baris: BarisIsianBebas[]) => void;
    uuidGudang: string | null;
    /** Pemasok dokumen: harga beli terakhir dari pemasok ini diutamakan (audit kemudahan pakai #21). */
    uuidPemasok?: string | null;
    /** Tampilkan isian batch/kedaluwarsa & nomor seri (penerimaan, belanja stok). */
    pelacakan: boolean;
    /** Tampilkan pemeriksaan lokal (setelah tombol simpan ditekan). */
    periksa: boolean;
    galatServer: Record<string, string>;
    maksimal: number;
    /** D-436: pemohon tanpa izin pembelian tidak melihat kolom harga, diskon, dan total. */
    tanpaHarga?: boolean;
};

const kelasSel = 'px-2 py-2 align-top whitespace-normal';
const kelasKepala = 'px-2 text-label text-teks-sekunder';

/**
 * Tabel isian barang pembelian (PO, penerimaan tanpa PO, belanja stok; F-04 fase 1): cari produk berstok, pilih
 * satuan pembelian (konversi ke satuan dasar), jumlah, harga per satuan, diskon; batch/kedaluwarsa & nomor seri bila
 * `pelacakan`. D-388: kolom Total bisa diketik dari nota, harga per satuan dihitung otomatis (dan sebaliknya); server
 * tetap menghitung ulang dari harga & diskon.
 */
export default function IsianBarisPembelian({
    judul,
    baris,
    saatBerubah,
    uuidGudang,
    uuidPemasok = null,
    pelacakan,
    periksa,
    galatServer,
    maksimal,
    tanpaHarga = false,
}: PropsIsianBarisPembelian) {
    const Ubah = (kunci: string, perubahan: Partial<BarisIsianBebas>) =>
        saatBerubah(baris.map((b) => (b.Kunci === kunci ? { ...b, ...perubahan } : b)));
    const Hapus = (kunci: string) => saatBerubah(baris.filter((b) => b.Kunci !== kunci));
    /** D-388: baris yang totalnya diketik dari nota menurunkan ulang harga & diskon saat jumlah/satuan berubah. */
    const TurunkanDariTotal = (b: BarisIsianBebas, jumlah: string) =>
        b.Total ? (HitungHargaDariTotal(jumlah, b.Total) ?? {}) : {};
    const penuh = baris.length >= maksimal;
    const entri = useEntriCepat('pembelian');

    return (
        <div className="flex flex-col gap-3">
            <PemilihProdukStok
                label="Tambah produk"
                id={entri.idCari}
                alihkanFokusSetelahPilih={entri.AlihkanFokusSetelahPilih}
                uuidGudang={uuidGudang}
                buatUrl={(kata, gudang) => BuatUrlCariProdukPembelian(kata, gudang, uuidPemasok)}
                saatPilih={(produk) => {
                    // Barang baru ditaruh paling atas, tepat di bawah kotak cari, dan jumlahnya langsung difokuskan.
                    const baru = BuatBarisDariProduk(produk as unknown as ProdukPembelian);

                    entri.CatatBarisBaru(baru.Kunci);
                    saatBerubah([baru, ...baris]);
                }}
                kecuali={baris.filter((b) => b.Pelacakan !== 'Batch').map((b) => b.UuidProduk)}
                disabled={penuh}
                keterangan={
                    penuh
                        ? `Batas ${maksimal.toLocaleString('id-ID')} baris per dokumen tercapai.`
                        : 'Hanya produk yang punya stok. Ketik jumlah lalu Enter untuk lanjut ke barang berikutnya.'
                }
            />
            {galatServer.Baris ? <GalatBidang>{galatServer.Baris}</GalatBidang> : null}

            {baris.length === 0 ? (
                <p className="rounded-kontrol border border-dashed border-garis-input px-3 py-2 text-isi text-teks-sekunder">
                    Belum ada barang. Cari produk di atas untuk menambah baris.
                </p>
            ) : (
                <TabelForm tumpuk label="Baris dokumen pembelian" lebar="dokumen">
                    <TableCaption className="sr-only">{judul}</TableCaption>
                    <TableHeader>
                        <TableRow className="border-garis hover:bg-transparent">
                            <TableHead scope="col" className={kelasKepala}>
                                Produk
                            </TableHead>
                            <TableHead scope="col" className={`${kelasKepala} w-32`}>
                                Satuan
                            </TableHead>
                            <TableHead scope="col" className={`${kelasKepala} w-36 text-right`}>
                                Jumlah
                            </TableHead>
                            {!tanpaHarga ? (
                                <TableHead scope="col" className={`${kelasKepala} w-44 text-right`}>
                                    Harga per satuan
                                </TableHead>
                            ) : null}
                            {!tanpaHarga ? (
                                <TableHead scope="col" className={`${kelasKepala} w-40 text-right`}>
                                    Diskon
                                </TableHead>
                            ) : null}
                            {!tanpaHarga ? (
                                <TableHead scope="col" className={`${kelasKepala} w-44 text-right`}>
                                    Total
                                </TableHead>
                            ) : null}
                            <TableHead scope="col" className="px-2">
                                <span className="sr-only">Aksi</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {baris.map((b, i) => {
                            const lokal = periksa ? PeriksaBaris(b, { wajibHarga: true, pelacakan }) : {};
                            const AmbilGalat = (bidang: keyof typeof lokal) =>
                                galatServer[`Baris.${String(i)}.${bidang}`] ?? lokal[bidang];
                            const subtotal = HitungSubtotal(b.Jumlah, b.Harga, b.Diskon);
                            const simbol = AmbilSimbol(b);
                            const konversi = AmbilKonversi(b);
                            const adaPelacakan = pelacakan && b.Pelacakan !== 'Tidak';

                            return (
                                <Fragment key={b.Kunci}>
                                    <TableRow className={adaPelacakan ? 'border-0' : 'border-garis'}>
                                        <th scope="row" data-penuh className={`${kelasSel} text-left font-normal`}>
                                            <span className="block font-semibold break-words text-teks-utama">
                                                {b.NamaProduk}
                                            </span>
                                            <span className="block font-mono text-keterangan text-teks-sekunder">
                                                {b.Sku ?? 'Tanpa SKU'}
                                            </span>
                                            {galatServer[`Baris.${String(i)}.Produk`] ? (
                                                <GalatBidang>{galatServer[`Baris.${String(i)}.Produk`]}</GalatBidang>
                                            ) : null}
                                        </th>
                                        <TableCell data-label="Satuan" className={kelasSel}>
                                            {b.Satuan.length > 1 ? (
                                                <PilihanCari
                                                    label={`Satuan ${b.NamaProduk}`}
                                                    aria-label={`Satuan ${b.NamaProduk}`}
                                                    nilai={b.UuidProdukSatuan ?? ''}
                                                    kosong={b.SimbolSatuan}
                                                    opsi={b.Satuan.filter((s) => !/^1(\.0+)?$/.test(s.Konversi)).map(
                                                        (s) => ({
                                                            Nilai: s.Uuid,
                                                            Label: s.Simbol,
                                                            Keterangan: `isi ${RingkasDesimal(s.Konversi)} ${b.SimbolSatuan}`,
                                                        }),
                                                    )}
                                                    saatBerubah={(nilai) =>
                                                        Ubah(b.Kunci, {
                                                            UuidProdukSatuan: nilai === '' ? null : nilai,
                                                            ...TurunkanDariTotal(b, b.Jumlah),
                                                        })
                                                    }
                                                />
                                            ) : (
                                                <span className="inline-block py-2">{simbol}</span>
                                            )}
                                            {konversi !== '1' && !/^1(\.0+)?$/.test(konversi) ? (
                                                <span className="block text-keterangan text-teks-sekunder">
                                                    1 {simbol} = {RingkasDesimal(konversi)} {b.SimbolSatuan}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell data-label="Jumlah" className={kelasSel}>
                                            <BidangJumlah
                                                label={`Jumlah ${b.NamaProduk}`}
                                                labelTersembunyi
                                                id={entri.IdJumlah(b.Kunci)}
                                                saatEnter={entri.KembaliKeCari}
                                                nilai={b.Jumlah}
                                                saatBerubah={(nilai) =>
                                                    Ubah(b.Kunci, { Jumlah: nilai, ...TurunkanDariTotal(b, nilai) })
                                                }
                                                akhiran={simbol}
                                                galat={AmbilGalat('Jumlah')}
                                                required
                                            />
                                        </TableCell>
                                        {!tanpaHarga ? (
                                            <TableCell data-label="Harga per satuan" className={kelasSel}>
                                                <BidangUang
                                                    label={`Harga ${b.NamaProduk}`}
                                                    labelTersembunyi
                                                    nilai={b.Harga}
                                                    saatBerubah={(nilai) => Ubah(b.Kunci, { Harga: nilai, Total: '' })}
                                                    galat={AmbilGalat('Harga')}
                                                    required
                                                />
                                            </TableCell>
                                        ) : null}
                                        {!tanpaHarga ? (
                                            <TableCell data-label="Diskon" className={kelasSel}>
                                                <BidangUang
                                                    label={`Diskon ${b.NamaProduk}`}
                                                    labelTersembunyi
                                                    nilai={b.Diskon}
                                                    saatBerubah={(nilai) => Ubah(b.Kunci, { Diskon: nilai, Total: '' })}
                                                    galat={AmbilGalat('Diskon')}
                                                />
                                            </TableCell>
                                        ) : null}
                                        {!tanpaHarga ? (
                                            <TableCell data-label="Total" className={kelasSel}>
                                                <BidangUang
                                                    label={`Total ${b.NamaProduk}`}
                                                    labelTersembunyi
                                                    nilai={b.Total ? b.Total : (subtotal ?? '')}
                                                    saatBerubah={(nilai) =>
                                                        Ubah(b.Kunci, {
                                                            Total: nilai,
                                                            ...(nilai === ''
                                                                ? {}
                                                                : HitungHargaDariTotal(b.Jumlah, nilai)),
                                                        })
                                                    }
                                                />
                                            </TableCell>
                                        ) : null}
                                        <TableCell data-aksi className={`${kelasSel} text-right`}>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label={`Hapus baris ${b.NamaProduk}`}
                                                onClick={() => Hapus(b.Kunci)}
                                            >
                                                <Trash2Icon aria-hidden="true" />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                    {adaPelacakan ? (
                                        <TableRow data-lanjutan className="border-garis hover:bg-transparent">
                                            <TableCell colSpan={7} className="px-2 pt-0 pb-3 whitespace-normal">
                                                <div className="grid gap-3 rounded-kontrol bg-permukaan-redup p-3 sm:grid-cols-2">
                                                    {b.Pelacakan === 'Batch' ? (
                                                        <>
                                                            <BidangTeks
                                                                label={`Nomor batch ${b.NamaProduk}`}
                                                                nilai={b.NomorBatch}
                                                                saatBerubah={(nilai) =>
                                                                    Ubah(b.Kunci, { NomorBatch: nilai })
                                                                }
                                                                galat={AmbilGalat('NomorBatch')}
                                                                maxLength={60}
                                                                kode
                                                                required
                                                            />
                                                            <PemilihTanggal
                                                                label={`Kedaluwarsa ${b.NamaProduk} (opsional)`}
                                                                nilai={b.TanggalKedaluwarsa}
                                                                saatBerubah={(nilai) =>
                                                                    Ubah(b.Kunci, { TanggalKedaluwarsa: nilai })
                                                                }
                                                            />
                                                        </>
                                                    ) : (
                                                        <div className="sm:col-span-2">
                                                            <BidangNomorSeri
                                                                label={`Nomor seri ${b.NamaProduk}`}
                                                                nilai={b.NomorSeri}
                                                                saatBerubah={(nomor) =>
                                                                    Ubah(b.Kunci, { NomorSeri: nomor })
                                                                }
                                                                maksimal={1000}
                                                                galat={AmbilGalat('NomorSeri')}
                                                            />
                                                        </div>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ) : null}
                                </Fragment>
                            );
                        })}
                    </TableBody>
                </TabelForm>
            )}
            {baris.length > 0 && !tanpaHarga ? (
                <p className="text-keterangan text-teks-sekunder">
                    Isi harga per satuan atau total di nota. Yang lain dihitung otomatis.
                </p>
            ) : null}
        </div>
    );
}
