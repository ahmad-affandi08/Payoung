import { router } from '@inertiajs/react';
import { CheckIcon, ChevronLeftIcon, ChevronRightIcon, MoonIcon, SunIcon, XIcon, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import FormMintaKoreksi from '@/Komponen/Absensi/FormMintaKoreksi';
import BidangTeksPanjang from '@/Komponen/Formulir/BidangTeksPanjang';
import Tombol from '@/Komponen/Formulir/Tombol';
import { Button } from '@/Komponen/Ui/button';
import { cn } from '@/Komponen/Ui/utils';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { DurasiShiftMenit, FormatMenitRingkas } from '@/Fitur/Absensi/LogikaHariIni';
import {
    GeserBulan,
    JudulHari,
    LabelAksesSel,
    LabelSel,
    NamaBulanTahun,
    PilihanAwal,
    RingkasBulan,
    SusunKisi,
    type NadaLabel,
} from '@/Fitur/Absensi/LogikaKalender';
import { NamaHari } from '@/Fitur/Karyawan/LogikaJadwal';
import { KirimJson } from '@/Pustaka/PermintaanJson';
import type { HariKalender, KalenderJadwal, ShiftKalender, StatusHariKalender } from '@/Tipe/Karyawan';

type Props = {
    kalender: KalenderJadwal;
    alamatDasar: string;
    /** Shift yang bisa ditukar dari tampilan Daftar (14 hari ke depan). */
    uuidBisaTukar: string[];
    saatTukar: (uuidJadwal: string) => void;
    /** Isi tambahan di atas kalender (pilihan tampilan Bulan | Daftar). */
    kepala?: ReactNode;
};

const kelasLabel: Record<NadaLabel, string> = {
    shift: 'bg-brand-lembut text-brand-gelap',
    libur: 'text-teks-sekunder',
    cuti: 'bg-info-lembut text-info',
};

const tandaStatus: Record<StatusHariKalender, { Ikon: LucideIcon | null; Kelas: string }> = {
    Hadir: { Ikon: CheckIcon, Kelas: 'bg-sukses' },
    Terlambat: { Ikon: null, Kelas: 'bg-peringatan' },
    TidakHadir: { Ikon: XIcon, Kelas: 'bg-bahaya' },
};

/** `08:20` → `08.20` (jam absen ditulis bertitik seperti di halaman Absen). */
const JamTitik = (jam: string) => jam.replace(':', '.');

function Sel({
    hari,
    angka,
    diBulan,
    kini,
    dipilih,
    saatPilih,
}: {
    hari: HariKalender | null;
    angka: number;
    diBulan: boolean;
    kini: boolean;
    dipilih: boolean;
    saatPilih: () => void;
}) {
    if (!diBulan || hari === null) {
        return (
            <span aria-hidden="true" className="flex h-14 justify-center pt-1.5 text-isi text-teks-sekunder opacity-40">
                {angka}
            </span>
        );
    }

    const label = LabelSel(hari);
    const tanda = hari.Status ? tandaStatus[hari.Status] : null;
    const adaKosong = hari.ShiftKosong.some((k) => k.Status === 'Terbuka');

    return (
        <button
            type="button"
            onClick={saatPilih}
            aria-pressed={dipilih}
            aria-current={kini ? 'date' : undefined}
            aria-label={LabelAksesSel(hari)}
            className={cn(
                'relative flex h-14 min-w-0 flex-col items-center gap-0.5 rounded-panel pt-1.5 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none',
                dipilih
                    ? 'bg-brand text-brand-teks'
                    : kini
                      ? 'ring-2 ring-brand ring-inset'
                      : 'hover:bg-permukaan-redup',
            )}
        >
            <span className="text-isi leading-4 font-semibold tabular-nums">{angka}</span>
            {label ? (
                <span
                    className={cn(
                        'max-w-full truncate rounded-kontrol px-0.5 text-keterangan font-semibold',
                        dipilih ? 'bg-permukaan text-brand-gelap' : kelasLabel[label.Nada],
                        label.Nada === 'libur' && !dipilih ? 'font-normal' : '',
                    )}
                >
                    {label.Teks}
                </span>
            ) : null}
            {tanda ? (
                <span
                    aria-hidden="true"
                    className={cn(
                        'absolute top-0.5 right-0.5 grid size-3.5 place-items-center rounded-full text-permukaan',
                        tanda.Kelas,
                    )}
                >
                    {tanda.Ikon ? (
                        <tanda.Ikon className="size-2.5" strokeWidth={3} />
                    ) : (
                        <span className="text-keterangan leading-none font-bold">!</span>
                    )}
                </span>
            ) : null}
            {adaKosong ? (
                <span aria-hidden="true" className="absolute bottom-1 size-1.5 rounded-full bg-aksen" />
            ) : null}
        </button>
    );
}

function StatusHari({ hari }: { hari: HariKalender }) {
    if (hari.Status === 'Hadir') {
        return <LabelStatus jenis="sukses" teks="Hadir" />;
    }

    if (hari.Status === 'Terlambat') {
        const menit = Math.max(...hari.Absen.map((a) => a.TerlambatMenit));

        return <LabelStatus jenis="peringatan" teks={`Terlambat ${menit} menit`} />;
    }

    return hari.Status === 'TidakHadir' ? <LabelStatus jenis="bahaya" teks="Tidak hadir" /> : null;
}

function BarisShift({ shift, kanan }: { shift: ShiftKalender; kanan: ReactNode }) {
    const Ikon = Number(shift.JamMulai.slice(0, 2)) >= 17 ? MoonIcon : SunIcon;
    const jam = `${shift.JamMulai}–${shift.JamSelesai}`;

    return (
        <div className="flex items-start gap-3">
            <span className="grid size-10 shrink-0 place-items-center rounded-panel bg-brand-lembut text-brand">
                <Ikon aria-hidden="true" className="size-5" />
            </span>
            <div className="flex min-w-0 flex-1 flex-col">
                <span className="text-subjudul font-semibold text-teks-utama tabular-nums">
                    {shift.Nama ? `${shift.Nama} | ${jam}` : jam}
                </span>
                <span className="truncate text-keterangan text-teks-sekunder">
                    {[shift.NamaOutlet, FormatMenitRingkas(DurasiShiftMenit(shift))].filter(Boolean).join(' | ')}
                </span>
                {kanan ? <span className="mt-1">{kanan}</span> : null}
            </div>
        </div>
    );
}

const LabelKonfirmasi = (s: ShiftKalender) =>
    s.Konfirmasi === 'Diterima' ? (
        <LabelStatus jenis="sukses" teks="Bisa masuk" />
    ) : s.Konfirmasi === 'Ditolak' ? (
        <LabelStatus jenis="bahaya" teks="Tidak bisa" />
    ) : (
        <LabelStatus jenis="netral" teks="Belum dijawab" />
    );

/**
 * Kalender jadwal sebulan di tab Jadwal halaman Absen (D-371, pola aplikasi karyawan seperti Talenta dan Homebase): kisi
 * Senin–Minggu berlabel shift, tanda hadir/terlambat/tidak hadir untuk hari yang lewat, titik untuk shift kosong, dan
 * ringkasan bulan. Mengetuk tanggal membuka rinciannya di bawah: jam absen sebenarnya dan minta koreksi untuk hari yang
 * lewat, jawaban Bisa / Tidak bisa, tukar, dan ambil shift kosong untuk hari depan. Pindah bulan memuat ulang hanya
 * `KalenderJadwal` lewat `?bulan=`.
 */
export default function KalenderJadwalSaya({ kalender, alamatDasar, uuidBisaTukar, saatTukar, kepala }: Props) {
    const { Bulan, BulanMin, BulanMaks, HariIni, Hari } = kalender;
    const [pilih, AturPilih] = useState(() => PilihanAwal(Bulan, HariIni));
    const [memuat, AturMemuat] = useState(false);
    const [mengirim, AturMengirim] = useState(false);
    const [galat, AturGalat] = useState<string | null>(null);
    const [uuidTolak, AturTolak] = useState<string | null>(null);
    const [alasanTolak, AturAlasanTolak] = useState('');
    const [koreksi, AturKoreksi] = useState(false);
    const kisi = SusunKisi(Bulan, Hari);
    const ringkas = RingkasBulan(Hari);
    const hari = Hari.find((h) => h.Tanggal === pilih) ?? null;

    const Pindah = (bulan: string) =>
        router.reload({
            only: ['KalenderJadwal'],
            data: { bulan },
            onStart: () => AturMemuat(true),
            onFinish: () => AturMemuat(false),
        });
    const PilihTanggal = (tanggal: string) => {
        AturPilih(tanggal);
        AturTolak(null);
        AturKoreksi(false);
        AturGalat(null);
    };
    const Jalankan = async (jalur: string, badan: Record<string, unknown>, sukses?: () => void) => {
        AturMengirim(true);
        AturGalat(null);

        try {
            await KirimJson<unknown>(`${alamatDasar}${jalur}`, badan);
            sukses?.();
            router.reload({ only: ['KalenderJadwal', 'JadwalSaya'] });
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

    const lewat = hari !== null && hari.Tanggal < HariIni;
    const bisaKoreksi =
        hari !== null &&
        lewat &&
        (hari.Status === 'TidakHadir' || hari.Status === 'Terlambat' || hari.Absen.some((a) => a.KeluarOtomatis));
    const jenisKoreksi = hari?.Absen.some((a) => a.KeluarOtomatis) && hari.Status === 'Hadir' ? 'Keluar' : 'Masuk';

    return (
        <>
            <section
                aria-labelledby="judul-kalender-jadwal"
                aria-busy={memuat}
                className="flex flex-col gap-3 rounded-panel border border-garis bg-permukaan p-3"
            >
                {kepala}
                <div className="flex items-center gap-1">
                    <h2
                        id="judul-kalender-jadwal"
                        className="min-w-0 flex-1 text-subjudul font-semibold text-teks-utama"
                    >
                        {NamaBulanTahun(Bulan)}
                    </h2>
                    {!HariIni.startsWith(Bulan) ? (
                        <Tombol varian="sekunder" bentuk="pil" onClick={() => Pindah(HariIni.slice(0, 7))}>
                            Hari ini
                        </Tombol>
                    ) : null}
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label="Bulan sebelumnya"
                        disabled={memuat || Bulan <= BulanMin}
                        onClick={() => Pindah(GeserBulan(Bulan, -1))}
                    >
                        <ChevronLeftIcon aria-hidden="true" />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label="Bulan berikutnya"
                        disabled={memuat || Bulan >= BulanMaks}
                        onClick={() => Pindah(GeserBulan(Bulan, 1))}
                    >
                        <ChevronRightIcon aria-hidden="true" />
                    </Button>
                </div>

                <dl className="grid grid-cols-4 border-b border-garis pb-3 text-center" aria-label="Ringkasan bulan">
                    {[
                        ['shift', ringkas.Shift],
                        ['terjadwal', FormatMenitRingkas(ringkas.Menit)],
                        ['hadir', ringkas.Hadir],
                        ringkas.TidakHadir > 0 ? ['tidak hadir', ringkas.TidakHadir] : ['libur', ringkas.Libur],
                    ].map(([label, nilai]) => (
                        <div key={label} className="flex flex-col-reverse">
                            <dt className="text-keterangan text-teks-sekunder">{label}</dt>
                            <dd className="text-subjudul font-semibold text-teks-utama tabular-nums">{nilai}</dd>
                        </div>
                    ))}
                </dl>

                <div className={cn('flex flex-col gap-1', memuat ? 'opacity-50' : '')}>
                    <div aria-hidden="true" className="grid grid-cols-7 text-center text-keterangan font-semibold">
                        {NamaHari.map((h) => (
                            <span key={h} className={h === 'Minggu' ? 'text-peringatan' : 'text-teks-sekunder'}>
                                {h.slice(0, 3)}
                            </span>
                        ))}
                    </div>
                    <div className="grid grid-cols-7" role="group" aria-label={`Tanggal ${NamaBulanTahun(Bulan)}`}>
                        {kisi.map((sel) => (
                            <Sel
                                key={sel.Tanggal}
                                hari={sel.Hari}
                                angka={sel.Angka}
                                diBulan={sel.DiBulan}
                                kini={sel.Tanggal === HariIni}
                                dipilih={sel.Tanggal === pilih}
                                saatPilih={() => PilihTanggal(sel.Tanggal)}
                            />
                        ))}
                    </div>
                </div>

                <ul
                    aria-label="Arti tanda"
                    className="flex flex-wrap gap-x-3 gap-y-1 text-keterangan text-teks-sekunder"
                >
                    <li className="inline-flex items-center gap-1">
                        <span aria-hidden="true" className="size-2.5 rounded-full bg-sukses" />
                        Hadir
                    </li>
                    <li className="inline-flex items-center gap-1">
                        <span aria-hidden="true" className="size-2.5 rounded-full bg-peringatan" />
                        Terlambat
                    </li>
                    <li className="inline-flex items-center gap-1">
                        <span aria-hidden="true" className="size-2.5 rounded-full bg-bahaya" />
                        Tidak hadir
                    </li>
                    <li className="inline-flex items-center gap-1">
                        <span aria-hidden="true" className="size-2.5 rounded-full bg-aksen" />
                        Ada shift kosong
                    </li>
                </ul>
            </section>

            {hari ? (
                <section
                    aria-labelledby="judul-rincian-hari"
                    className="flex flex-col gap-3 rounded-panel border border-garis bg-permukaan p-4"
                >
                    <div className="flex items-center gap-2">
                        <h3 id="judul-rincian-hari" className="min-w-0 flex-1 text-label text-teks-sekunder">
                            {JudulHari(hari.Tanggal, HariIni)}
                        </h3>
                        <StatusHari hari={hari} />
                    </div>
                    {galat ? <p className="text-keterangan font-semibold text-bahaya">{galat}</p> : null}

                    {hari.Cuti ? (
                        <p className="rounded-panel bg-info-lembut px-3 py-2 text-isi text-info">
                            {hari.Cuti}. Tidak perlu absen hari ini.
                        </p>
                    ) : null}
                    {hari.Shift.length === 0 && hari.Cuti === null ? (
                        <p className="text-isi text-teks-sekunder">
                            {hari.LiburTetap ? 'Hari libur tetap Anda.' : 'Tidak ada shift.'}
                        </p>
                    ) : null}

                    {hari.Shift.map((s) => {
                        const bisaJawab = !lewat && hari.Absen.length === 0;

                        return (
                            <div key={s.Uuid} className="flex flex-col gap-2">
                                <BarisShift shift={s} kanan={bisaJawab ? LabelKonfirmasi(s) : null} />
                                {bisaJawab && s.Konfirmasi === 'Ditolak' && s.AlasanTolak ? (
                                    <p className="text-keterangan text-teks-sekunder">Alasan: {s.AlasanTolak}</p>
                                ) : null}
                                {bisaJawab ? (
                                    <div className="grid grid-cols-3 gap-2">
                                        <Tombol
                                            memproses={mengirim}
                                            disabled={s.Konfirmasi === 'Diterima'}
                                            onClick={() => Jawab(s.Uuid, true)}
                                        >
                                            Bisa
                                        </Tombol>
                                        <Tombol
                                            varian="sekunder"
                                            disabled={s.Konfirmasi === 'Ditolak'}
                                            onClick={() => {
                                                AturTolak(s.Uuid);
                                                AturAlasanTolak('');
                                            }}
                                        >
                                            Tidak bisa
                                        </Tombol>
                                        {uuidBisaTukar.includes(s.Uuid) ? (
                                            <Tombol varian="sekunder" onClick={() => saatTukar(s.Uuid)}>
                                                Tukar
                                            </Tombol>
                                        ) : null}
                                    </div>
                                ) : null}
                                {uuidTolak === s.Uuid ? (
                                    <div className="flex flex-col gap-2 rounded-panel bg-permukaan-redup p-3">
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
                                {s.Rekan.length > 0 ? (
                                    <p className="text-keterangan text-teks-sekunder">
                                        {s.Rekan.join(', ')} juga shift ini
                                    </p>
                                ) : null}
                            </div>
                        );
                    })}

                    {hari.Absen.length > 0 ? (
                        <dl
                            className="flex flex-col divide-y divide-garis border-t border-garis"
                            aria-label="Absen hari ini"
                        >
                            {hari.Absen.map((a, i) => (
                                <div key={i} className="contents">
                                    <div className="flex justify-between py-2 text-isi">
                                        <dt className="text-teks-sekunder">Masuk</dt>
                                        <dd className="font-semibold text-teks-utama tabular-nums">
                                            {JamTitik(a.JamMasuk)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between py-2 text-isi">
                                        <dt className="text-teks-sekunder">Pulang</dt>
                                        <dd className="font-semibold text-teks-utama tabular-nums">
                                            {a.JamKeluar === null
                                                ? 'Belum'
                                                : `${JamTitik(a.JamKeluar)}${a.KeluarOtomatis ? ', ditutup otomatis' : ''}`}
                                        </dd>
                                    </div>
                                    {a.DurasiMenit !== null ? (
                                        <div className="flex justify-between py-2 text-isi">
                                            <dt className="text-teks-sekunder">Lama kerja</dt>
                                            <dd className="font-semibold text-teks-utama tabular-nums">
                                                {FormatMenitRingkas(a.DurasiMenit)}
                                            </dd>
                                        </div>
                                    ) : null}
                                </div>
                            ))}
                        </dl>
                    ) : null}

                    {hari.ShiftKosong.map((k) => (
                        <div
                            key={k.Uuid}
                            className="flex flex-wrap items-center gap-2 rounded-panel border border-dashed border-brand p-3"
                        >
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span className="text-isi font-semibold text-teks-utama">Shift kosong</span>
                                <span className="text-keterangan text-teks-sekunder tabular-nums">
                                    {[`${k.JamMulai}–${k.JamSelesai}`, k.NamaOutlet].filter(Boolean).join(' | ')}
                                </span>
                            </span>
                            {k.Status === 'Diajukan' ? (
                                <LabelStatus jenis="netral" teks={k.Label} />
                            ) : (
                                <Tombol
                                    varian="sekunder"
                                    memproses={mengirim}
                                    onClick={() => void Jalankan(`/shift-kosong/${k.Uuid}/ambil`, {})}
                                >
                                    Ambil shift
                                </Tombol>
                            )}
                        </div>
                    ))}

                    {bisaKoreksi && !koreksi ? (
                        <Tombol varian="sekunder" onClick={() => AturKoreksi(true)}>
                            Minta koreksi
                        </Tombol>
                    ) : null}
                    {bisaKoreksi && koreksi ? (
                        <FormMintaKoreksi
                            jenis={jenisKoreksi}
                            alamatDasar={alamatDasar}
                            alasanAwal={`Absen ${JudulHari(hari.Tanggal, HariIni)}: `}
                            pengantar="Catatan absen tanggal ini salah? Kirim permintaan ke manajer. Ia akan memeriksa lalu memperbaiki jamnya."
                            saatSelesai={() => AturKoreksi(false)}
                            saatBatal={() => AturKoreksi(false)}
                        />
                    ) : null}
                </section>
            ) : null}
        </>
    );
}
