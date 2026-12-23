import BidangUang from '@/Komponen/Formulir/BidangUang';
import TabelForm from '@/Komponen/TabelData/TabelForm';
import { TableBody, TableCaption, TableCell, TableHead, TableHeader, TableRow } from '@/Komponen/Ui/table';
import { FormatRupiah, RingkasDesimal } from '@/Pustaka/Format';

export type BarisKebutuhanBelanja = {
    Id: number;
    Nama: string;
    Satuan: string;
    Jumlah: string;
    Kategori: string | null;
    Harga: string | null;
};

type PropsTabelKebutuhanLainBelanja = {
    baris: BarisKebutuhanBelanja[];
    nominal: Record<number, string>;
    saatBerubah: (id: number, nilai: string) => void;
    /** False bila cara bayar bukan kas/bank: baris tampil tanpa isian nominal. */
    bisaDicatat: boolean;
    galat: Record<string, string>;
};

const kelasSel = 'px-2 py-2 align-top whitespace-normal';
const kelasKepala = 'px-2 text-label text-teks-sekunder';

/**
 * D-437: kebutuhan lain dari permintaan di form Belanja stok. Kolomnya sama dengan tabel barang di atasnya supaya
 * terbaca sebagai satu daftar belanjaan: harga per satuan = perkiraan, Total = nominal nota yang diisi kasir/pembeli.
 */
export default function TabelKebutuhanLainBelanja({
    baris,
    nominal,
    saatBerubah,
    bisaDicatat,
    galat,
}: PropsTabelKebutuhanLainBelanja) {
    return (
        <TabelForm tumpuk label="Kebutuhan lain dari permintaan" lebar="dokumen">
            <TableCaption className="sr-only">Kebutuhan lain dari permintaan</TableCaption>
            <TableHeader>
                <TableRow className="border-garis hover:bg-transparent">
                    <TableHead scope="col" className={kelasKepala}>
                        Kebutuhan
                    </TableHead>
                    <TableHead scope="col" className={`${kelasKepala} w-32`}>
                        Satuan
                    </TableHead>
                    <TableHead scope="col" className={`${kelasKepala} w-36 text-right`}>
                        Jumlah
                    </TableHead>
                    <TableHead scope="col" className={`${kelasKepala} w-40 text-right`}>
                        Perkiraan harga
                    </TableHead>
                    <TableHead scope="col" className={`${kelasKepala} w-32 text-right`}>
                        Diskon
                    </TableHead>
                    <TableHead scope="col" className={`${kelasKepala} w-40 text-right`}>
                        Total nota
                    </TableHead>
                    <TableHead scope="col" className="w-10 px-2">
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {baris.map((b) => {
                    const perkiraan = b.Harga !== null && Number(b.Harga) > 0 ? b.Harga : null;

                    return (
                        <TableRow key={b.Id} className="border-garis">
                            <th scope="row" data-penuh className={`${kelasSel} text-left font-normal`}>
                                <span className="block font-semibold break-words text-teks-utama">{b.Nama}</span>
                                <span className="block text-keterangan text-teks-sekunder">
                                    Kebutuhan lain | {b.Kategori ?? 'Tanpa kategori'}
                                </span>
                            </th>
                            <TableCell data-label="Satuan" className={kelasSel}>
                                {b.Satuan}
                            </TableCell>
                            <TableCell data-label="Jumlah" className={`${kelasSel} text-right tabular-nums`}>
                                {RingkasDesimal(b.Jumlah)} {b.Satuan}
                            </TableCell>
                            <TableCell data-label="Perkiraan harga" className={`${kelasSel} text-right tabular-nums`}>
                                {perkiraan === null ? '—' : FormatRupiah(perkiraan)}
                            </TableCell>
                            <TableCell data-label="Diskon" className={`${kelasSel} text-right text-teks-sekunder`}>
                                —
                            </TableCell>
                            <TableCell data-label="Total nota" className={kelasSel}>
                                {bisaDicatat ? (
                                    <BidangUang
                                        label={`Nominal nota ${b.Nama}`}
                                        labelTersembunyi
                                        nilai={nominal[b.Id] ?? ''}
                                        saatBerubah={(nilai) => saatBerubah(b.Id, nilai)}
                                        galat={galat[`Pengeluaran.${String(b.Id)}.Jumlah`]}
                                    />
                                ) : (
                                    <span className="block text-right text-teks-sekunder">Dicatat nanti</span>
                                )}
                            </TableCell>
                            <TableCell data-aksi className={kelasSel} />
                        </TableRow>
                    );
                })}
            </TableBody>
        </TabelForm>
    );
}
