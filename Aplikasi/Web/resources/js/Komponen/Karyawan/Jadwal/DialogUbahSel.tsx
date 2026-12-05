import { PlusIcon, TriangleAlertIcon, XIcon } from 'lucide-react';

import Tombol from '@/Komponen/Formulir/Tombol';
import PemilihJam, { type PilihanCepatJam } from '@/Komponen/Tanggal/PemilihJam';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { Button } from '@/Komponen/Ui/button';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Komponen/Ui/dropdown-menu';
import {
    BarisKosong,
    CekJam,
    FormatTanggalPendek,
    LabelShift,
    NamaHari,
    type BarisIsian,
} from '@/Fitur/Karyawan/LogikaJadwal';
import type { BlokSel, PeringatanJadwal } from '@/Fitur/Karyawan/PeriksaJadwal';
import type { BarisJadwal, ShiftKerja } from '@/Tipe/Karyawan';

type Props = {
    baris: BarisJadwal;
    tanggal: string;
    indeksHari: number;
    isian: BarisIsian[];
    blok: BlokSel[];
    shiftAktif: ShiftKerja[];
    namaShift: Map<string, string>;
    pilihanMulai: PilihanCepatJam[];
    pilihanSelesai: PilihanCepatJam[];
    peringatan: PeringatanJadwal[];
    saatUbah: (baris: BarisIsian[]) => void;
    saatTutup: () => void;
};

/**
 * Ubah shift satu karyawan pada satu hari (F-18, D-251, D-361). Perubahan langsung masuk isian halaman dan baru
 * terkirim lewat "Simpan jadwal", jadi beberapa sel bisa diubah lalu disimpan sekaligus. Peringatan (cuti, tidak bisa,
 * jeda) tampil di sini juga, dan alasan bila karyawan menolak shift ini.
 */
export default function DialogUbahSel(props: Props) {
    const { baris: b, tanggal, isian } = props;
    const hari = NamaHari[props.indeksHari] ?? '';
    const lain = props.blok.filter((x) => x.OutletLain);
    const ditolak = props.blok.filter((x) => !x.OutletLain && x.Konfirmasi === 'Ditolak');
    const terisi = isian.filter((x) => x.JamMulai !== '' || x.JamSelesai !== '');
    const Ganti = (indeks: number, bagian: Partial<BarisIsian>) =>
        props.saatUbah(isian.map((x, i) => (i === indeks ? { ...x, ...bagian, UuidShift: null } : x)));
    const Tambah = (baru: BarisIsian) => props.saatUbah([...terisi, baru]);
    const Hapus = (indeks: number) => {
        const sisa = isian.filter((_, i) => i !== indeks);

        props.saatUbah(sisa.length === 0 ? [BarisKosong()] : sisa);
    };

    return (
        <DialogFormulir
            judul={b.Nama}
            keterangan={`${hari}, ${FormatTanggalPendek(tanggal)} ${tanggal.slice(0, 4)}`}
            saatTutup={props.saatTutup}
        >
            <div className="flex flex-col gap-3">
                {b.Cuti[tanggal] ? (
                    <p className="text-isi text-teks-utama">
                        Sedang {b.Cuti[tanggal].Jenis.toLowerCase()} hari ini
                        {b.Cuti[tanggal].Berbayar ? '.' : ' (tidak digaji).'}
                    </p>
                ) : null}
                {lain.length > 0 ? (
                    <p className="text-isi text-teks-sekunder">
                        Juga bekerja di outlet lain {lain.map((x) => `${x.JamMulai}–${x.JamSelesai}`).join(', ')}.
                    </p>
                ) : null}
                {ditolak.map((x) => (
                    <p key={x.JamMulai} className="text-isi text-teks-utama">
                        Menolak shift {x.JamMulai}–{x.JamSelesai}
                        {x.AlasanTolak ? `: ${x.AlasanTolak}` : '.'}
                    </p>
                ))}
                {props.peringatan.length > 0 ? (
                    <ul className="flex flex-col gap-1" aria-label="Peringatan jadwal">
                        {props.peringatan.map((p) => (
                            <li key={p.Teks} className="flex items-start gap-1.5 text-isi text-teks-utama">
                                <TriangleAlertIcon
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0 text-peringatan"
                                />
                                {p.Teks}
                            </li>
                        ))}
                    </ul>
                ) : null}

                <div className="flex flex-col gap-2">
                    {isian.map((sel, n) => {
                        const nomor = n === 0 ? '' : ` ${n + 1}`;
                        const nama = sel.UuidShift ? props.namaShift.get(sel.UuidShift) : null;

                        return (
                            <div key={n} className="flex flex-col gap-0.5">
                                {nama ? (
                                    <span className="text-keterangan font-semibold text-teks-sekunder">{nama}</span>
                                ) : null}
                                <div className="flex items-center gap-2">
                                    {(['JamMulai', 'JamSelesai'] as const).map((kolom) => (
                                        <PemilihJam
                                            key={kolom}
                                            label={`${b.Nama} ${hari} ${kolom === 'JamMulai' ? 'mulai' : 'selesai'}${nomor}`}
                                            labelTersembunyi
                                            contoh={kolom === 'JamMulai' ? '08:00' : '16:00'}
                                            langkahMenit={15}
                                            pilihanCepat={
                                                kolom === 'JamMulai' ? props.pilihanMulai : props.pilihanSelesai
                                            }
                                            nilai={sel[kolom]}
                                            galat={
                                                sel[kolom] !== '' && !CekJam(sel[kolom]) ? 'Format JJ:MM' : undefined
                                            }
                                            saatBerubah={(baru) => Ganti(n, { [kolom]: baru })}
                                            className="flex-1"
                                        />
                                    ))}
                                    {isian.length > 1 || sel.JamMulai !== '' || sel.JamSelesai !== '' ? (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Hapus shift${nomor} ${b.Nama} ${hari}`}
                                            onClick={() => Hapus(n)}
                                        >
                                            <XIcon aria-hidden="true" className="size-4" />
                                        </Button>
                                    ) : null}
                                </div>
                            </div>
                        );
                    })}
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="outline"
                                className="self-start"
                                aria-label={`Tambah shift ${b.Nama} ${hari}`}
                            >
                                <PlusIcon aria-hidden="true" className="size-4" />
                                Tambah shift
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start">
                            {props.shiftAktif.map((s) => (
                                <DropdownMenuItem
                                    key={s.Uuid}
                                    onSelect={() =>
                                        Tambah({ JamMulai: s.JamMulai, JamSelesai: s.JamSelesai, UuidShift: s.Uuid })
                                    }
                                >
                                    {LabelShift(s)}
                                </DropdownMenuItem>
                            ))}
                            <DropdownMenuItem onSelect={() => props.saatUbah([...isian, BarisKosong()])}>
                                Jam sendiri
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <DialogFooter className="sm:justify-start">
                    <Tombol onClick={props.saatTutup}>Selesai</Tombol>
                    {terisi.length > 0 ? (
                        <Tombol varian="sekunder" onClick={() => props.saatUbah([BarisKosong()])}>
                            Jadikan libur
                        </Tombol>
                    ) : null}
                </DialogFooter>
                <p className="text-keterangan text-teks-sekunder">
                    Perubahan terkirim saat Anda menekan Simpan jadwal.
                </p>
            </div>
        </DialogFormulir>
    );
}
