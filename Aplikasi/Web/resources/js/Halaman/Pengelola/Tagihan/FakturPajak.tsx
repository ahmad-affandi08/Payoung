import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangTeksPanjang from '@/Komponen/Formulir/BidangTeksPanjang';
import Tombol from '@/Komponen/Formulir/Tombol';
import Panel from '@/Komponen/Kelola/Panel';
import BarisPengaturanKonsol from '@/Komponen/Langganan/BarisPengaturanKonsol';
import { KolomUang } from '@/Komponen/Laporan/KolomLaporan';
import SaringLaporan from '@/Komponen/Laporan/SaringLaporan';
import { AmbilGalatUmum, KerangkaForm } from '@/Komponen/Pengelola/Tenant/FormTindakan';
import TabelData from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import { Button } from '@/Komponen/Ui/button';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import TataLetakPengelola from '@/TataLetak/TataLetakPengelola';

type BarisFaktur = {
    Uuid: string;
    Nomor: string;
    NamaTenant: string;
    DibayarPada: string | null;
    Status: string;
    Dpp: string;
    Ppn: string;
    NomorFakturPajak: string | null;
    Siap: boolean;
    Masalah: string[];
};

export type PropsFakturPajakLangganan = {
    Saring: { Dari: string; Sampai: string };
    Identitas: { Nama: string; Npwp: string; Alamat: string };
    BolehUbahIdentitas: boolean;
    BolehCatatNomor: boolean;
    Ringkasan: {
        JumlahDiperiksa: number;
        JumlahSiap: number;
        TotalDpp: string;
        TotalPpn: string;
        BisaDiekspor: boolean;
        MasalahUmum: string[];
    };
    Tagihan: BarisFaktur[];
    NotaKredit: { Jumlah: number; TotalDpp: string; TotalPpn: string; Masalah: { Nomor: string; Alasan: string }[] };
};

/**
 * PGL-14 (D-433, P-08 langkah 6): Faktur Pajak Keluaran atas tagihan langganan yang dibayar pada periode (XML impor
 * massal Coretax), pencatatan nomor Faktur Pajak, dan rekap nota kredit atas refund. Angka dibaca dari tagihan.
 */
export default function FakturPajakLangganan({
    Saring,
    Identitas,
    BolehUbahIdentitas,
    BolehCatatNomor,
    Ringkasan,
    Tagihan,
    NotaKredit,
}: PropsFakturPajakLangganan) {
    const [dialog, AturDialog] = useState<'identitas' | BarisFaktur | null>(null);
    const query = { dari: Saring.Dari, sampai: Saring.Sampai };
    const kueri = `?dari=${Saring.Dari}&sampai=${Saring.Sampai}`;

    const kolom: KolomTabel<BarisFaktur>[] = [
        {
            id: 'Nomor',
            accessorKey: 'Nomor',
            header: 'Tagihan',
            meta: { label: 'Tagihan', prioritas: 'utama', wajib: true, kelasSel: 'whitespace-nowrap font-mono' },
        },
        {
            id: 'NamaTenant',
            accessorKey: 'NamaTenant',
            header: 'Tenant',
            meta: { label: 'Tenant', prioritas: 'penting' },
        },
        {
            id: 'DibayarPada',
            accessorKey: 'DibayarPada',
            header: 'Dibayar',
            meta: { label: 'Dibayar', prioritas: 'rendah', kelasSel: 'whitespace-nowrap' },
            cell: ({ row }) => (row.original.DibayarPada ? FormatTanggal(row.original.DibayarPada) : ''),
        },
        KolomUang<BarisFaktur>('Dpp', 'DPP nilai lain', 'rendah'),
        KolomUang<BarisFaktur>('Ppn', 'PPN'),
        {
            id: 'NomorFakturPajak',
            header: 'Nomor Faktur Pajak',
            enableSorting: false,
            meta: { label: 'Nomor Faktur Pajak', prioritas: 'penting' },
            cell: ({ row: { original: baris } }) => (
                <span className="flex flex-wrap items-center gap-2">
                    <span className="font-mono tabular-nums">{baris.NomorFakturPajak ?? 'Belum dicatat'}</span>
                    {BolehCatatNomor ? (
                        <Button
                            variant="link"
                            className="h-auto p-0 text-label font-semibold"
                            onClick={() => AturDialog(baris)}
                        >
                            {baris.NomorFakturPajak ? 'Ubah' : 'Catat'}
                        </Button>
                    ) : null}
                </span>
            ),
        },
        {
            id: 'Siap',
            header: 'Kesiapan',
            enableSorting: false,
            meta: { label: 'Kesiapan', prioritas: 'penting' },
            cell: ({ row: { original: baris } }) =>
                baris.Siap ? (
                    <LabelStatus jenis="sukses" teks="Siap diekspor" />
                ) : (
                    <span className="flex flex-col gap-1">
                        <LabelStatus jenis="peringatan" teks="Dilewati" />
                        {baris.Masalah.map((alasan) => (
                            <span key={alasan} className="text-keterangan text-teks-sekunder">
                                {alasan}
                            </span>
                        ))}
                    </span>
                ),
        },
    ];

    return (
        <TataLetakPengelola judul="Faktur pajak langganan" jejak={[{ label: 'Tagihan', href: '/tagihan' }]}>
            <p className="max-w-3xl text-isi text-teks-sekunder">
                Tagihan langganan ber-PPN yang dibayar pada periode (tanggal WIB). Berkas XML diunggah ke Coretax, lalu
                nomor Faktur Pajak yang terbit dicatat di sini. Nomor itu dibutuhkan nota kredit bila tagihan di-refund.
            </p>

            <SaringLaporan alamat="/faktur-pajak-langganan" query={query} maksHari={366} pilihan={[]} />

            {Ringkasan.MasalahUmum.map((masalah) => (
                <Pemberitahuan key={masalah} jenis="peringatan">
                    {masalah}
                </Pemberitahuan>
            ))}

            <Panel
                judul="Berkas periode ini"
                keterangan={`${String(Ringkasan.JumlahSiap)} dari ${String(Ringkasan.JumlahDiperiksa)} tagihan siap. DPP nilai lain ${FormatRupiah(Ringkasan.TotalDpp)}, PPN ${FormatRupiah(Ringkasan.TotalPpn)}.`}
            >
                <div className="flex flex-wrap gap-2">
                    {Ringkasan.BisaDiekspor ? (
                        <Button asChild className="h-8 pointer-coarse:h-11 text-label font-semibold">
                            <a href={`/faktur-pajak-langganan/xml${kueri}`}>Unduh XML Coretax</a>
                        </Button>
                    ) : (
                        <Button disabled className="h-8 pointer-coarse:h-11 text-label font-semibold">
                            Unduh XML Coretax
                        </Button>
                    )}
                    {NotaKredit.Jumlah > 0 ? (
                        <Button asChild variant="outline" className="h-8 pointer-coarse:h-11 text-label font-semibold">
                            <a href={`/faktur-pajak-langganan/nota-kredit${kueri}`}>
                                Unduh nota kredit ({String(NotaKredit.Jumlah)})
                            </a>
                        </Button>
                    ) : null}
                </div>
                {NotaKredit.Jumlah > 0 ? (
                    <p className="mt-2 text-keterangan text-teks-sekunder">
                        Nota kredit periode ini membalik DPP {FormatRupiah(NotaKredit.TotalDpp)} dan PPN{' '}
                        {FormatRupiah(NotaKredit.TotalPpn)}.
                    </p>
                ) : null}
                {NotaKredit.Masalah.map((m) => (
                    <p key={m.Nomor} className="mt-2 text-keterangan text-teks-sekunder">
                        Refund tagihan {m.Nomor} belum bisa dibuatkan nota kredit. {m.Alasan}
                    </p>
                ))}
            </Panel>

            <TabelData
                id="faktur-pajak-langganan"
                label="Tagihan ber-PPN pada periode"
                kolom={kolom}
                sumber={{ mode: 'lokal', data: Tagihan }}
                ambilIdBaris={(b) => b.Uuid}
                cari={false}
                kosong={{ ilustrasi: true, judul: 'Tidak ada tagihan ber-PPN yang dibayar pada periode ini.' }}
            />

            <Panel judul="Identitas penjual di Faktur Pajak">
                <BarisPengaturanKonsol
                    judul="Payoung sebagai penjual"
                    aksi={
                        BolehUbahIdentitas ? (
                            <Tombol varian="sekunder" onClick={() => AturDialog('identitas')}>
                                Ubah identitas
                            </Tombol>
                        ) : undefined
                    }
                    keterangan="Status PKP diatur di Tagihan › Pengaturan. Alamat pembeli diambil dari alamat outlet pertama tenant."
                >
                    {Identitas.Nama === '' ? (
                        <p>Belum diisi.</p>
                    ) : (
                        <>
                            <p>
                                <strong className="text-teks-utama">{Identitas.Nama}</strong>
                            </p>
                            <p className="font-mono tabular-nums">{Identitas.Npwp}</p>
                            <p>{Identitas.Alamat}</p>
                        </>
                    )}
                </BarisPengaturanKonsol>
            </Panel>

            {dialog === 'identitas' ? (
                <FormIdentitas identitas={Identitas} saatSelesai={() => AturDialog(null)} />
            ) : null}
            {dialog !== null && dialog !== 'identitas' ? (
                <FormNomor baris={dialog} saatSelesai={() => AturDialog(null)} />
            ) : null}
        </TataLetakPengelola>
    );
}

function FormIdentitas({
    identitas,
    saatSelesai,
}: {
    identitas: PropsFakturPajakLangganan['Identitas'];
    saatSelesai: () => void;
}) {
    const formulir = useForm({ ...identitas, Alasan: '' });
    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.put('/tagihan/pengaturan/identitas-pajak', { preserveScroll: true, onSuccess: saatSelesai });
    };

    return (
        <KerangkaForm
            judul="Ubah identitas penjual"
            keterangan={<p>Dipakai di berkas Faktur Pajak yang diekspor sesudah ini. Perubahan tercatat di audit.</p>}
            labelKirim="Simpan identitas"
            memproses={formulir.processing}
            galatUmum={AmbilGalatUmum(formulir.errors)}
            saatKirim={Kirim}
            saatBatal={saatSelesai}
        >
            <BidangTeks
                label="Nama penjual"
                nilai={formulir.data.Nama}
                saatBerubah={(n) => formulir.setData('Nama', n)}
                galat={formulir.errors.Nama}
                required
            />
            <BidangTeks
                label="NPWP penjual"
                nilai={formulir.data.Npwp}
                saatBerubah={(n) => formulir.setData('Npwp', n)}
                galat={formulir.errors.Npwp}
                keterangan="15 atau 16 digit."
                kode
                required
            />
            <BidangTeksPanjang
                label="Alamat penjual"
                nilai={formulir.data.Alamat}
                baris={2}
                maksimal={500}
                saatBerubah={(n) => formulir.setData('Alamat', n)}
                galat={formulir.errors.Alamat}
                required
            />
            <BidangTeksPanjang
                label="Alasan perubahan"
                nilai={formulir.data.Alasan}
                baris={2}
                maksimal={500}
                saatBerubah={(n) => formulir.setData('Alasan', n)}
                galat={formulir.errors.Alasan}
                required
            />
        </KerangkaForm>
    );
}

function FormNomor({ baris, saatSelesai }: { baris: BarisFaktur; saatSelesai: () => void }) {
    const formulir = useForm({ NomorFakturPajak: baris.NomorFakturPajak ?? '' });
    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.put(`/tagihan/${baris.Uuid}/nomor-faktur-pajak`, { preserveScroll: true, onSuccess: saatSelesai });
    };

    return (
        <KerangkaForm
            judul={`Nomor Faktur Pajak ${baris.Nomor}`}
            keterangan={<p>Nomor yang diterbitkan Coretax untuk tagihan ini. Kosongkan bila salah ketik.</p>}
            labelKirim="Simpan nomor"
            memproses={formulir.processing}
            galatUmum={AmbilGalatUmum(formulir.errors)}
            saatKirim={Kirim}
            saatBatal={saatSelesai}
        >
            <BidangTeks
                label="Nomor Faktur Pajak"
                nilai={formulir.data.NomorFakturPajak}
                saatBerubah={(n) => formulir.setData('NomorFakturPajak', n)}
                galat={formulir.errors.NomorFakturPajak}
                maxLength={30}
                kode
            />
        </KerangkaForm>
    );
}
