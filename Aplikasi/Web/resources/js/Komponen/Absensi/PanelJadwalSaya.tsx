import { router } from '@inertiajs/react';
import { useState } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangTeksPanjang from '@/Komponen/Formulir/BidangTeksPanjang';
import KotakCentang from '@/Komponen/Formulir/KotakCentang';
import Tombol from '@/Komponen/Formulir/Tombol';
import PemilihJam from '@/Komponen/Tanggal/PemilihJam';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { CekJam, FormatTanggalPendek, NamaHari, NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';
import { KirimJson } from '@/Pustaka/PermintaanJson';
import type { JadwalSaya, TidakBisaKerja } from '@/Tipe/Karyawan';

type Props = {
    jadwal: JadwalSaya;
    alamatDasar: string;
    /** D-371: shift yang form tukarnya langsung dibuka (dipilih dari kalender bulan). */
    bukaTukar?: string | null;
};

const TanpaBalasan = '-';

/** `Senin 21 Sep | 08:00–16:00`. */
export function LabelShiftSaya(s: { Tanggal: string; JamMulai: string; JamSelesai: string }): string {
    return `${NamaHariDariTanggal(s.Tanggal)} ${FormatTanggalPendek(s.Tanggal)} | ${s.JamMulai}–${s.JamSelesai}`;
}

type IsianTidakBisa = { HariKe: string; Seharian: boolean; JamMulai: string; JamSelesai: string; Catatan: string };

const opsiHari = NamaHari.map((nama, i) => ({ Nilai: String(i + 1), Label: nama }));

/** Isian waktu tidak bisa dari server: jam kosong = seharian. */
export function BuatIsianTidakBisa(daftar: TidakBisaKerja[]): IsianTidakBisa[] {
    return daftar.map((t) => ({
        HariKe: String(t.HariKe),
        Seharian: t.JamMulai === null || t.JamSelesai === null,
        JamMulai: t.JamMulai ?? '',
        JamSelesai: t.JamSelesai ?? '',
        Catatan: t.Catatan ?? '',
    }));
}

/** Baris sah: seharian, atau dua jam JJ:MM dengan mulai sebelum selesai. */
export function CekIsianTidakBisa(b: IsianTidakBisa): boolean {
    return b.Seharian || (CekJam(b.JamMulai) && CekJam(b.JamSelesai) && b.JamMulai < b.JamSelesai);
}

/** Bagian "Waktu saya tidak bisa kerja" (D-361): dipakai pengelola sebagai peringatan dan dihindari susun otomatis. */
function BagianTidakBisa({
    awal,
    Jalankan,
    mengirim,
}: {
    awal: TidakBisaKerja[];
    Jalankan: PenjalanPermintaan;
    mengirim: boolean;
}) {
    const [baris, AturBaris] = useState<IsianTidakBisa[] | null>(null);
    const Ubah = (i: number, bagian: Partial<IsianTidakBisa>) =>
        AturBaris((lama) => (lama ?? []).map((b, j) => (j === i ? { ...b, ...bagian } : b)));

    if (baris === null) {
        return (
            <div className="flex flex-col gap-2">
                <h3 className="text-isi font-semibold text-teks-utama">Waktu saya tidak bisa kerja</h3>
                {awal.length === 0 ? (
                    <p className="text-keterangan text-teks-sekunder">Belum diisi. Contoh: kuliah tiap Selasa pagi.</p>
                ) : (
                    <ul className="flex flex-col gap-1" aria-label="Waktu tidak bisa kerja">
                        {awal.map((t, i) => (
                            <li key={i} className="text-isi text-teks-utama">
                                {NamaHari[t.HariKe - 1]},{' '}
                                {t.JamMulai && t.JamSelesai ? `${t.JamMulai}–${t.JamSelesai}` : 'seharian'}
                                {t.Catatan ? <span className="text-teks-sekunder"> | {t.Catatan}</span> : null}
                            </li>
                        ))}
                    </ul>
                )}
                <div>
                    <Tombol varian="sekunder" onClick={() => AturBaris(BuatIsianTidakBisa(awal))}>
                        Atur waktu tidak bisa
                    </Tombol>
                </div>
            </div>
        );
    }

    const sah = baris.every(CekIsianTidakBisa);

    return (
        <div className="flex flex-col gap-3 rounded-panel bg-permukaan-redup p-3">
            <h3 className="text-isi font-semibold text-teks-utama">Waktu saya tidak bisa kerja</h3>
            {baris.map((b, i) => (
                <div key={i} className="flex flex-col gap-2 border-b border-garis pb-3">
                    <div className="grid gap-2 sm:grid-cols-2">
                        <BidangPilihan
                            label={`Hari ${i + 1}`}
                            nilai={b.HariKe}
                            opsi={opsiHari}
                            saatBerubah={(n) => Ubah(i, { HariKe: n })}
                        />
                        <BidangTeks
                            label={`Keterangan ${i + 1} (opsional)`}
                            nilai={b.Catatan}
                            maxLength={120}
                            saatBerubah={(n) => Ubah(i, { Catatan: n })}
                        />
                    </div>
                    <KotakCentang label="Seharian" nilai={b.Seharian} saatBerubah={(n) => Ubah(i, { Seharian: n })} />
                    {b.Seharian ? null : (
                        <div className="grid grid-cols-2 gap-2">
                            <PemilihJam
                                label={`Dari jam ${i + 1}`}
                                contoh="08:00"
                                nilai={b.JamMulai}
                                saatBerubah={(n) => Ubah(i, { JamMulai: n })}
                            />
                            <PemilihJam
                                label={`Sampai jam ${i + 1}`}
                                contoh="12:00"
                                nilai={b.JamSelesai}
                                saatBerubah={(n) => Ubah(i, { JamSelesai: n })}
                            />
                        </div>
                    )}
                    <div>
                        <Tombol varian="sekunder" onClick={() => AturBaris(baris.filter((_, j) => j !== i))}>
                            Hapus
                        </Tombol>
                    </div>
                </div>
            ))}
            {baris.length < 14 ? (
                <div>
                    <Tombol
                        varian="sekunder"
                        onClick={() =>
                            AturBaris([
                                ...baris,
                                { HariKe: '1', Seharian: true, JamMulai: '', JamSelesai: '', Catatan: '' },
                            ])
                        }
                    >
                        Tambah waktu
                    </Tombol>
                </div>
            ) : null}
            {!sah ? (
                <p className="text-keterangan text-teks-sekunder">Isi jam dari dan sampai, atau centang Seharian.</p>
            ) : null}
            <div className="flex flex-wrap gap-2">
                <Tombol
                    memproses={mengirim}
                    disabled={!sah}
                    onClick={() =>
                        void Jalankan(
                            '/ketersediaan',
                            {
                                Baris: baris.map((b) => ({
                                    HariKe: Number(b.HariKe),
                                    JamMulai: b.Seharian ? null : b.JamMulai,
                                    JamSelesai: b.Seharian ? null : b.JamSelesai,
                                    Catatan: b.Catatan.trim(),
                                })),
                            },
                            () => AturBaris(null),
                            'PUT',
                        )
                    }
                >
                    Simpan waktu tidak bisa
                </Tombol>
                <Tombol varian="sekunder" onClick={() => AturBaris(null)}>
                    Batal
                </Tombol>
            </div>
        </div>
    );
}

type PenjalanPermintaan = (
    jalur: string,
    badan: Record<string, unknown>,
    sukses?: () => void,
    metode?: 'POST' | 'PUT',
) => Promise<void>;

/**
 * Jadwal pribadi di halaman Absen (D-251, D-361): shift 14 hari ke depan dengan jawaban Bisa / Tidak bisa (beralasan),
 * tukar shift, shift kosong di outlet saya yang bisa diambil, dan waktu rutin tidak bisa kerja. Tukar shift: pilih
 * shift sendiri, pilih rekan, boleh minta salah satu shift rekan sebagai balasan, tulis alasan. Rekan menerima atau
 * menolak, lalu pengelola yang menyetujui. Jadwal baru berubah setelah itu.
 */
export default function PanelJadwalSaya({ jadwal, alamatDasar, bukaTukar = null }: Props) {
    const [uuidTolak, AturTolak] = useState<string | null>(null);
    const [alasanTolak, AturAlasanTolak] = useState('');
    const [uuidShift, AturShift] = useState<string | null>(bukaTukar);
    const [uuidRekan, AturRekan] = useState('');
    const [uuidBalasan, AturBalasan] = useState(TanpaBalasan);
    const [alasan, AturAlasan] = useState('');
    const [mengirim, AturMengirim] = useState(false);
    const [galat, AturGalat] = useState<string | null>(null);
    const rekan = jadwal.Rekan.find((r) => r.Uuid === uuidRekan);
    const Segarkan = () => router.reload({ only: ['JadwalSaya', 'KalenderJadwal'] });
    const Tutup = () => {
        AturShift(null);
        AturRekan('');
        AturBalasan(TanpaBalasan);
        AturAlasan('');
        AturGalat(null);
    };
    const Jalankan: PenjalanPermintaan = async (jalur, badan, sukses, metode = 'POST') => {
        AturMengirim(true);
        AturGalat(null);

        try {
            await KirimJson<unknown>(`${alamatDasar}${jalur}`, badan, metode);
            sukses?.();
            Segarkan();
        } catch (kesalahan) {
            AturGalat(kesalahan instanceof Error ? kesalahan.message : 'Permintaan gagal dikirim. Coba lagi.');
        } finally {
            AturMengirim(false);
        }
    };

    const Jawab = (uuid: string, terima: boolean, alasan = '') =>
        void Jalankan(`/jadwal/${uuid}/konfirmasi`, { Terima: terima, Alasan: alasan.trim() }, () => {
            AturTolak(null);
            AturAlasanTolak('');
        });

    return (
        <section className="flex flex-col gap-3" aria-labelledby="judul-jadwal-saya">
            <h2 id="judul-jadwal-saya" className="text-subjudul font-semibold text-teks-utama">
                Jadwal saya
            </h2>
            {galat ? <p className="text-keterangan font-semibold text-bahaya">{galat}</p> : null}

            {jadwal.Masuk.length > 0 ? (
                <ul className="flex flex-col gap-2" aria-label="Permintaan tukar untuk Anda">
                    {jadwal.Masuk.map((m) => (
                        <li
                            key={m.Uuid}
                            className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-3"
                        >
                            <p className="text-isi text-teks-utama">
                                <span className="font-semibold">{m.Pemohon}</span> minta Anda menggantikan{' '}
                                {LabelShiftSaya(m)}
                                {m.TukarDengan ? `, dan Anda menyerahkan ${m.TukarDengan}` : ''}.
                            </p>
                            {m.Alasan !== '' ? (
                                <p className="text-keterangan text-teks-sekunder">Alasan: {m.Alasan}</p>
                            ) : null}
                            <div className="flex flex-wrap gap-2">
                                <Tombol
                                    memproses={mengirim}
                                    onClick={() => void Jalankan(`/tukar-shift/${m.Uuid}/tanggapi`, { Terima: true })}
                                >
                                    Terima
                                </Tombol>
                                <Tombol
                                    varian="sekunder"
                                    memproses={mengirim}
                                    onClick={() => void Jalankan(`/tukar-shift/${m.Uuid}/tanggapi`, { Terima: false })}
                                >
                                    Tolak
                                </Tombol>
                            </div>
                        </li>
                    ))}
                </ul>
            ) : null}

            {jadwal.Shift.length === 0 ? (
                <p className="text-isi text-teks-sekunder">Belum ada shift untuk 14 hari ke depan.</p>
            ) : null}
            <ul className="flex flex-col gap-2" aria-label="Shift 14 hari ke depan">
                {jadwal.Shift.map((s) => (
                    <li key={s.Uuid} className="rounded-panel border border-garis bg-permukaan p-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="min-w-0 flex-1 text-isi text-teks-utama">
                                {LabelShiftSaya(s)}
                                {s.NamaOutlet ? <span className="text-teks-sekunder"> | {s.NamaOutlet}</span> : null}
                            </span>
                            {s.Konfirmasi === 'Diterima' ? <LabelStatus jenis="sukses" teks="Bisa masuk" /> : null}
                            {s.Konfirmasi === 'Ditolak' ? <LabelStatus jenis="bahaya" teks="Tidak bisa" /> : null}
                            {s.Konfirmasi !== 'Diterima' ? (
                                <Tombol memproses={mengirim} onClick={() => Jawab(s.Uuid, true)}>
                                    Bisa
                                </Tombol>
                            ) : null}
                            {s.Konfirmasi !== 'Ditolak' && uuidTolak !== s.Uuid ? (
                                <Tombol
                                    varian="sekunder"
                                    onClick={() => {
                                        AturTolak(s.Uuid);
                                        AturAlasanTolak('');
                                    }}
                                >
                                    Tidak bisa
                                </Tombol>
                            ) : null}
                            {uuidShift !== s.Uuid ? (
                                <Tombol
                                    varian="sekunder"
                                    onClick={() => {
                                        Tutup();
                                        AturShift(s.Uuid);
                                    }}
                                >
                                    Tukar
                                </Tombol>
                            ) : null}
                        </div>
                        {s.Konfirmasi === 'Ditolak' && s.AlasanTolak ? (
                            <p className="mt-1 text-keterangan text-teks-sekunder">Alasan: {s.AlasanTolak}</p>
                        ) : null}
                        {uuidTolak === s.Uuid ? (
                            <div className="mt-3 flex flex-col gap-2 rounded-panel bg-permukaan-redup p-3">
                                <BidangTeksPanjang
                                    label="Kenapa tidak bisa?"
                                    nilai={alasanTolak}
                                    saatBerubah={AturAlasanTolak}
                                    baris={2}
                                    maksimal={200}
                                    required
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Tombol
                                        memproses={mengirim}
                                        disabled={alasanTolak.trim().length < 3}
                                        onClick={() => Jawab(s.Uuid, false, alasanTolak)}
                                    >
                                        Kirim jawaban
                                    </Tombol>
                                    <Tombol varian="sekunder" onClick={() => AturTolak(null)}>
                                        Batal
                                    </Tombol>
                                </div>
                            </div>
                        ) : null}
                        {uuidShift === s.Uuid ? (
                            <div className="mt-3 flex flex-col gap-3 rounded-panel bg-permukaan-redup p-3">
                                <BidangPilihan
                                    label="Tukar dengan"
                                    nilai={uuidRekan}
                                    opsi={jadwal.Rekan.map((r) => ({ Nilai: r.Uuid, Label: r.Nama }))}
                                    saatBerubah={(n) => {
                                        AturRekan(n);
                                        AturBalasan(TanpaBalasan);
                                    }}
                                    kosong="Pilih rekan"
                                    required
                                />
                                {rekan ? (
                                    <BidangPilihan
                                        label="Shift rekan sebagai balasan"
                                        nilai={uuidBalasan}
                                        opsi={[
                                            { Nilai: TanpaBalasan, Label: 'Tanpa balasan, rekan mengambil alih' },
                                            ...rekan.Shift.map((x) => ({ Nilai: x.Uuid, Label: LabelShiftSaya(x) })),
                                        ]}
                                        saatBerubah={AturBalasan}
                                    />
                                ) : null}
                                <BidangTeksPanjang
                                    label="Alasan (opsional)"
                                    nilai={alasan}
                                    saatBerubah={AturAlasan}
                                    baris={2}
                                    maksimal={200}
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Tombol
                                        memproses={mengirim}
                                        disabled={uuidRekan === ''}
                                        onClick={() =>
                                            void Jalankan(
                                                '/tukar-shift',
                                                {
                                                    UuidJadwal: s.Uuid,
                                                    UuidRekan: uuidRekan,
                                                    UuidJadwalRekan: uuidBalasan === TanpaBalasan ? null : uuidBalasan,
                                                    Alasan: alasan.trim(),
                                                },
                                                Tutup,
                                            )
                                        }
                                    >
                                        Kirim permintaan
                                    </Tombol>
                                    <Tombol varian="sekunder" onClick={Tutup}>
                                        Batal
                                    </Tombol>
                                </div>
                            </div>
                        ) : null}
                    </li>
                ))}
            </ul>

            {jadwal.Diajukan.length > 0 ? (
                <ul className="flex flex-col gap-2" aria-label="Permintaan tukar yang Anda ajukan">
                    {jadwal.Diajukan.map((d) => (
                        <li
                            key={d.Uuid}
                            className="flex flex-wrap items-center gap-2 rounded-panel border border-garis p-3"
                        >
                            <span className="min-w-0 flex-1 text-isi text-teks-utama">
                                {LabelShiftSaya(d)} ke {d.Rekan}
                                {d.TukarDengan ? `, ditukar dengan ${d.TukarDengan}` : ''}
                                {d.AlasanKeputusan ? (
                                    <span className="text-teks-sekunder"> | {d.AlasanKeputusan}</span>
                                ) : null}
                            </span>
                            <LabelStatus
                                jenis={
                                    d.Status === 'Disetujui' ? 'sukses' : d.Status === 'Ditolak' ? 'bahaya' : 'netral'
                                }
                                teks={d.Label}
                            />
                            {d.Status === 'MenungguRekan' || d.Status === 'MenungguPengelola' ? (
                                <Tombol
                                    varian="sekunder"
                                    memproses={mengirim}
                                    onClick={() => void Jalankan(`/tukar-shift/${d.Uuid}/batal`, {})}
                                >
                                    Batalkan
                                </Tombol>
                            ) : null}
                        </li>
                    ))}
                </ul>
            ) : null}

            {jadwal.ShiftTerbuka.length > 0 ? (
                <div className="flex flex-col gap-2">
                    <h3 className="text-isi font-semibold text-teks-utama">Shift kosong yang bisa diambil</h3>
                    <ul className="flex flex-col gap-2" aria-label="Shift kosong">
                        {jadwal.ShiftTerbuka.map((k) => (
                            <li
                                key={k.Uuid}
                                className="flex flex-wrap items-center gap-2 rounded-panel border border-dashed border-brand p-3"
                            >
                                <span className="min-w-0 flex-1 text-isi text-teks-utama">
                                    {LabelShiftSaya(k)}
                                    {k.NamaOutlet ? (
                                        <span className="text-teks-sekunder"> | {k.NamaOutlet}</span>
                                    ) : null}
                                    {k.Catatan ? <span className="text-teks-sekunder"> | {k.Catatan}</span> : null}
                                </span>
                                {k.Status === 'Diajukan' ? (
                                    <LabelStatus jenis="netral" teks={k.Label} />
                                ) : (
                                    <Tombol
                                        memproses={mengirim}
                                        onClick={() => void Jalankan(`/shift-kosong/${k.Uuid}/ambil`, {})}
                                    >
                                        Ambil shift
                                    </Tombol>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ) : null}

            <BagianTidakBisa
                key={JSON.stringify(jadwal.TidakBisa)}
                awal={jadwal.TidakBisa}
                Jalankan={Jalankan}
                mengirim={mengirim}
            />
        </section>
    );
}
