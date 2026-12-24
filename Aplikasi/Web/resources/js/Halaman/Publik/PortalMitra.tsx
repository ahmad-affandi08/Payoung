import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import Tombol from '@/Komponen/Formulir/Tombol';
import KerangkaPelanggan from '@/Komponen/Publik/KerangkaPelanggan';
import TabelData from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { FormatPersen, FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';

type TenantRujukan = {
    Nama: string;
    Sumber: string;
    MulaiPada: string;
    StatusLangganan: string | null;
    Berbayar: boolean;
};
type Komisi = {
    NomorTagihan: string;
    NamaTenant: string;
    DasarKomisi: string;
    PersenKomisi: string;
    Jumlah: string;
    Status: 'Tertunda' | 'Dibayar' | 'Dibatalkan';
    DibuatPada: string | null;
};
type Pencairan = { Periode: string; Total: string; PotonganPajak: string; JumlahBersih: string; DibayarPada: string };
export type DataPortalMitra = {
    Nama: string;
    Kode: string;
    LabelJenis: string;
    PersenKomisi: string;
    KomisiBerulang: boolean;
    TautanPendaftaran: string;
    Ringkasan: { JumlahTenant: number; TenantBerbayar: number; KomisiTertunda: string; KomisiDibayar: string };
    Tenant: TenantRujukan[];
    Komisi: Komisi[];
    Pencairan: Pencairan[];
    Materi: { Judul: string; Teks: string }[];
};
export type PropsPortalMitra = { Portal: DataPortalMitra | null; EmailKode: string | null };

const kolomTenant: KolomTabel<TenantRujukan>[] = [
    { id: 'Nama', accessorKey: 'Nama', header: 'Tenant', meta: { label: 'Tenant', prioritas: 'utama', wajib: true } },
    {
        id: 'MulaiPada',
        accessorKey: 'MulaiPada',
        header: 'Mendaftar',
        meta: { label: 'Mendaftar', prioritas: 'penting' },
        cell: ({ row }) => FormatTanggal(row.original.MulaiPada),
    },
    {
        id: 'StatusLangganan',
        accessorKey: 'StatusLangganan',
        header: 'Langganan',
        meta: { label: 'Langganan', prioritas: 'penting' },
        cell: ({ row }) => (
            <LabelStatus
                jenis={row.original.Berbayar ? 'sukses' : 'netral'}
                teks={row.original.StatusLangganan ?? 'Belum ada'}
            />
        ),
    },
];

const kolomKomisi: KolomTabel<Komisi>[] = [
    {
        id: 'NomorTagihan',
        accessorKey: 'NomorTagihan',
        header: 'Tagihan',
        meta: { label: 'Tagihan', prioritas: 'utama', wajib: true, kelasSel: 'font-mono text-label' },
    },
    { id: 'NamaTenant', accessorKey: 'NamaTenant', header: 'Tenant', meta: { label: 'Tenant', prioritas: 'penting' } },
    {
        id: 'DasarKomisi',
        accessorKey: 'DasarKomisi',
        header: 'Dasar',
        meta: { label: 'Dasar', angka: true, prioritas: 'rendah' },
        cell: ({ row }) => `${FormatRupiah(row.original.DasarKomisi)} × ${FormatPersen(row.original.PersenKomisi)}%`,
    },
    {
        id: 'Jumlah',
        accessorKey: 'Jumlah',
        header: 'Komisi',
        meta: { label: 'Komisi', angka: true, prioritas: 'utama' },
        cell: ({ row }) => FormatRupiah(row.original.Jumlah),
    },
    {
        id: 'Status',
        accessorKey: 'Status',
        header: 'Status',
        meta: { label: 'Status', prioritas: 'penting' },
        cell: ({ row: { original: k } }) => (
            <LabelStatus
                jenis={k.Status === 'Dibayar' ? 'sukses' : k.Status === 'Dibatalkan' ? 'bahaya' : 'peringatan'}
                teks={k.Status}
            />
        ),
    },
];

const kolomPencairan: KolomTabel<Pencairan>[] = [
    {
        id: 'Periode',
        accessorKey: 'Periode',
        header: 'Periode',
        meta: { label: 'Periode', prioritas: 'utama', wajib: true, kelasSel: 'font-mono text-label' },
    },
    {
        id: 'Total',
        accessorKey: 'Total',
        header: 'Komisi',
        meta: { label: 'Komisi', angka: true, prioritas: 'penting' },
        cell: ({ row }) => FormatRupiah(row.original.Total),
    },
    {
        id: 'PotonganPajak',
        accessorKey: 'PotonganPajak',
        header: 'Potongan pajak',
        meta: { label: 'Potongan pajak', angka: true, prioritas: 'rendah' },
        cell: ({ row }) => FormatRupiah(row.original.PotonganPajak),
    },
    {
        id: 'JumlahBersih',
        accessorKey: 'JumlahBersih',
        header: 'Diterima',
        meta: { label: 'Diterima', angka: true, prioritas: 'utama' },
        cell: ({ row }) => FormatRupiah(row.original.JumlahBersih),
    },
    {
        id: 'DibayarPada',
        accessorKey: 'DibayarPada',
        header: 'Dibayar',
        meta: { label: 'Dibayar', prioritas: 'penting' },
        cell: ({ row }) => FormatTanggal(row.original.DibayarPada),
    },
];

/** PGL-23: portal mitra `/mitra`. Belum masuk → email lalu kode 6 digit. Sudah masuk → rujukan, komisi, pencairan, materi. */
export default function HalamanPortalMitra({ Portal, EmailKode }: PropsPortalMitra) {
    return (
        <KerangkaPelanggan toko="Payoung">
            <Head title="Portal mitra" />
            {Portal ? <Isi portal={Portal} /> : <FormMasuk emailKode={EmailKode} />}
        </KerangkaPelanggan>
    );
}

function FormMasuk({ emailKode }: { emailKode: string | null }) {
    const minta = useForm({ Email: emailKode ?? '' });
    const masuk = useForm({ Email: emailKode ?? '', Kode: '' });

    return (
        <section className="flex flex-col gap-4 rounded-panel border border-garis bg-permukaan p-6">
            <JudulHalaman>Portal mitra Payoung</JudulHalaman>
            {emailKode ? (
                <form
                    noValidate
                    className="flex flex-col gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        masuk.post('/mitra/masuk');
                    }}
                >
                    <p className="text-teks-sekunder">
                        Bila {emailKode} terdaftar sebagai mitra, kode 6 digit sudah kami kirim. Kode berlaku 10 menit.
                    </p>
                    <BidangTeks
                        label="Kode masuk"
                        nilai={masuk.data.Kode}
                        saatBerubah={(v) => masuk.setData('Kode', v)}
                        galat={masuk.errors.Kode}
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={6}
                        kode
                        required
                    />
                    <div className="flex flex-wrap gap-2">
                        <Tombol type="submit" memproses={masuk.processing}>
                            Masuk
                        </Tombol>
                        <Tombol
                            type="button"
                            varian="sekunder"
                            memproses={minta.processing}
                            onClick={() => minta.post('/mitra/kode')}
                        >
                            Kirim kode baru
                        </Tombol>
                    </div>
                </form>
            ) : (
                <form
                    noValidate
                    className="flex flex-col gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        minta.post('/mitra/kode');
                    }}
                >
                    <p className="text-teks-sekunder">
                        Masukkan email yang Anda daftarkan sebagai mitra. Kami kirim kode masuk 6 digit ke email itu.
                    </p>
                    <BidangTeks
                        label="Email mitra"
                        jenis="email"
                        nilai={minta.data.Email}
                        saatBerubah={(v) => minta.setData('Email', v)}
                        galat={minta.errors.Email}
                        autoComplete="email"
                        required
                    />
                    <div>
                        <Tombol type="submit" memproses={minta.processing}>
                            Kirim kode
                        </Tombol>
                    </div>
                </form>
            )}
        </section>
    );
}

function Isi({ portal }: { portal: DataPortalMitra }) {
    const [tersalin, AturTersalin] = useState<string | null>(null);
    const Salin = async (kunci: string, teks: string) => {
        try {
            await navigator.clipboard.writeText(teks);
            AturTersalin(kunci);
        } catch {
            AturTersalin(`gagal:${kunci}`);
        }
    };

    return (
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-center gap-2">
                <div className="min-w-0">
                    <JudulHalaman>{portal.Nama}</JudulHalaman>
                    <p className="text-teks-sekunder">
                        {portal.LabelJenis} | Kode {portal.Kode} | Komisi {FormatPersen(portal.PersenKomisi)}%
                        {portal.KomisiBerulang ? ' tiap tagihan lunas' : ' sekali per tenant'}
                    </p>
                </div>
                <div className="ml-auto">
                    <Tombol varian="sekunder" onClick={() => router.post('/mitra/keluar')}>
                        Keluar
                    </Tombol>
                </div>
            </div>

            <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Angka label="Tenant rujukan" nilai={String(portal.Ringkasan.JumlahTenant)} />
                <Angka label="Sudah berlangganan" nilai={String(portal.Ringkasan.TenantBerbayar)} />
                <Angka label="Komisi tertunda" nilai={FormatRupiah(portal.Ringkasan.KomisiTertunda)} />
                <Angka label="Komisi dibayar" nilai={FormatRupiah(portal.Ringkasan.KomisiDibayar)} />
            </dl>

            <section className="flex flex-col gap-3">
                <h2 className="text-subjudul font-semibold text-teks-utama">Materi ajakan</h2>
                <div className="flex flex-col gap-3 rounded-panel border border-garis bg-permukaan p-4">
                    <p className="text-keterangan text-teks-sekunder">Tautan pendaftaran Anda</p>
                    <code className="break-all font-mono text-keterangan">{portal.TautanPendaftaran}</code>
                    <div>
                        <Tombol varian="sekunder" onClick={() => void Salin('tautan', portal.TautanPendaftaran)}>
                            {tersalin === 'tautan'
                                ? 'Tautan tersalin'
                                : tersalin === 'gagal:tautan'
                                  ? 'Gagal, salin manual'
                                  : 'Salin tautan'}
                        </Tombol>
                    </div>
                </div>
                {portal.Materi.map((m) => (
                    <div
                        key={m.Judul}
                        className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-4"
                    >
                        <p className="font-semibold text-teks-utama">{m.Judul}</p>
                        <p className="whitespace-pre-line text-teks-sekunder">{m.Teks}</p>
                        <div>
                            <Tombol varian="sekunder" onClick={() => void Salin(m.Judul, m.Teks)}>
                                {tersalin === m.Judul
                                    ? 'Teks tersalin'
                                    : tersalin === `gagal:${m.Judul}`
                                      ? 'Gagal, salin manual'
                                      : 'Salin teks'}
                            </Tombol>
                        </div>
                    </div>
                ))}
            </section>

            <section className="flex flex-col gap-3">
                <h2 className="text-subjudul font-semibold text-teks-utama">Tenant rujukan</h2>
                <TabelData
                    id="portal-mitra-tenant"
                    label="Tenant rujukan"
                    kolom={kolomTenant}
                    sumber={{ mode: 'lokal', data: portal.Tenant }}
                    ambilIdBaris={(t) => `${t.Nama}-${t.MulaiPada}`}
                    urutBawaan="-MulaiPada"
                    cari="Cari nama tenant"
                    kosong={{ judul: 'Belum ada tenant yang mendaftar lewat tautan Anda.' }}
                />
            </section>

            <section className="flex flex-col gap-3">
                <h2 className="text-subjudul font-semibold text-teks-utama">Komisi</h2>
                <TabelData
                    id="portal-mitra-komisi"
                    label="Komisi"
                    kolom={kolomKomisi}
                    sumber={{ mode: 'lokal', data: portal.Komisi }}
                    ambilIdBaris={(k) => `${k.NomorTagihan}-${k.Status}`}
                    urutBawaan="-NomorTagihan"
                    cari="Cari nomor tagihan atau tenant"
                    kosong={{ judul: 'Belum ada komisi. Komisi muncul saat tagihan tenant rujukan lunas.' }}
                />
            </section>

            <section className="flex flex-col gap-3">
                <h2 className="text-subjudul font-semibold text-teks-utama">Pencairan</h2>
                <TabelData
                    id="portal-mitra-pencairan"
                    label="Pencairan komisi"
                    kolom={kolomPencairan}
                    sumber={{ mode: 'lokal', data: portal.Pencairan }}
                    ambilIdBaris={(p) => p.Periode}
                    urutBawaan="-Periode"
                    cari="Cari periode"
                    kosong={{ judul: 'Belum ada pencairan.' }}
                />
            </section>
        </div>
    );
}

function Angka({ label, nilai }: { label: string; nilai: string }) {
    return (
        <div className="flex flex-col gap-1 rounded-panel border border-garis bg-permukaan p-4">
            <dt className="text-keterangan text-teks-sekunder">{label}</dt>
            <dd className="text-judul font-bold tabular-nums text-teks-utama">{nilai}</dd>
        </div>
    );
}
