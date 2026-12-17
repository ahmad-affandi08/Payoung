import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import BidangBerkas from '@/Komponen/Formulir/BidangBerkas';
import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import Tombol from '@/Komponen/Formulir/Tombol';
import PemilihTanggal from '@/Komponen/Tanggal/PemilihTanggal';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { FormatRupiah } from '@/Pustaka/Format';
import type { PropsBersamaAplikasi } from '@/Tipe/Aplikasi';
import type { BarisDetailPermintaan, OpsiAkunKasBank } from '@/Tipe/Pembelian';

type PropsDialogCatatPengeluaran = {
    alamat: string;
    baris: BarisDetailPermintaan;
    opsiAkun: OpsiAkunKasBank[];
    hariIni: string;
    lampiran: { Ekstensi: string[]; UkuranMaksimalKb: number };
    saatTutup: () => void;
};

/**
 * D-436: mencatat pembelian satu kebutuhan non-stok sebagai pengeluaran (kas keluar berjurnal, kategori biaya dari
 * baris). Nominal diisi sesuai nota, perkiraan hanya acuan. Foto nota opsional, tetapi dianjurkan.
 */
export default function DialogCatatPengeluaran({
    alamat,
    baris,
    opsiAkun,
    hariIni,
    lampiran,
    saatTutup,
}: PropsDialogCatatPengeluaran) {
    const { props } = usePage<PropsBersamaAplikasi>();
    const galat = props.errors;
    const [jumlah, AturJumlah] = useState('');
    const [akun, AturAkun] = useState(opsiAkun.length === 1 ? (opsiAkun[0]?.Uuid ?? '') : '');
    const [tanggal, AturTanggal] = useState(hariIni);
    const [foto, AturFoto] = useState<File[]>([]);
    const [periksa, AturPeriksa] = useState(false);
    const [memproses, AturMemproses] = useState(false);
    const perkiraan = baris.HargaPerkiraan === null ? 0 : Number(baris.HargaPerkiraan) * Number(baris.Jumlah);
    const judul = `Catat pembelian ${baris.NamaProduk}`;

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        AturPeriksa(true);

        if (jumlah === '' || Number(jumlah) <= 0 || akun === '' || tanggal === '') {
            return;
        }

        router.post(
            alamat,
            { Jumlah: jumlah, UuidAkunSumber: akun, Tanggal: tanggal, Foto: foto[0] ?? null },
            {
                forceFormData: foto.length > 0,
                preserveScroll: true,
                onStart: () => AturMemproses(true),
                onFinish: () => AturMemproses(false),
                onSuccess: saatTutup,
            },
        );
    };

    return (
        <DialogFormulir
            judul={judul}
            keterangan={
                <>
                    <span>
                        Dicatat sebagai pengeluaran kategori {baris.Kategori ?? 'biaya'}. Isi nominal sesuai nota.
                    </span>
                    {perkiraan > 0 ? <span>Perkiraan sebelumnya {FormatRupiah(String(perkiraan))}.</span> : null}
                </>
            }
            galatUmum={galat.Umum}
            saatTutup={saatTutup}
        >
            <form onSubmit={Kirim} noValidate className="flex flex-col gap-4" aria-label={judul}>
                <BidangUang
                    label="Nominal sesuai nota"
                    nilai={jumlah}
                    saatBerubah={AturJumlah}
                    galat={
                        galat.Jumlah ?? (periksa && (jumlah === '' || Number(jumlah) <= 0) ? 'Isi nominal.' : undefined)
                    }
                    required
                />
                <BidangPilihan
                    label="Dibayar dari"
                    nilai={akun}
                    kosong="Pilih kas atau bank"
                    opsi={opsiAkun.map((a) => ({ Nilai: a.Uuid, Label: a.Nama, Keterangan: a.Kode }))}
                    saatBerubah={AturAkun}
                    galat={galat.UuidAkunSumber ?? (periksa && akun === '' ? 'Pilih sumber dana.' : undefined)}
                    required
                />
                <PemilihTanggal
                    id="tanggal-pengeluaran-permintaan"
                    label="Tanggal beli"
                    nilai={tanggal}
                    max={hariIni}
                    saatBerubah={AturTanggal}
                    galat={galat.Tanggal}
                    required
                />
                <BidangBerkas
                    label="Foto nota"
                    berkas={foto}
                    saatBerubah={AturFoto}
                    ekstensi={lampiran.Ekstensi}
                    maksimal={1}
                    ukuranMaksimalKb={lampiran.UkuranMaksimalKb}
                    galat={galat.Foto}
                />
                <div className="flex flex-wrap justify-end gap-2">
                    <Tombol type="button" varian="sekunder" onClick={saatTutup}>
                        Batal
                    </Tombol>
                    <Tombol type="submit" memproses={memproses}>
                        Catat pengeluaran
                    </Tombol>
                </div>
            </form>
        </DialogFormulir>
    );
}
