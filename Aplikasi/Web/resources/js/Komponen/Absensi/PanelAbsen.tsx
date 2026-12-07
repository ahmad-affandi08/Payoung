import { router } from '@inertiajs/react';
import { CalendarClockIcon, CheckCircle2Icon, CheckIcon, LogInIcon, MoonIcon, SunIcon } from 'lucide-react';
import { useRef, useState, type ReactNode } from 'react';

import FormMintaKoreksi from '@/Komponen/Absensi/FormMintaKoreksi';
import GeserAbsen from '@/Komponen/Absensi/GeserAbsen';
import PemindaiWajah, { type HasilFoto } from '@/Komponen/Absensi/PemindaiWajah';
import Tombol from '@/Komponen/Formulir/Tombol';
import { Spinner } from '@/Komponen/Ui/spinner';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { ALAMAT_ABSEN } from '@/Fitur/Absensi/Alamat';
import { FormatJam, SelisihDetik } from '@/Fitur/Absensi/FormatAbsensi';
import {
    DurasiShiftMenit,
    FormatMenitRingkas,
    HitungProgres,
    MenitWib,
    PilihShift,
    TentukanStatusShift,
    type StatusShift,
} from '@/Fitur/Absensi/LogikaHariIni';
import { cn } from '@/Komponen/Ui/utils';
import { AmbilLokasi, type Lokasi } from '@/Fitur/Absensi/Lokasi';
import { FormatDurasi } from '@/Pustaka/FormatWaktu';
import { KirimJson } from '@/Pustaka/PermintaanJson';
import { BuatUlid } from '@/Pustaka/Ulid';
import type { PropsAbsenSaya, ShiftAbsenSaya } from '@/Tipe/Karyawan';

type PropsPanelAbsen = Pick<PropsAbsenSaya, 'AbsensiTerbuka' | 'PulangSusulan' | 'AlamatModelWajah' | 'SimpanFoto'> & {
    /** Tautan pribadi (D-198) memakai alamatnya sendiri; bawaannya halaman berlogin. */
    alamatDasar?: string;
    daring: boolean;
    sekarang: Date;
    /** D-370: shift terbit hari ini, shift berikutnya, dan apakah kerja hari ini sudah selesai. */
    shiftHariIni?: ShiftAbsenSaya[];
    shiftBerikutnya?: (ShiftAbsenSaya & { Tanggal: string }) | null;
    selesaiHariIni?: boolean;
    menitHariIni?: number;
    /** Chip kesiapan perangkat di bawah tombol absen masuk. */
    kesiapan?: ReactNode;
};

const kelasStatus: Record<StatusShift['Nada'], string> = {
    netral: 'bg-brand-lembut text-teks-utama',
    sukses: 'bg-sukses-lembut text-sukses',
    peringatan: 'bg-peringatan-lembut text-peringatan',
};

const formatTanggalSingkat = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

/** Kartu shift hari ini (D-370): jam shift, outlet, dan lencana status. */
function KartuShift({
    shift,
    status,
    keterangan,
}: {
    shift: ShiftAbsenSaya | null;
    status: StatusShift | null;
    keterangan: string;
}) {
    const malam = shift !== null && Number(shift.JamMulai.slice(0, 2)) >= 17;
    const Ikon = shift === null ? CalendarClockIcon : malam ? MoonIcon : SunIcon;

    return (
        <div className="flex items-center gap-3">
            <span className="grid size-11 shrink-0 place-items-center rounded-panel bg-brand-lembut text-brand">
                <Ikon aria-hidden="true" className="size-5" />
            </span>
            <div className="flex min-w-0 flex-1 flex-col">
                <span className="text-keterangan text-teks-sekunder">Shift hari ini</span>
                <span className="text-subjudul font-semibold text-teks-utama tabular-nums">
                    {shift ? `${shift.JamMulai}–${shift.JamSelesai}` : 'Tanpa jadwal'}
                </span>
                <span className="truncate text-keterangan text-teks-sekunder">{keterangan}</span>
            </div>
            {status ? (
                <span
                    className={cn(
                        'shrink-0 rounded-full px-2.5 py-1 text-keterangan font-semibold',
                        kelasStatus[status.Nada],
                    )}
                >
                    {status.Teks}
                </span>
            ) : null}
        </div>
    );
}

/** Cincin progres jam kerja dengan pewaktu berjalan di tengahnya (D-370). */
function CincinBekerja({ detik, durasiMenit }: { detik: number; durasiMenit: number | null }) {
    const keliling = 2 * Math.PI * 86;
    const progres = durasiMenit === null ? 0 : HitungProgres(detik, durasiMenit);
    const sisa = durasiMenit === null ? null : Math.max(0, durasiMenit - Math.floor(detik / 60));

    return (
        <div className="relative mx-auto size-52">
            <svg viewBox="0 0 200 200" className="size-full -rotate-90" aria-hidden="true">
                <circle cx="100" cy="100" r="86" fill="none" strokeWidth="14" className="stroke-brand-lembut" />
                <circle
                    cx="100"
                    cy="100"
                    r="86"
                    fill="none"
                    strokeWidth="14"
                    strokeLinecap="round"
                    strokeDasharray={`${keliling * progres} ${keliling}`}
                    className="stroke-brand transition-[stroke-dasharray] duration-1000"
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center gap-0.5 text-center">
                <span className="text-keterangan text-teks-sekunder">Sedang bekerja</span>
                <span className="px-6 text-tampilan font-semibold text-teks-utama tabular-nums">
                    {FormatDurasi(detik)}
                </span>
                {durasiMenit !== null && sisa !== null ? (
                    <span className="text-keterangan text-teks-sekunder tabular-nums">
                        dari {FormatMenitRingkas(durasiMenit)} | sisa {FormatMenitRingkas(sisa)}
                    </span>
                ) : null}
            </div>
        </div>
    );
}

/**
 * Inti halaman Absen (D-180, D-370): kartu shift hari ini dengan status tepat waktu/terlambat, lalu tombol apricot bulat
 * untuk absen masuk, cincin progres jam kerja + tombol geser untuk absen pulang (supaya tidak tertekan tidak sengaja),
 * atau penutup "Kerja hari ini selesai" dengan shift berikutnya. Tiap absen:
 * lokasi GPS dicari bersamaan dengan pindai wajah. Server menolak bila wajah tidak cocok, sedangkan lokasi yang janggal
 * tetap tercatat dan ditandai "perlu dicek". Bila terus gagal, karyawan bisa meminta koreksi ke manajer.
 */
export default function PanelAbsen({
    AbsensiTerbuka,
    PulangSusulan = null,
    AlamatModelWajah,
    SimpanFoto,
    alamatDasar = ALAMAT_ABSEN,
    daring,
    sekarang,
    shiftHariIni = [],
    shiftBerikutnya = null,
    selesaiHariIni = false,
    menitHariIni = 0,
    kesiapan = null,
}: PropsPanelAbsen) {
    const [pindai, AturPindai] = useState(false);
    const [langkah, AturLangkah] = useState<string | null>(null);
    const [galat, AturGalat] = useState<string | null>(null);
    const [berhasil, AturBerhasil] = useState<string | null>(null);
    const [mintaKoreksi, AturMintaKoreksi] = useState(false);
    const [koreksiTerkirim, AturKoreksiTerkirim] = useState(false);
    const lokasi = useRef<Promise<Lokasi> | null>(null);
    // Satu Uuid per absen masuk, dipakai ulang saat mencoba lagi (koneksi putus setelah server mencatat tidak
    // menghasilkan galat "sudah absen"), dan baru diganti setelah berhasil.
    const uuidMasuk = useRef<string | null>(null);
    // D-349: absen yang baru ditutup otomatis dan masih dalam jendela susulan: karyawan yang masih bekerja bisa absen pulang.
    const susulan = AbsensiTerbuka === null ? PulangSusulan : null;
    const uuidKeluar = AbsensiTerbuka?.Uuid ?? susulan?.Uuid ?? null;
    const keluar = uuidKeluar !== null;

    const Mulai = () => {
        AturGalat(null);
        AturBerhasil(null);
        AturKoreksiTerkirim(false);
        // Lokasi dicari bersamaan dengan pindai wajah supaya karyawan tidak menunggu dua kali.
        lokasi.current = AmbilLokasi();
        lokasi.current.catch(() => undefined);
        AturPindai(true);
    };

    const Kirim = async ([foto]: HasilFoto[]) => {
        AturPindai(false);

        if (!foto || !lokasi.current) {
            return;
        }

        try {
            AturLangkah('Mencari lokasi…');
            const posisi = await lokasi.current;
            AturLangkah('Mengirim absen…');
            const jawaban = await KirimJson<{ PerluDicek?: boolean }>(`${alamatDasar}/${keluar ? 'keluar' : 'masuk'}`, {
                Uuid: uuidKeluar ?? (uuidMasuk.current ??= BuatUlid()),
                ...posisi,
                SidikWajah: foto.Sidik,
                // Skor keaslian untuk catatan dan kalibrasi (D-347); server yang memutuskan ambangnya.
                // Skor yang tidak diberikan model dikirim 0: dulu itu juga dianggap tidak lolos di HP.
                ...(foto.Skor === undefined ? {} : { SkorAsli: foto.Skor.Asli ?? 0, SkorHidup: foto.Skor.Hidup ?? 0 }),
                // Foto hanya bila aturan menyimpannya; wajah tetap dicocokkan lewat sidik.
                ...(SimpanFoto ? { Swafoto: foto.Swafoto } : {}),
            });
            uuidMasuk.current = null;
            AturMintaKoreksi(false);
            AturBerhasil(
                `${keluar ? 'Absen pulang tercatat. Terima kasih!' : 'Absen masuk tercatat. Selamat bekerja!'}${
                    jawaban?.PerluDicek ? ' Absen Anda ditandai untuk diperiksa pengelola.' : ''
                }`,
            );
            router.reload({ only: ['AbsensiTerbuka', 'PulangSusulan', 'Riwayat', 'MingguIni', 'ShiftHariIni'] });
        } catch (kesalahan) {
            AturGalat(kesalahan instanceof Error ? kesalahan.message : 'Absen gagal. Coba lagi.');
        } finally {
            AturLangkah(null);
        }
    };

    const CekKecocokan = async (sidik: number[]): Promise<boolean> =>
        (await KirimJson<{ Cocok: boolean }>(`${alamatDasar}/cek-wajah`, { SidikWajah: sidik })).Cocok;

    const sibuk = langkah !== null;
    const menitSekarang = MenitWib(sekarang);
    const menitMasuk = AbsensiTerbuka ? MenitWib(new Date(AbsensiTerbuka.MasukPada)) : null;
    const shift = PilihShift(shiftHariIni, menitMasuk ?? menitSekarang);
    const selesai = selesaiHariIni && !keluar && !berhasil;
    const status = shift ? TentukanStatusShift(shift, menitSekarang, menitMasuk, selesai) : null;
    const keteranganShift = [
        shift?.NamaOutlet ?? AbsensiTerbuka?.NamaOutlet ?? null,
        AbsensiTerbuka
            ? `masuk ${FormatJam(AbsensiTerbuka.MasukPada)}`
            : shift
              ? FormatMenitRingkas(DurasiShiftMenit(shift))
              : 'Absen tetap bisa dicatat',
    ]
        .filter(Boolean)
        .join(' | ');
    const berikutnya = shiftBerikutnya
        ? `${formatTanggalSingkat.format(new Date(`${shiftBerikutnya.Tanggal}T00:00:00Z`))}: ${shiftBerikutnya.JamMulai}–${shiftBerikutnya.JamSelesai}`
        : null;

    return (
        <section
            className="flex flex-col gap-4 rounded-panel border border-garis bg-permukaan p-4 text-teks-utama"
            aria-live="polite"
            aria-label="Absensi"
        >
            <KartuShift shift={shift} status={status} keterangan={keteranganShift} />

            {berhasil ? (
                <div
                    className="flex animate-in items-center gap-3 rounded-panel bg-sukses-lembut p-3 text-sukses duration-300 zoom-in-95 fade-in"
                    role="status"
                >
                    <CheckCircle2Icon aria-hidden="true" className="size-6 shrink-0" />
                    <p className="text-isi font-semibold">{berhasil}</p>
                </div>
            ) : null}
            {galat || koreksiTerkirim || mintaKoreksi ? (
                <div className="flex flex-col gap-3">
                    {galat ? <Pemberitahuan jenis="bahaya">{galat}</Pemberitahuan> : null}
                    {koreksiTerkirim ? (
                        <Pemberitahuan jenis="sukses">
                            Permintaan terkirim ke manajer. Jam absen Anda akan dicatat setelah diperiksa.
                        </Pemberitahuan>
                    ) : null}
                    {galat && !mintaKoreksi && !koreksiTerkirim ? (
                        <Tombol varian="sekunder" onClick={() => AturMintaKoreksi(true)}>
                            Minta koreksi ke manajer
                        </Tombol>
                    ) : null}
                    {mintaKoreksi ? (
                        <FormMintaKoreksi
                            jenis={keluar ? 'Keluar' : 'Masuk'}
                            saatSelesai={() => {
                                AturMintaKoreksi(false);
                                AturGalat(null);
                                AturKoreksiTerkirim(true);
                            }}
                            saatBatal={() => AturMintaKoreksi(false)}
                            alamatDasar={alamatDasar}
                        />
                    ) : null}
                </div>
            ) : null}

            {pindai ? (
                <PemindaiWajah
                    alamatModel={AlamatModelWajah}
                    mode="absen"
                    judul={keluar ? 'Absen pulang' : 'Absen masuk'}
                    cekKecocokan={CekKecocokan}
                    jumlah={1}
                    saatSelesai={(hasil) => void Kirim(hasil)}
                    saatBatal={() => AturPindai(false)}
                    saatGalat={(pesan) => {
                        AturPindai(false);
                        AturGalat(pesan);
                    }}
                />
            ) : null}

            {AbsensiTerbuka ? (
                <CincinBekerja
                    detik={SelisihDetik(AbsensiTerbuka.MasukPada, sekarang)}
                    durasiMenit={shift ? DurasiShiftMenit(shift) : null}
                />
            ) : susulan ? (
                <div className="flex flex-col items-center gap-2 text-center">
                    <span className="inline-flex items-center rounded-full bg-peringatan-lembut px-3 py-1 text-keterangan font-semibold text-peringatan">
                        Absen ditutup otomatis
                    </span>
                    <p className="text-isi text-teks-sekunder">
                        Absen Anda ditutup otomatis pukul {FormatJam(susulan.KeluarPada)}. Masih bekerja? Absen pulang
                        sekarang, bisa sampai pukul {FormatJam(susulan.SampaiPada)}.
                    </p>
                </div>
            ) : selesai ? (
                <div className="flex flex-col items-center gap-2 py-2 text-center">
                    <span className="grid size-20 place-items-center rounded-full bg-sukses-lembut text-sukses">
                        <CheckIcon aria-hidden="true" className="size-10" />
                    </span>
                    <p className="text-subjudul font-semibold">Kerja hari ini selesai</p>
                    <p className="text-keterangan text-teks-sekunder tabular-nums">
                        {FormatMenitRingkas(menitHariIni)} hari ini
                    </p>
                    {berikutnya ? (
                        <span className="rounded-full bg-permukaan-redup px-3 py-1 text-keterangan font-semibold text-teks-utama">
                            Berikutnya {berikutnya}
                        </span>
                    ) : null}
                    <button
                        type="button"
                        onClick={Mulai}
                        disabled={!daring || sibuk}
                        className="mt-1 inline-flex min-h-11 items-center px-3 text-label font-semibold text-brand underline-offset-4 hover:underline disabled:opacity-60"
                    >
                        Absen masuk lagi
                    </button>
                </div>
            ) : (
                <div className="flex flex-col items-center gap-3 pt-1">
                    <div className="relative grid size-44 place-items-center">
                        <span
                            aria-hidden="true"
                            className="absolute inset-0 rounded-full bg-aksen/20 motion-safe:animate-pulse"
                        />
                        <button
                            type="button"
                            disabled={!daring || sibuk}
                            aria-busy={sibuk || undefined}
                            onClick={Mulai}
                            className="relative flex size-36 flex-col items-center justify-center gap-1.5 rounded-full bg-aksen text-brand-gelap transition-transform duration-150 select-none focus-visible:ring-4 focus-visible:ring-aksen/50 focus-visible:outline-none enabled:active:scale-95 disabled:opacity-60"
                        >
                            {sibuk ? (
                                <Spinner
                                    role={undefined}
                                    aria-label={undefined}
                                    aria-hidden="true"
                                    className="size-8"
                                />
                            ) : (
                                <LogInIcon aria-hidden="true" className="size-8" />
                            )}
                            <span className="px-3 text-center text-isi font-semibold">{langkah ?? 'Absen masuk'}</span>
                        </button>
                    </div>
                    <p className="text-center text-keterangan text-teks-sekunder">
                        Ketuk, lalu hadapkan wajah ke kamera.
                    </p>
                    {kesiapan}
                </div>
            )}

            {keluar && !pindai ? (
                <>
                    <GeserAbsen
                        nama="Absen pulang"
                        petunjuk="Geser untuk absen pulang"
                        disabled={!daring}
                        sibuk={sibuk}
                        langkah={langkah}
                        saatSelesai={Mulai}
                    />
                    <p className="text-center text-keterangan text-teks-sekunder">
                        Setelah digeser, hadapkan wajah ke kamera.
                    </p>
                </>
            ) : null}
        </section>
    );
}
