import { CheckIcon, PlusIcon, TriangleAlertIcon, XIcon } from 'lucide-react';
import { useState } from 'react';

import { FormatTanggalPendek, NamaHari } from '@/Fitur/Karyawan/LogikaJadwal';
import {
    FormatDurasi,
    HitungMenitMinggu,
    HariKeDariTanggal,
    HitungHariKerja,
    PeriksaBatasJam,
    PeriksaLiburMinimal,
    PeriksaSel,
    SusunBlokSel,
    type BlokSel,
    type RingkasanHari,
} from '@/Fitur/Karyawan/PeriksaJadwal';
import { FormatPersen, FormatRupiahRingkas } from '@/Pustaka/Format';
import { BandingkanDesimal } from '@/Pustaka/HitungDesimal';
import { useLebarLayar } from '@/Komponen/TabelData/useLebarLayar';
import { cn } from '@/Komponen/Ui/utils';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Komponen/Ui/dropdown-menu';
import type { Isian } from '@/Fitur/Karyawan/LogikaJadwal';
import type { BarisJadwal, DataJadwalMingguan, ShiftKosong } from '@/Tipe/Karyawan';

type Props = {
    jadwal: DataJadwalMingguan;
    isian: Isian;
    hariIni: string;
    bolehKelola: boolean;
    ringkasan: RingkasanHari[];
    saatBukaSel: (uuidKaryawan: string, tanggal: string) => void;
    saatBuatShiftKosong: (tanggal: string) => void;
    saatBatalkanShiftKosong: (uuid: string) => void;
};

/** Warna blok per shift bernama (urut daftar shift). Jam ketik sendiri memakai warna netral. */
const warnaShift = ['bg-brand-lembut', 'bg-sukses-lembut', 'bg-info-lembut', 'bg-brand-lembut-sorot'];

const NamaHariPendek = (i: number) => (NamaHari[i] ?? '').slice(0, 3);

function KelasBlok(blok: BlokSel, indeksShift: Map<string, number>): string {
    if (blok.OutletLain) {
        return 'bg-permukaan-redup text-teks-sekunder';
    }

    if (blok.Konfirmasi === 'Ditolak') {
        return 'bg-bahaya-lembut text-teks-utama';
    }

    const indeks = blok.UuidShift ? indeksShift.get(blok.UuidShift) : undefined;

    return cn(
        indeks === undefined ? 'bg-permukaan-sorot' : warnaShift[indeks % warnaShift.length],
        'text-teks-utama',
        blok.Status !== 'Tersimpan' && 'outline outline-1 -outline-offset-1 outline-dashed outline-teks-sekunder',
    );
}

/** Keterangan kecil di bawah jam blok: outlet lain, draf, belum disimpan, atau jawaban karyawan. */
function LabelBlok(blok: BlokSel): string | null {
    if (blok.OutletLain) {
        return 'Outlet lain';
    }

    if (blok.Status === 'Diubah') {
        return 'Belum disimpan';
    }

    if (blok.Konfirmasi === 'Ditolak') {
        return 'Ditolak';
    }

    return blok.Status === 'Draf' ? 'Draf' : null;
}

type PropsSel = {
    baris: BarisJadwal;
    tanggal: string;
    indeksHari: number;
    props: Props;
    indeksShift: Map<string, number>;
    namaShift: Map<string, string>;
};

/** Satu sel karyawan × hari: blok shift berwarna, cuti, peringatan. Klik untuk mengubah. */
function SelKisi({ baris, tanggal, indeksHari, props, indeksShift, namaShift }: PropsSel) {
    const blok = SusunBlokSel(baris, props.isian, tanggal);
    const peringatan = PeriksaSel(
        baris,
        props.isian,
        props.jadwal.Hari,
        tanggal,
        props.jadwal.Aturan.JedaIstirahatMinimalJam,
    );
    const cuti = baris.Cuti[tanggal];
    // D-369: sel kosong di hari libur tetap karyawan bertuliskan "Libur tetap" (tetap bisa diisi bila memang perlu).
    const liburTetap = baris.HariLibur.includes(HariKeDariTanggal(tanggal));
    const hanyaOutletLain = blok.length > 0 && blok.every((b) => b.OutletLain);
    const bisaUbah = props.bolehKelola && baris.Aktif && !hanyaOutletLain;
    const isi = (
        <>
            {cuti ? (
                <span className="rounded-sm bg-peringatan-lembut px-1 text-keterangan font-semibold text-teks-utama">
                    {cuti.Jenis}
                    {cuti.Berbayar ? '' : ', tidak digaji'}
                </span>
            ) : null}
            {blok.map((b) => {
                const label = LabelBlok(b);
                const nama = b.UuidShift ? namaShift.get(b.UuidShift) : undefined;

                return (
                    <span
                        key={`${b.OutletLain ? 'L' : 'M'}-${b.JamMulai}`}
                        className={cn('flex flex-col rounded-sm px-1.5 py-1 text-left', KelasBlok(b, indeksShift))}
                    >
                        <span className="flex items-center gap-1 text-keterangan font-semibold tabular-nums">
                            {b.JamMulai}–{b.JamSelesai}
                            {b.Konfirmasi === 'Diterima' ? (
                                <CheckIcon aria-label="Diterima karyawan" className="size-3 shrink-0" />
                            ) : null}
                            {b.Konfirmasi === 'Ditolak' ? (
                                <XIcon aria-hidden="true" className="size-3 shrink-0" />
                            ) : null}
                        </span>
                        {nama || label ? (
                            <span className="truncate text-keterangan text-teks-sekunder">
                                {[nama, label].filter(Boolean).join(' | ')}
                            </span>
                        ) : null}
                    </span>
                );
            })}
            {peringatan.length > 0 ? (
                <span className="flex items-start gap-1 text-keterangan text-teks-utama">
                    <TriangleAlertIcon aria-hidden="true" className="mt-0.5 size-3 shrink-0 text-peringatan" />
                    <span>{peringatan.map((p) => p.Teks).join('. ')}</span>
                </span>
            ) : null}
            {blok.length === 0 && !cuti && liburTetap ? (
                <span className="m-auto text-keterangan text-teks-sekunder">Libur tetap</span>
            ) : null}
            {blok.length === 0 && !cuti && !liburTetap ? (
                bisaUbah ? (
                    <PlusIcon
                        aria-hidden="true"
                        className="m-auto size-4 text-teks-sekunder opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 pointer-coarse:opacity-100"
                    />
                ) : (
                    <span className="m-auto text-keterangan text-teks-sekunder">Libur</span>
                )
            ) : null}
        </>
    );
    const ringkas =
        blok.length === 0
            ? liburTetap
                ? 'libur tetap'
                : 'libur'
            : blok.map((b) => `${b.JamMulai}–${b.JamSelesai}`).join(', ');
    // Sel kosong bergaris putus tipis (slot yang bisa diisi), sel berisi tanpa garis karena bloknya sudah berwarna.
    // Hari ini cukup diberi rona lembut, bukan garis tebal yang terlihat seperti sel terpilih.
    const kosong = blok.length === 0 && !cuti;
    const kelas = cn(
        'group flex min-h-14 w-full min-w-0 flex-col gap-1 rounded-kontrol p-1',
        kosong ? 'border border-dashed border-garis' : 'border border-transparent',
        tanggal === props.hariIni && 'bg-brand-lembut/40',
        bisaUbah &&
            'hover:border-solid hover:border-brand hover:bg-permukaan-sorot focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none',
    );

    return bisaUbah ? (
        <button
            type="button"
            className={kelas}
            aria-label={`Ubah jadwal ${baris.Nama}, ${NamaHari[indeksHari] ?? ''} ${FormatTanggalPendek(tanggal)}: ${ringkas}`}
            onClick={() => props.saatBukaSel(baris.Uuid, tanggal)}
        >
            {isi}
        </button>
    ) : (
        <div className={kelas}>{isi}</div>
    );
}

/** Kepala baris karyawan: nama, jabatan, jam seminggu, dan peringatan batas jam. */
function KepalaKaryawan({ baris, props }: { baris: BarisJadwal; props: Props }) {
    const menit = HitungMenitMinggu(baris, props.isian, props.jadwal.Hari);
    const batas = PeriksaBatasJam(menit, props.jadwal.Aturan.BatasJamMingguan);
    const kurangLibur = PeriksaLiburMinimal(
        HitungHariKerja(baris, props.isian, props.jadwal.Hari),
        props.jadwal.Aturan.LiburMinimalPerMinggu,
    );

    return (
        <div className="flex min-w-0 flex-col justify-center">
            <p className="truncate text-isi font-semibold text-teks-utama" title={baris.Nama}>
                {baris.Nama}
            </p>
            <p className="truncate text-keterangan text-teks-sekunder">
                {[baris.Jabatan, baris.Aktif ? null : 'nonaktif'].filter(Boolean).join(' | ') || 'Tanpa jabatan'}
            </p>
            <p
                className={cn(
                    'flex items-center gap-1 text-keterangan tabular-nums',
                    batas ? 'font-semibold text-teks-utama' : 'text-teks-sekunder',
                )}
            >
                {batas ? <TriangleAlertIcon aria-hidden="true" className="size-3 shrink-0 text-peringatan" /> : null}
                {batas ? batas.Teks : `${FormatDurasi(menit)} seminggu`}
            </p>
            {kurangLibur ? (
                <p className="flex items-center gap-1 text-keterangan font-semibold text-teks-utama">
                    <TriangleAlertIcon aria-hidden="true" className="size-3 shrink-0 text-peringatan" />
                    {kurangLibur.Teks}
                </p>
            ) : null}
        </div>
    );
}

/** Shift kosong satu hari: chip per shift (klik untuk membatalkan) dan tombol membuat yang baru. */
function ShiftKosongHari({ tanggal, props }: { tanggal: string; props: Props }) {
    const daftar = props.jadwal.ShiftTerbuka.filter((s) => s.Tanggal === tanggal);
    const bolehBuat = props.bolehKelola && tanggal >= props.hariIni;
    const Chip = (s: ShiftKosong) => {
        const teks = `${s.JamMulai}–${s.JamSelesai}`;
        const kelas = cn(
            'flex w-full flex-col rounded-sm border border-dashed px-1.5 py-1 text-left',
            s.Status === 'Terisi' ? 'border-garis text-teks-sekunder' : 'border-brand text-teks-utama',
        );
        const isi = (
            <>
                <span className="text-keterangan font-semibold tabular-nums">{teks}</span>
                <span className="truncate text-keterangan text-teks-sekunder">
                    {s.Status === 'Diajukan' ? `Diambil ${s.Pengaju ?? ''}` : s.Label}
                </span>
            </>
        );

        return props.bolehKelola && s.Status !== 'Terisi' ? (
            <DropdownMenu key={s.Uuid}>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className={cn(kelas, 'hover:bg-permukaan-sorot')}
                        aria-label={`Shift kosong ${teks}, ${s.Label}`}
                    >
                        {isi}
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuItem onSelect={() => props.saatBatalkanShiftKosong(s.Uuid)}>
                        Batalkan shift kosong
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        ) : (
            <span key={s.Uuid} className={kelas}>
                {isi}
            </span>
        );
    };

    return (
        <div className="flex min-w-0 flex-col gap-1">
            {daftar.map(Chip)}
            {bolehBuat ? (
                <button
                    type="button"
                    title="Buat shift kosong"
                    className="flex min-h-8 items-center justify-center rounded-kontrol text-teks-sekunder hover:bg-permukaan-sorot hover:text-teks-utama pointer-coarse:min-h-11"
                    aria-label={`Buat shift kosong ${FormatTanggalPendek(tanggal)}`}
                    onClick={() => props.saatBuatShiftKosong(tanggal)}
                >
                    <PlusIcon aria-hidden="true" className="size-4" />
                </button>
            ) : null}
        </div>
    );
}

/**
 * Ringkasan satu hari. Hari tanpa jadwal cukup satu baris redup, angka nol tidak dipajang. Gaji, perkiraan
 * penjualan, dan persen hanya tampil bila ada isinya.
 */
function RingkasanSatuHari({ r }: { r: RingkasanHari }) {
    const jual = r.Penjualan !== null && BandingkanDesimal(r.Penjualan, '0') > 0 ? r.Penjualan : null;

    if (r.Staf === 0) {
        return (
            <div className="flex min-w-0 flex-col text-keterangan text-teks-sekunder tabular-nums">
                <span>Belum ada jadwal</span>
                {jual !== null ? <span>Jual ± {FormatRupiahRingkas(jual)}</span> : null}
            </div>
        );
    }

    return (
        <div className="flex min-w-0 flex-col text-keterangan tabular-nums">
            <span className="font-semibold text-teks-utama">
                {r.Staf} orang | {FormatDurasi(r.Menit)}
            </span>
            {r.Biaya !== null ? (
                <span className="text-teks-sekunder">Gaji ± {FormatRupiahRingkas(r.Biaya)}</span>
            ) : null}
            {jual !== null ? <span className="text-teks-sekunder">Jual ± {FormatRupiahRingkas(jual)}</span> : null}
            {r.Persen !== null && r.Biaya !== null && BandingkanDesimal(r.Biaya, '0') > 0 ? (
                <span
                    className={cn(
                        'flex items-center gap-1',
                        r.LewatTarget ? 'font-semibold text-teks-utama' : 'text-teks-sekunder',
                    )}
                >
                    {r.LewatTarget ? (
                        <TriangleAlertIcon aria-hidden="true" className="size-3 shrink-0 text-peringatan" />
                    ) : null}
                    Gaji {FormatPersen(r.Persen)}% dari jual
                </span>
            ) : null}
        </div>
    );
}

const kolom = 'grid grid-cols-[minmax(10rem,1.3fr)_repeat(7,minmax(0,1fr))] gap-1.5';

/**
 * Kisi jadwal mingguan (F-18, D-361) bergaya aplikasi penjadwalan: baris karyawan × kolom Senin–Minggu, blok shift
 * berwarna per shift bernama, draf dan belum disimpan bergaris putus, sel kosong bergaris putus tipis, hari ini berona lembut. Di bawahnya baris shift
 * kosong dan ringkasan per hari (staf, jam, biaya, penjualan). Di bawah 1024px (`useLebarLayar`) tampil per hari (pilih hari lalu daftar
 * karyawan) supaya tetap terbaca di HP.
 */
export default function KisiJadwal(props: Props) {
    const { jadwal } = props;
    const indeksShift = new Map(jadwal.ShiftKerja.map((s, i) => [s.Uuid, i]));
    const namaShift = new Map(jadwal.ShiftKerja.map((s) => [s.Uuid, s.Nama]));
    const awal = Math.max(0, jadwal.Hari.indexOf(props.hariIni));
    const [hariHp, AturHariHp] = useState(awal);
    const tanggalHp = jadwal.Hari[hariHp] ?? jadwal.Hari[0] ?? '';
    const ringkasHp = props.ringkasan[hariHp];
    const lebar = useLebarLayar();

    if (lebar === 'desktop') {
        return (
            <div className="flex flex-col gap-1.5" role="region" aria-label="Kisi jadwal mingguan">
                {/* Tidak menempel (sticky): kepala aplikasi sendiri sudah menempel di atas, keduanya akan bertumpuk. */}
                <div className={cn(kolom, 'pb-1')}>
                    <span className="self-end text-label font-semibold text-teks-sekunder">Karyawan</span>
                    {jadwal.Hari.map((tanggal, i) => (
                        <span
                            key={tanggal}
                            className={cn(
                                'flex flex-col rounded-kontrol px-1.5 py-1 text-label',
                                tanggal === props.hariIni
                                    ? 'bg-brand-lembut font-semibold text-teks-utama'
                                    : 'text-teks-sekunder',
                            )}
                        >
                            <span className="font-semibold text-teks-utama">{NamaHariPendek(i)}</span>
                            <span className="tabular-nums">{FormatTanggalPendek(tanggal)}</span>
                        </span>
                    ))}
                </div>
                {jadwal.Baris.map((b) => (
                    <div key={b.Uuid} className={cn(kolom, 'border-t border-garis pt-1.5')}>
                        <KepalaKaryawan baris={b} props={props} />
                        {jadwal.Hari.map((tanggal, i) => (
                            <SelKisi
                                key={tanggal}
                                baris={b}
                                tanggal={tanggal}
                                indeksHari={i}
                                props={props}
                                indeksShift={indeksShift}
                                namaShift={namaShift}
                            />
                        ))}
                    </div>
                ))}
                <div className={cn(kolom, 'border-t border-garis pt-1.5')}>
                    <div className="flex flex-col justify-center">
                        <p className="text-isi font-semibold text-teks-utama">Shift kosong</p>
                        <p className="text-keterangan text-teks-sekunder">Bisa diambil karyawan</p>
                    </div>
                    {jadwal.Hari.map((tanggal) => (
                        <ShiftKosongHari key={tanggal} tanggal={tanggal} props={props} />
                    ))}
                </div>
                <div className={cn(kolom, 'border-t border-garis pt-1.5')}>
                    <p className="self-center text-isi font-semibold text-teks-utama">Per hari</p>
                    {props.ringkasan.map((r) => (
                        <RingkasanSatuHari key={r.Tanggal} r={r} />
                    ))}
                </div>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <div className="grid grid-cols-7 gap-1" role="group" aria-label="Pilih hari">
                {jadwal.Hari.map((tanggal, i) => (
                    <button
                        key={tanggal}
                        type="button"
                        aria-pressed={i === hariHp}
                        onClick={() => AturHariHp(i)}
                        className={cn(
                            'flex min-h-11 flex-col items-center justify-center rounded-kontrol border text-keterangan',
                            i === hariHp ? 'border-brand bg-brand text-brand-teks' : 'border-garis text-teks-utama',
                            tanggal === props.hariIni && i !== hariHp && 'border-brand',
                        )}
                    >
                        <span className="font-semibold">{NamaHariPendek(i)}</span>
                        <span className="tabular-nums">{Number(tanggal.slice(8, 10))}</span>
                    </button>
                ))}
            </div>
            {ringkasHp ? (
                <div className="rounded-kontrol bg-permukaan-redup p-2">
                    <RingkasanSatuHari r={ringkasHp} />
                </div>
            ) : null}
            <ul
                className="flex flex-col gap-2"
                aria-label={`Jadwal ${NamaHari[hariHp] ?? ''} ${FormatTanggalPendek(tanggalHp)}`}
            >
                {jadwal.Baris.map((b) => (
                    <li
                        key={b.Uuid}
                        className="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] gap-2 border-b border-garis pb-2"
                    >
                        <KepalaKaryawan baris={b} props={props} />
                        <SelKisi
                            baris={b}
                            tanggal={tanggalHp}
                            indeksHari={hariHp}
                            props={props}
                            indeksShift={indeksShift}
                            namaShift={namaShift}
                        />
                    </li>
                ))}
            </ul>
            <div className="flex flex-col gap-1">
                <p className="text-label font-semibold text-teks-utama">Shift kosong</p>
                <ShiftKosongHari tanggal={tanggalHp} props={props} />
            </div>
        </div>
    );
}
