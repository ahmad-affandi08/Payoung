import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import AksiMassalGaji, { MaksTambahanMassal } from '@/Komponen/Karyawan/AksiMassalGaji';
import DialogIsiAbsensi from '@/Komponen/Karyawan/DialogIsiAbsensi';
import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import Tombol from '@/Komponen/Formulir/Tombol';
import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import TabelData, { type KonteksAksiMassal } from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import PemilihTanggal from '@/Komponen/Tanggal/PemilihTanggal';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import DialogKonfirmasi from '@/Komponen/Tindakan/DialogKonfirmasi';
import TombolEkspor from '@/Komponen/Laporan/TombolEkspor';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import { DropdownMenuItem } from '@/Komponen/Ui/dropdown-menu';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import { JumlahkanDesimal } from '@/Pustaka/HitungDesimal';
import { TulisTanggal } from '@/Pustaka/Tanggal';
import { FormatDurasi } from '@/Fitur/Karyawan/PeriksaJadwal';
import { JenisStatusRekap, KeteranganStatusRekap } from '@/Fitur/Karyawan/StatusRekapGaji';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { BarisGajiKaryawan, OpsiAkunGaji, PropsDetailRekapGaji } from '@/Tipe/Karyawan';

const alamatDaftar = '/kelola/karyawan/gaji';

/** Akun beban gaji bawaan bagan akun awal. */
const KODE_BEBAN_GAJI = '6-1000';

function Rupiah(nilai: string) {
    return <span className="tabular-nums">{FormatRupiah(nilai)}</span>;
}

const kolom: KolomTabel<BarisGajiKaryawan>[] = [
    {
        id: 'Nama',
        accessorKey: 'Nama',
        header: 'Karyawan',
        meta: { label: 'Karyawan', prioritas: 'utama', wajib: true, kelasSel: 'text-teks-utama' },
        cell: ({ row }) => (
            <div className="flex flex-col">
                <span>{row.original.Nama}</span>
                {row.original.Catatan ? (
                    <span className="text-keterangan text-teks-sekunder">{row.original.Catatan}</span>
                ) : null}
            </div>
        ),
    },
    {
        id: 'GajiPokok',
        accessorKey: 'GajiPokok',
        header: 'Gaji pokok',
        enableSorting: false,
        meta: { label: 'Gaji pokok', prioritas: 'rendah', angka: true },
        cell: ({ row: { original: b } }) => (
            <span className="flex flex-col items-end">
                <span>{Rupiah(b.GajiPokok)}</span>
                {b.UpahHarian !== null && b.HariMasuk !== null ? (
                    <span className="text-keterangan text-teks-sekunder">
                        {b.HariMasuk} hari × {FormatRupiah(b.UpahHarian)}
                    </span>
                ) : b.HariProrata !== null ? (
                    <span className="text-keterangan text-teks-sekunder">Prorata {b.HariProrata} hari kerja</span>
                ) : null}
            </span>
        ),
    },
    {
        id: 'HariMasuk',
        accessorKey: 'HariMasuk',
        header: 'Hari masuk',
        enableSorting: false,
        meta: { label: 'Hari masuk', prioritas: 'rendah', angka: true },
        cell: ({ row: { original: b } }) => (b.HariMasuk === null ? '—' : `${String(b.HariMasuk)} hari`),
    },
    {
        id: 'Tunjangan',
        accessorKey: 'Tunjangan',
        header: 'Tunjangan',
        enableSorting: false,
        meta: { label: 'Tunjangan', prioritas: 'rendah', angka: true },
        cell: ({ row: { original: b } }) => (
            <span className="flex flex-col items-end">
                <span>{Rupiah(b.Tunjangan)}</span>
                {b.RincianTunjangan.length > 0 ? (
                    <span className="text-keterangan text-teks-sekunder">
                        {b.RincianTunjangan.map((t) => t.Nama).join(' | ')}
                    </span>
                ) : null}
            </span>
        ),
    },
    {
        id: 'Komisi',
        accessorKey: 'Komisi',
        header: 'Komisi',
        enableSorting: false,
        meta: { label: 'Komisi', prioritas: 'rendah', angka: true },
        cell: ({ row }) => Rupiah(row.original.Komisi),
    },
    {
        id: 'Tambahan',
        accessorKey: 'Tambahan',
        header: 'Tambahan',
        enableSorting: false,
        meta: { label: 'Tambahan', prioritas: 'rendah', angka: true },
        cell: ({ row }) => Rupiah(row.original.Tambahan),
    },
    {
        id: 'Lembur',
        accessorKey: 'Lembur',
        header: 'Lembur',
        enableSorting: false,
        meta: { label: 'Lembur', prioritas: 'rendah', angka: true },
        cell: ({ row: { original: b } }) => (
            <span className="flex flex-col items-end">
                <span>{Rupiah(b.Lembur)}</span>
                {b.LemburMenit > 0 ? (
                    <span className="text-keterangan text-teks-sekunder">{FormatDurasi(b.LemburMenit)}</span>
                ) : null}
            </span>
        ),
    },
    {
        id: 'PotonganKehadiran',
        header: 'Potongan kehadiran',
        enableSorting: false,
        meta: { label: 'Potongan terlambat & tidak masuk', prioritas: 'rendah', angka: true },
        cell: ({ row: { original: b } }) => (
            <span className="flex flex-col items-end">
                <span>{Rupiah(JumlahkanDesimal([b.PotonganTerlambat, b.PotonganTidakMasuk]))}</span>
                {b.TerlambatMenit > 0 || b.HariTidakMasuk > 0 ? (
                    <span className="text-keterangan text-teks-sekunder">
                        {b.TerlambatMenit} menit terlambat | {b.HariTidakMasuk} hari tidak masuk
                    </span>
                ) : null}
            </span>
        ),
    },
    {
        id: 'PotonganKasbon',
        accessorKey: 'PotonganKasbon',
        header: 'Potongan kasbon',
        enableSorting: false,
        meta: { label: 'Potongan kasbon', prioritas: 'rendah', angka: true },
        cell: ({ row }) => Rupiah(row.original.PotonganKasbon),
    },
    {
        id: 'PotonganLain',
        accessorKey: 'PotonganLain',
        header: 'Potongan lain',
        enableSorting: false,
        meta: { label: 'Potongan lain', prioritas: 'rendah', angka: true },
        cell: ({ row }) => Rupiah(row.original.PotonganLain),
    },
    // D-380: iuran BPJS bagian karyawan; kolom hanya berisi bila BPJS dinyalakan di Aturan gaji.
    {
        id: 'BpjsPekerja',
        accessorKey: 'BpjsPekerja',
        header: 'BPJS dipotong',
        enableSorting: false,
        meta: { label: 'BPJS dipotong', prioritas: 'rendah', angka: true },
        cell: ({ row: { original: b } }) => (
            <span className="flex flex-col items-end">
                <span>{Rupiah(b.BpjsPekerja)}</span>
                {b.RincianBpjs.length > 0 ? (
                    <span className="text-keterangan text-teks-sekunder">Usaha {FormatRupiah(b.BpjsPemberiKerja)}</span>
                ) : null}
            </span>
        ),
    },
    {
        id: 'Bersih',
        accessorKey: 'Bersih',
        header: 'Gaji bersih',
        enableSorting: false,
        meta: { label: 'Gaji bersih', prioritas: 'penting', angka: true },
        cell: ({ row }) => Rupiah(row.original.Bersih),
    },
];

type Dialog =
    | { jenis: 'ubah'; baris: BarisGajiKaryawan }
    | { jenis: 'bayar' }
    | { jenis: 'hapus' }
    | { jenis: 'isi-absensi' }
    | { jenis: 'setujui' }
    | { jenis: 'kembalikan' }
    | { jenis: 'batalkan-bayar' };

/**
 * Rincian rekap gaji (F-18 bagian 3). Draf: ubah tambahan & potongan per karyawan, setujui (D-376), atau hapus.
 * Disetujui: terkunci, bayar (jurnal gaji + potong kasbon) atau kembalikan ke draf. Setelah dibayar hanya bisa dilihat
 * dan diekspor. Slip gaji per karyawan bisa dicetak kapan saja (v3.35; selain yang dibayar bertanda DRAF).
 */
export default function HalamanDetailRekapGaji({
    Rekap,
    Baris,
    OpsiAkunKasBank,
    OpsiAkunBeban,
    Izin,
}: PropsDetailRekapGaji) {
    const [dialog, AturDialog] = useState<Dialog | null>(null);
    const [memproses, AturMemproses] = useState(false);
    const draf = Rekap.Status === 'Draf';
    const disetujui = Rekap.Status === 'Disetujui';
    const alamat = `${alamatDaftar}/${Rekap.Uuid}`;
    const bpjsUsaha = JumlahkanDesimal(Baris.map((b) => b.BpjsPemberiKerja));
    const Tutup = () => AturDialog(null);
    const opsiKirim = { onStart: () => AturMemproses(true), onFinish: () => AturMemproses(false), onSuccess: Tutup };

    const Hapus = () => router.delete(alamat, opsiKirim);
    const Setujui = () => router.post(`${alamat}/setujui`, {}, { ...opsiKirim, preserveScroll: true });
    const Kembalikan = () => router.post(`${alamat}/kembalikan`, {}, { ...opsiKirim, preserveScroll: true });

    return (
        <TataLetakAplikasi judul={`Rekap gaji ${Rekap.LabelSiklus.toLowerCase()} ${Rekap.LabelPeriode}`}>
            <AksiHalaman
                keterangan={KeteranganStatusRekap(Rekap.Status, Izin.Setujui)}
                langkah={[
                    ...(draf && Izin.Setujui
                        ? [
                              {
                                  label: 'Setujui rekap',
                                  saatKlik: () => AturDialog({ jenis: 'setujui' }),
                                  nonaktif: Baris.length === 0,
                              },
                          ]
                        : []),
                    ...(disetujui ? [{ label: 'Bayar gaji', saatKlik: () => AturDialog({ jenis: 'bayar' }) }] : []),
                ]}
                lainnya={[
                    ...(Baris.length > 0 ? [{ label: 'Cetak semua slip', href: `${alamat}/slip`, tabBaru: true }] : []),
                    // Di atas batas server, pakai centang di tabel (per potongan karyawan).
                    ...(draf && Baris.length > 0 && Baris.length <= MaksTambahanMassal
                        ? [{ label: 'Isi dari absensi', saatKlik: () => AturDialog({ jenis: 'isi-absensi' }) }]
                        : []),
                    ...(disetujui && Izin.Setujui
                        ? [{ label: 'Kembalikan ke draf', saatKlik: () => AturDialog({ jenis: 'kembalikan' }) }]
                        : []),
                    ...(Rekap.Status === 'Dibayar' && Izin.Setujui
                        ? [
                              {
                                  label: 'Batalkan pembayaran',
                                  saatKlik: () => AturDialog({ jenis: 'batalkan-bayar' }),
                                  bahaya: true,
                              },
                          ]
                        : []),
                    ...(draf
                        ? [{ label: 'Hapus draf', saatKlik: () => AturDialog({ jenis: 'hapus' }), bahaya: true }]
                        : []),
                ]}
            >
                <TombolEkspor alamat={`${alamat}/ekspor`} />
            </AksiHalaman>

            <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-isi sm:grid-cols-4">
                <div className="flex flex-col gap-1">
                    <dt className="text-teks-sekunder">Status</dt>
                    <dd>
                        <LabelStatus jenis={JenisStatusRekap(Rekap.Status)} teks={Rekap.LabelStatus} />
                    </dd>
                </div>
                <div className="flex flex-col gap-1">
                    <dt className="text-teks-sekunder">Gaji kotor</dt>
                    <dd className="text-teks-utama">{Rupiah(Rekap.TotalKotor)}</dd>
                </div>
                <div className="flex flex-col gap-1">
                    <dt className="text-teks-sekunder">Potongan</dt>
                    <dd className="text-teks-utama">{Rupiah(Rekap.TotalPotongan)}</dd>
                </div>
                <div className="flex flex-col gap-1">
                    <dt className="text-teks-sekunder">Gaji bersih dibayar</dt>
                    <dd className="font-semibold text-teks-utama">{Rupiah(Rekap.TotalBersih)}</dd>
                </div>
                {!/^0+(\.0+)?$/.test(bpjsUsaha) ? (
                    <div className="flex flex-col gap-1">
                        <dt className="text-teks-sekunder">BPJS ditanggung usaha</dt>
                        <dd className="text-teks-utama">{Rupiah(bpjsUsaha)}</dd>
                    </div>
                ) : null}
                {Rekap.DisetujuiOleh !== null ? (
                    <div className="flex flex-col gap-1">
                        <dt className="text-teks-sekunder">Disetujui oleh</dt>
                        <dd>
                            {Rekap.DisetujuiOleh}
                            {Rekap.DisetujuiPada ? ` | ${FormatTanggal(Rekap.DisetujuiPada.slice(0, 10))}` : ''}
                        </dd>
                    </div>
                ) : null}
                {Rekap.Status === 'Dibayar' ? (
                    <>
                        <div className="flex flex-col gap-1">
                            <dt className="text-teks-sekunder">Tanggal bayar</dt>
                            <dd>{FormatTanggal(Rekap.TanggalBayar)}</dd>
                        </div>
                        <div className="flex flex-col gap-1">
                            <dt className="text-teks-sekunder">Dibayar dari</dt>
                            <dd>{Rekap.AkunKasBank ?? '—'}</dd>
                        </div>
                        <div className="flex flex-col gap-1">
                            <dt className="text-teks-sekunder">Akun beban</dt>
                            <dd>{Rekap.AkunBeban ?? '—'}</dd>
                        </div>
                        <div className="flex flex-col gap-1">
                            <dt className="text-teks-sekunder">Jurnal</dt>
                            <dd>
                                {Rekap.Jurnal ? (
                                    <Link
                                        href={`/kelola/akuntansi/jurnal/${Rekap.Jurnal.Uuid}`}
                                        className="font-mono text-brand underline"
                                    >
                                        {Rekap.Jurnal.Nomor}
                                    </Link>
                                ) : (
                                    '—'
                                )}
                            </dd>
                        </div>
                    </>
                ) : null}
            </dl>

            <TabelData
                id="karyawan-rekap-gaji-baris"
                label="Gaji per karyawan"
                kolom={kolom}
                sumber={{ mode: 'lokal', data: Baris }}
                ambilIdBaris={(b) => b.UuidKaryawan}
                labelBaris={(b) => `gaji ${b.Nama}`}
                cari="Cari nama karyawan"
                {...(draf
                    ? {
                          aksiMassal: (konteks: KonteksAksiMassal<BarisGajiKaryawan>) => (
                              <AksiMassalGaji konteks={konteks} alamat={alamat} />
                          ),
                      }
                    : {})}
                aksiBaris={(b: BarisGajiKaryawan) => (
                    <>
                        {draf ? (
                            <DropdownMenuItem onSelect={() => AturDialog({ jenis: 'ubah', baris: b })}>
                                Ubah tambahan & potongan
                            </DropdownMenuItem>
                        ) : null}
                        <DropdownMenuItem asChild>
                            <a href={`${alamat}/slip?karyawan=${b.UuidKaryawan}`} target="_blank" rel="noreferrer">
                                Cetak slip gaji
                            </a>
                        </DropdownMenuItem>
                    </>
                )}
                kosong={{
                    judul: `Tidak ada karyawan bergaji ${Rekap.LabelSiklus.toLowerCase()} dengan gaji pokok atau komisi di periode ini.`,
                }}
            />

            {dialog?.jenis === 'ubah' ? (
                <FormUbahBaris alamat={alamat} baris={dialog.baris} jumlahHari={Rekap.JumlahHari} saatSelesai={Tutup} />
            ) : null}
            {dialog?.jenis === 'bayar' ? (
                <FormBayar
                    alamat={alamat}
                    totalBersih={Rekap.TotalBersih}
                    opsiKasBank={OpsiAkunKasBank}
                    opsiBeban={OpsiAkunBeban}
                    saatSelesai={Tutup}
                />
            ) : null}
            {dialog?.jenis === 'isi-absensi' ? (
                <DialogIsiAbsensi alamat={alamat} uuidKaryawan={Baris.map((b) => b.UuidKaryawan)} saatTutup={Tutup} />
            ) : null}
            {dialog?.jenis === 'hapus' ? (
                <DialogKonfirmasi
                    judul={`Hapus draf rekap gaji ${Rekap.LabelPeriode}?`}
                    labelAksi="Hapus draf"
                    memproses={memproses}
                    saatKonfirmasi={Hapus}
                    saatBatal={Tutup}
                >
                    <p>Tambahan dan potongan yang sudah diisi ikut terhapus. Draf bisa dibuat ulang kapan saja.</p>
                </DialogKonfirmasi>
            ) : null}
            {dialog?.jenis === 'setujui' ? (
                <DialogKonfirmasi
                    judul={`Setujui rekap gaji ${Rekap.LabelPeriode}?`}
                    labelAksi="Setujui rekap"
                    varian="utama"
                    memproses={memproses}
                    saatKonfirmasi={Setujui}
                    saatBatal={Tutup}
                >
                    <p>
                        {Baris.length} karyawan, gaji bersih {FormatRupiah(Rekap.TotalBersih)}. Setelah disetujui, angka
                        terkunci dan gaji siap dibayar.
                    </p>
                </DialogKonfirmasi>
            ) : null}
            {dialog?.jenis === 'kembalikan' ? (
                <DialogKonfirmasi
                    judul={`Kembalikan rekap gaji ${Rekap.LabelPeriode} ke draf?`}
                    labelAksi="Kembalikan ke draf"
                    varian="utama"
                    memproses={memproses}
                    saatKonfirmasi={Kembalikan}
                    saatBatal={Tutup}
                >
                    <p>Rekap bisa diubah lagi, lalu perlu disetujui ulang sebelum dibayar.</p>
                </DialogKonfirmasi>
            ) : null}
            {dialog?.jenis === 'batalkan-bayar' ? <FormBatalkanBayar alamat={alamat} saatSelesai={Tutup} /> : null}
        </TataLetakAplikasi>
    );
}

function TanpaDesimalNol(nilai: string): string {
    return nilai.replace(/\.00$/, '');
}

function KeAngka(teks: string): number {
    return Number(teks.replace(/\D/g, ''));
}

function FormUbahBaris({
    alamat,
    baris,
    jumlahHari,
    saatSelesai,
}: {
    alamat: string;
    baris: BarisGajiKaryawan;
    jumlahHari: number;
    saatSelesai: () => void;
}) {
    const formulir = useForm({
        Tambahan: TanpaDesimalNol(baris.Tambahan),
        Lembur: TanpaDesimalNol(baris.Lembur),
        PotonganTerlambat: TanpaDesimalNol(baris.PotonganTerlambat),
        PotonganTidakMasuk: TanpaDesimalNol(baris.PotonganTidakMasuk),
        PotonganKasbon: TanpaDesimalNol(baris.PotonganKasbon),
        PotonganLain: TanpaDesimalNol(baris.PotonganLain),
        HariMasuk: baris.UpahHarian === null || baris.HariMasuk === null ? '' : String(baris.HariMasuk),
        LemburMenit: baris.LemburMenit,
        Catatan: baris.Catatan ?? '',
    });

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.put(`${alamat}/baris/${baris.UuidKaryawan}`, { preserveScroll: true, onSuccess: saatSelesai });
    };

    return (
        <DialogFormulir
            judul={`Gaji ${baris.Nama}`}
            keterangan={`Gaji pokok ${FormatRupiah(baris.GajiPokok)} + tunjangan ${FormatRupiah(baris.Tunjangan)} + komisi ${FormatRupiah(baris.Komisi)}. Sisa kasbon ${FormatRupiah(baris.SisaKasbon)}.`}
            saatTutup={saatSelesai}
        >
            <form onSubmit={Kirim} className="grid gap-4 sm:grid-cols-2" noValidate>
                {baris.UpahHarian !== null ? (
                    <div className="sm:col-span-2">
                        <BidangTeks
                            label={`Hari masuk (maks. ${String(jumlahHari)})`}
                            nilai={formulir.data.HariMasuk}
                            saatBerubah={(nilai) => formulir.setData('HariMasuk', nilai.replace(/\D/g, ''))}
                            galat={formulir.errors.HariMasuk}
                            keterangan={`Gaji pokok = upah ${FormatRupiah(baris.UpahHarian)} × hari masuk. Dihitung dari absensi dan cuti berbayar. Ubah bila karyawan tidak mengisi absensi.`}
                            inputMode="numeric"
                            maxLength={2}
                            required
                        />
                    </div>
                ) : null}
                <BidangUang
                    label="Tambahan (bonus, insentif)"
                    nilai={formulir.data.Tambahan}
                    saatBerubah={(nilai) => formulir.setData('Tambahan', nilai)}
                    galat={formulir.errors.Tambahan}
                    required
                />
                <div className="grid grid-cols-2 gap-4">
                    <BidangTeks
                        label="Lembur (jam)"
                        nilai={String(Math.floor(formulir.data.LemburMenit / 60))}
                        saatBerubah={(nilai) =>
                            formulir.setData('LemburMenit', KeAngka(nilai) * 60 + (formulir.data.LemburMenit % 60))
                        }
                        galat={formulir.errors.LemburMenit}
                        inputMode="numeric"
                        maxLength={3}
                    />
                    <BidangTeks
                        label="Menit"
                        nilai={String(formulir.data.LemburMenit % 60)}
                        saatBerubah={(nilai) =>
                            formulir.setData(
                                'LemburMenit',
                                Math.floor(formulir.data.LemburMenit / 60) * 60 + Math.min(KeAngka(nilai), 59),
                            )
                        }
                        inputMode="numeric"
                        maxLength={2}
                    />
                </div>
                <BidangUang
                    label="Uang lembur"
                    nilai={formulir.data.Lembur}
                    saatBerubah={(nilai) => formulir.setData('Lembur', nilai)}
                    galat={formulir.errors.Lembur}
                    keterangan="Dihitung otomatis bila jam lembur diubah."
                    required
                />
                <BidangUang
                    label={`Potongan terlambat${baris.TerlambatMenit > 0 ? ` (${String(baris.TerlambatMenit)} menit)` : ''}`}
                    nilai={formulir.data.PotonganTerlambat}
                    saatBerubah={(nilai) => formulir.setData('PotonganTerlambat', nilai)}
                    galat={formulir.errors.PotonganTerlambat}
                    required
                />
                <BidangUang
                    label={`Potongan tidak masuk${baris.HariTidakMasuk > 0 ? ` (${String(baris.HariTidakMasuk)} hari)` : ''}`}
                    nilai={formulir.data.PotonganTidakMasuk}
                    saatBerubah={(nilai) => formulir.setData('PotonganTidakMasuk', nilai)}
                    galat={formulir.errors.PotonganTidakMasuk}
                    required
                />
                <BidangUang
                    label="Potongan kasbon"
                    nilai={formulir.data.PotonganKasbon}
                    saatBerubah={(nilai) => formulir.setData('PotonganKasbon', nilai)}
                    galat={formulir.errors.PotonganKasbon}
                    required
                />
                <BidangUang
                    label="Potongan lain"
                    nilai={formulir.data.PotonganLain}
                    saatBerubah={(nilai) => formulir.setData('PotonganLain', nilai)}
                    galat={formulir.errors.PotonganLain}
                    required
                />
                <BidangTeks
                    label="Catatan (opsional)"
                    nilai={formulir.data.Catatan}
                    saatBerubah={(nilai) => formulir.setData('Catatan', nilai)}
                    galat={formulir.errors.Catatan}
                    maxLength={255}
                />
                <DialogFooter className="sm:col-span-2 sm:justify-start">
                    <Tombol type="submit" memproses={formulir.processing}>
                        Simpan gaji
                    </Tombol>
                    <Tombol varian="sekunder" onClick={saatSelesai}>
                        Batal
                    </Tombol>
                </DialogFooter>
            </form>
        </DialogFormulir>
    );
}

function KeOpsi(daftar: OpsiAkunGaji[]) {
    return daftar.map((a) => ({ Nilai: a.Uuid, Label: a.Nama }));
}

function FormBayar({
    alamat,
    totalBersih,
    opsiKasBank,
    opsiBeban,
    saatSelesai,
}: {
    alamat: string;
    totalBersih: string;
    opsiKasBank: OpsiAkunGaji[];
    opsiBeban: OpsiAkunGaji[];
    saatSelesai: () => void;
}) {
    const hariIni = TulisTanggal(new Date());
    const formulir = useForm({
        Tanggal: hariIni,
        AkunKasBank: opsiKasBank[0]?.Uuid ?? '',
        AkunBeban: (opsiBeban.find((a) => a.Kode === KODE_BEBAN_GAJI) ?? opsiBeban[0])?.Uuid ?? '',
    });

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.post(`${alamat}/bayar`, { preserveScroll: true, onSuccess: saatSelesai });
    };

    return (
        <DialogFormulir
            judul="Bayar gaji"
            keterangan={`Gaji bersih ${FormatRupiah(totalBersih)} keluar dari akun kas/bank. Potongan kasbon dicatat sebagai pelunasan kasbon. Salah angka sesudah dibayar diperbaiki lewat Batalkan pembayaran.`}
            saatTutup={saatSelesai}
        >
            <form onSubmit={Kirim} className="grid gap-4 sm:grid-cols-2" noValidate>
                <PemilihTanggal
                    label="Tanggal bayar"
                    nilai={formulir.data.Tanggal}
                    saatBerubah={(nilai) => formulir.setData('Tanggal', nilai)}
                    galat={formulir.errors.Tanggal}
                    max={hariIni}
                    required
                />
                <BidangPilihan
                    label="Dibayar dari"
                    nilai={formulir.data.AkunKasBank}
                    opsi={KeOpsi(opsiKasBank)}
                    saatBerubah={(nilai) => formulir.setData('AkunKasBank', nilai)}
                    galat={formulir.errors.AkunKasBank}
                    required
                />
                <div className="sm:col-span-2">
                    <BidangPilihan
                        label="Akun beban gaji"
                        nilai={formulir.data.AkunBeban}
                        opsi={KeOpsi(opsiBeban)}
                        saatBerubah={(nilai) => formulir.setData('AkunBeban', nilai)}
                        galat={formulir.errors.AkunBeban}
                        required
                    />
                </div>
                <DialogFooter className="sm:col-span-2 sm:justify-start">
                    <Tombol type="submit" memproses={formulir.processing}>
                        Bayar dan jurnal
                    </Tombol>
                    <Tombol varian="sekunder" onClick={saatSelesai}>
                        Batal
                    </Tombol>
                </DialogFooter>
            </form>
        </DialogFormulir>
    );
}

function FormBatalkanBayar({ alamat, saatSelesai }: { alamat: string; saatSelesai: () => void }) {
    const formulir = useForm({ Alasan: '' });

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.post(`${alamat}/batalkan-bayar`, { preserveScroll: true, onSuccess: saatSelesai });
    };

    return (
        <DialogFormulir
            judul="Batalkan pembayaran gaji"
            keterangan="Jurnal gaji dibalik dan potongan kasbon dikembalikan. Rekap kembali ke draf untuk diperbaiki, disetujui, lalu dibayar ulang."
            saatTutup={saatSelesai}
        >
            <form onSubmit={Kirim} className="grid gap-4" noValidate>
                <BidangTeks
                    label="Alasan"
                    nilai={formulir.data.Alasan}
                    saatBerubah={(nilai) => formulir.setData('Alasan', nilai)}
                    galat={formulir.errors.Alasan}
                    maxLength={200}
                    required
                />
                <DialogFooter className="sm:justify-start">
                    <Tombol type="submit" varian="bahaya" memproses={formulir.processing}>
                        Batalkan pembayaran
                    </Tombol>
                    <Tombol varian="sekunder" onClick={saatSelesai}>
                        Batal
                    </Tombol>
                </DialogFooter>
            </form>
        </DialogFormulir>
    );
}
