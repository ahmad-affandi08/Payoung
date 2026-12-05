import { router } from '@inertiajs/react';

import Panel from '@/Komponen/Kelola/Panel';
import Tombol from '@/Komponen/Formulir/Tombol';
import { FormatTanggalPendek, NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';
import { KalimatJamKurang, type JamKurangStaf } from '@/Fitur/Karyawan/PeriksaJadwal';
import type { KekuranganStaf, ShiftKosong, TukarShiftMenunggu } from '@/Tipe/Karyawan';

/** Shift yang ditolak karyawan dan belum lewat (D-361). */
export type ShiftDitolak = {
    Nama: string;
    Tanggal: string;
    JamMulai: string;
    JamSelesai: string;
    Alasan: string | null;
};

type Props = {
    alamat: string;
    kekurangan: KekuranganStaf[];
    tukarShift: TukarShiftMenunggu[];
    bolehKelola: boolean;
    /** D-361: shift kosong yang diambil karyawan dan menunggu keputusan. */
    shiftKosongDiajukan?: ShiftKosong[];
    shiftDitolak?: ShiftDitolak[];
    /** D-361: jam yang staf terjadwalnya di bawah saran dari penjualan. */
    jamKurang?: JamKurangStaf[];
};

const Waktu = (tanggal: string, mulai: string, selesai: string) =>
    `${NamaHariDariTanggal(tanggal)} ${FormatTanggalPendek(tanggal)} ${mulai}–${selesai}`;

/** Kalimat satu kekurangan staf, misal `Senin 21 Sep 10:00–14:00: kurang 1 orang (terjadwal 1 dari minimal 2)`. */
export function KalimatKekurangan(k: KekuranganStaf): string {
    return `${NamaHariDariTanggal(k.Tanggal)} ${FormatTanggalPendek(k.Tanggal)} ${k.JamMulai}–${k.JamSelesai}: kurang ${k.Kurang} orang (terjadwal ${k.Terjadwal} dari minimal ${k.Minimal})`;
}

/**
 * Hal yang perlu perhatian pengelola di atas jadwal: jam yang kurang staf menurut kebutuhan staf outlet dan permintaan
 * tukar shift yang menunggu keputusan (D-251), serta shift kosong yang diambil karyawan, shift yang ditolak karyawan,
 * dan jam yang staf terjadwalnya di bawah saran penjualan (D-361).
 */
export default function PanelPerhatianJadwal({
    alamat,
    kekurangan,
    tukarShift,
    bolehKelola,
    shiftKosongDiajukan = [],
    shiftDitolak = [],
    jamKurang = [],
}: Props) {
    if (
        kekurangan.length === 0 &&
        tukarShift.length === 0 &&
        shiftKosongDiajukan.length === 0 &&
        shiftDitolak.length === 0 &&
        jamKurang.length === 0
    ) {
        return null;
    }

    const Putuskan = (uuid: string, setuju: boolean) =>
        router.post(`${alamat}/shift-kosong/${uuid}/putuskan`, { Setuju: setuju }, { preserveScroll: true });

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            {shiftKosongDiajukan.length > 0 ? (
                <Panel
                    judul={`Shift kosong diambil (${shiftKosongDiajukan.length})`}
                    keterangan="Setujui agar shift masuk jadwal karyawan itu."
                >
                    <ul className="flex flex-col gap-3" aria-label="Shift kosong diambil">
                        {shiftKosongDiajukan.map((s) => (
                            <li key={s.Uuid} className="flex flex-col gap-2 rounded-panel border border-garis p-3">
                                <p className="text-isi text-teks-utama">
                                    <span className="font-semibold">{s.Pengaju}</span> mengambil{' '}
                                    {Waktu(s.Tanggal, s.JamMulai, s.JamSelesai)}.
                                </p>
                                {bolehKelola ? (
                                    <div className="flex flex-wrap gap-2">
                                        <Tombol onClick={() => Putuskan(s.Uuid, true)}>Berikan shift</Tombol>
                                        <Tombol varian="sekunder" onClick={() => Putuskan(s.Uuid, false)}>
                                            Tolak
                                        </Tombol>
                                    </div>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                </Panel>
            ) : null}
            {shiftDitolak.length > 0 ? (
                <Panel
                    judul={`Ditolak karyawan (${shiftDitolak.length})`}
                    keterangan="Ganti orangnya di jadwal, atau buat shift kosong."
                >
                    <ul className="flex flex-col gap-1" aria-label="Shift ditolak karyawan">
                        {shiftDitolak.map((s) => (
                            <li key={`${s.Nama}-${s.Tanggal}-${s.JamMulai}`} className="text-isi text-teks-utama">
                                <span className="font-semibold">{s.Nama}</span>{' '}
                                {Waktu(s.Tanggal, s.JamMulai, s.JamSelesai)}
                                {s.Alasan ? <span className="text-teks-sekunder"> | {s.Alasan}</span> : null}
                            </li>
                        ))}
                    </ul>
                </Panel>
            ) : null}
            {jamKurang.length > 0 ? (
                <Panel
                    judul={`Ramai, staf kurang (${jamKurang.length})`}
                    keterangan="Menurut penjualan 4 minggu terakhir."
                >
                    <ul className="flex flex-col gap-1" aria-label="Jam ramai kurang staf">
                        {jamKurang.map((k) => (
                            <li key={`${k.Tanggal}-${k.JamMulai}`} className="text-isi text-teks-utama">
                                {KalimatJamKurang(k)}
                            </li>
                        ))}
                    </ul>
                </Panel>
            ) : null}
            {kekurangan.length > 0 ? (
                <Panel
                    judul={`Kurang staf (${kekurangan.length})`}
                    keterangan="Jam berikut belum memenuhi kebutuhan staf minimal outlet."
                >
                    <ul className="flex flex-col gap-1" aria-label="Kekurangan staf">
                        {kekurangan.map((k) => (
                            <li key={`${k.Tanggal}-${k.JamMulai}`} className="text-isi text-teks-utama">
                                {KalimatKekurangan(k)}
                            </li>
                        ))}
                    </ul>
                </Panel>
            ) : null}
            {tukarShift.length > 0 ? (
                <Panel
                    judul={`Tukar shift menunggu keputusan (${tukarShift.length})`}
                    keterangan="Rekan sudah setuju. Jadwal berubah setelah Anda menyetujui."
                >
                    <ul className="flex flex-col gap-3" aria-label="Permintaan tukar shift">
                        {tukarShift.map((t) => (
                            <li key={t.Uuid} className="flex flex-col gap-2 rounded-panel border border-garis p-3">
                                <p className="text-isi text-teks-utama">
                                    <span className="font-semibold">{t.Pemohon}</span> menyerahkan{' '}
                                    {NamaHariDariTanggal(t.Tanggal)} {FormatTanggalPendek(t.Tanggal)} {t.JamMulai}–
                                    {t.JamSelesai} kepada <span className="font-semibold">{t.Rekan}</span>
                                    {t.TukarDengan ? `, ditukar dengan shift ${t.TukarDengan}` : ''}.
                                </p>
                                {t.Alasan !== '' ? (
                                    <p className="text-keterangan text-teks-sekunder">Alasan: {t.Alasan}</p>
                                ) : null}
                                {bolehKelola ? (
                                    <div className="flex flex-wrap gap-2">
                                        <Tombol
                                            onClick={() =>
                                                router.post(
                                                    `${alamat}/tukar-shift/${t.Uuid}/putuskan`,
                                                    { Setuju: true },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Setujui
                                        </Tombol>
                                        <Tombol
                                            varian="sekunder"
                                            onClick={() =>
                                                router.post(
                                                    `${alamat}/tukar-shift/${t.Uuid}/putuskan`,
                                                    { Setuju: false },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Tolak
                                        </Tombol>
                                    </div>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                </Panel>
            ) : null}
        </div>
    );
}
