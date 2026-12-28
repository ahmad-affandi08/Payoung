import { router } from '@inertiajs/react';
import { CheckCircle2Icon, MapPinIcon, ScanFaceIcon } from 'lucide-react';
import { useImperativeHandle, useRef, useState, type ReactNode, type Ref } from 'react';

import FormMintaKoreksi from '@/Komponen/Absensi/FormMintaKoreksi';
import GambarToko from '@/Komponen/Absensi/GambarToko';
import GeserAbsen from '@/Komponen/Absensi/GeserAbsen';
import InisialRekan, { TulisNamaRekan } from '@/Komponen/Absensi/InisialRekan';
import PemindaiWajah, { type HasilFoto } from '@/Komponen/Absensi/PemindaiWajah';
import PetaToko from '@/Komponen/Absensi/PetaToko';
import Tombol from '@/Komponen/Formulir/Tombol';
import { Spinner } from '@/Komponen/Ui/spinner';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { ALAMAT_ABSEN } from '@/Fitur/Absensi/Alamat';
import { FormatJam, SelisihDetik } from '@/Fitur/Absensi/FormatAbsensi';
import { kelasKartu } from '@/Fitur/Absensi/GayaAbsen';
import {
    AmbilInisial,
    FormatJamBerjalan,
    FormatMenitRingkas,
    HitungSisaShift,
    MenitWib,
    PilihShift,
    TentukanStatusShift,
    TulisSelisih,
    type StatusShift,
} from '@/Fitur/Absensi/LogikaHariIni';
import { cn } from '@/Komponen/Ui/utils';
import { AmbilLokasi, type Lokasi } from '@/Fitur/Absensi/Lokasi';
import type { TokoTerpilih } from '@/Fitur/Absensi/LogikaPeta';
import type { KeadaanPosisi } from '@/Fitur/Absensi/usePosisi';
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
    /** Kesiapan pemindai di bawah tombol absen masuk. */
    kesiapan?: ReactNode;
    namaKaryawan: string;
    /** D-459: toko di peta (null = titik lokasi belum diatur), posisi HP, nama shift, dan rekan satu shift. */
    toko: TokoTerpilih | null;
    keadaanPosisi: KeadaanPosisi;
    namaShift: string | null;
    rekan: string[];
    ref?: Ref<KendaliAbsen>;
};

/** Dipanggil tombol Absen di navigasi bawah. */
export type KendaliAbsen = { Mulai: () => void };

const kelasStatus: Record<StatusShift['Nada'], string> = {
    netral: 'bg-brand-gelap text-permukaan',
    sukses: 'bg-sukses-lembut text-sukses',
    peringatan: 'bg-peringatan-lembut text-peringatan',
};

const formatTanggalSingkat = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

/** Baris besar kartu shift (D-459): jam shift, atau pewaktu saat bekerja, dengan lencana status. */
function KepalaShift({
    atas,
    besar,
    status,
    diGambar,
    malam,
}: {
    atas: string;
    besar: string;
    status: StatusShift | null;
    /** Ditulis di atas gambar toko (tanpa peta): lencana di bawah jam supaya tidak menutupi gambarnya. */
    diGambar: boolean;
    malam: boolean;
}) {
    return (
        <div className={cn('flex gap-1.5', diGambar ? 'flex-col items-start' : 'items-end justify-between')}>
            <div className={cn('flex min-w-0 flex-col', diGambar && malam ? 'text-permukaan' : 'text-teks-utama')}>
                <span className="text-label">{atas}</span>
                <span className="text-tampilan font-bold tabular-nums">{besar}</span>
            </div>
            {status ? (
                <span
                    className={cn(
                        'shrink-0 rounded-lg px-2.5 py-1 text-keterangan font-semibold',
                        kelasStatus[status.Nada],
                    )}
                >
                    {status.Teks}
                </span>
            ) : null}
        </div>
    );
}

/** Garis jalan shift (D-459): jam masuk, sisa waktu, dan jam pulang, dengan penanda di posisi sekarang. */
function GarisShift({
    shift,
    masukPada,
    menitMasuk,
    detik,
    inisial,
}: {
    shift: ShiftAbsenSaya | null;
    masukPada: string;
    menitMasuk: number;
    detik: number;
    inisial: string;
}) {
    const sisa = shift ? HitungSisaShift(shift, menitMasuk, detik) : null;
    const persen = `${String((sisa?.Progres ?? 0) * 100)}%`;

    return (
        <div className="flex flex-col gap-3">
            {sisa ? (
                <div aria-hidden="true" className="relative mx-3.5 my-2 h-3 rounded-full bg-brand-lembut">
                    <span
                        className="absolute inset-y-0 -left-3.5 rounded-full bg-brand"
                        style={{ width: `calc(${persen} + 14px)` }}
                    />
                    <span
                        className="absolute top-1/2 grid size-8 -translate-1/2 place-items-center rounded-full border-[3px] border-permukaan bg-aksen text-keterangan font-semibold text-brand-gelap"
                        style={{ left: persen }}
                    >
                        {inisial}
                    </span>
                </div>
            ) : null}
            <p className="flex justify-between gap-2 text-label text-teks-utama tabular-nums">
                <span>
                    <strong>{FormatJam(masukPada)}</strong> masuk
                </span>
                {shift && sisa ? (
                    <>
                        <span className="text-teks-sekunder">
                            {sisa.SisaMenit > 0 ? `${TulisSelisih(sisa.SisaMenit)} lagi` : 'Sudah waktunya pulang'}
                        </span>
                        <span>
                            pulang <strong>{shift.JamSelesai}</strong>
                        </span>
                    </>
                ) : null}
            </p>
        </div>
    );
}

/**
 * Inti halaman Absen (D-180, D-370, D-459): kartu berpeta toko (atau gambar gerai bila titik lokasinya belum diatur),
 * jam shift dengan status tepat waktu/terlambat, tombol apricot untuk absen masuk, garis jalan shift + tombol geser untuk
 * absen pulang (supaya tidak tertekan tidak sengaja), atau penutup dengan shift berikutnya. Tiap absen:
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
    namaKaryawan,
    toko,
    keadaanPosisi,
    namaShift,
    rekan,
    ref,
}: PropsPanelAbsen) {
    const [pindai, AturPindai] = useState(false);
    const [langkah, AturLangkah] = useState<string | null>(null);
    const [galat, AturGalat] = useState<string | null>(null);
    const [berhasil, AturBerhasil] = useState<string | null>(null);
    const [mintaKoreksi, AturMintaKoreksi] = useState(false);
    const [koreksiTerkirim, AturKoreksiTerkirim] = useState(false);
    const kartu = useRef<HTMLElement>(null);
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
            router.reload({
                only: [
                    'AbsensiTerbuka',
                    'PulangSusulan',
                    'Riwayat',
                    'MingguIni',
                    'ShiftHariIni',
                    'LokasiToko',
                    'KalenderJadwal',
                ],
            });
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
    const berikutnya = shiftBerikutnya
        ? `${formatTanggalSingkat.format(new Date(`${shiftBerikutnya.Tanggal}T00:00:00Z`))}: ${shiftBerikutnya.JamMulai}–${shiftBerikutnya.JamSelesai}`
        : null;

    const malam = MenitWib(sekarang) >= 18 * 60 || MenitWib(sekarang) < 5 * 60;
    const detikBekerja = AbsensiTerbuka ? SelisihDetik(AbsensiTerbuka.MasukPada, sekarang) : 0;
    const namaOutlet = shift?.NamaOutlet ?? AbsensiTerbuka?.NamaOutlet ?? null;
    const judulShift = namaShift ? (/shift/i.test(namaShift) ? namaShift : `Shift ${namaShift}`) : 'Shift hari ini';
    const [atas, besar] = AbsensiTerbuka
        ? ['Sudah bekerja', FormatJamBerjalan(detikBekerja)]
        : susulan
          ? ['Absen ditutup otomatis', FormatJam(susulan.KeluarPada)]
          : selesai
            ? ['Kerja hari ini selesai', `${FormatMenitRingkas(menitHariIni)} hari ini`]
            : [judulShift, shift ? `${shift.JamMulai}–${shift.JamSelesai}` : 'Tanpa jadwal'];
    const kepala = (
        <KepalaShift
            atas={atas ?? ''}
            besar={besar ?? ''}
            status={susulan ? null : status}
            diGambar={toko === null}
            malam={malam}
        />
    );

    // Tombol Absen di navigasi bawah: langsung memindai untuk absen masuk. Absen pulang tetap digeser (D-337).
    useImperativeHandle(ref, () => ({
        Mulai: () => {
            if (daring && !sibuk && !pindai && !keluar && !selesai) {
                Mulai();
            } else {
                kartu.current?.scrollIntoView?.({ block: 'center' });
            }
        },
    }));

    return (
        <section
            ref={kartu}
            className={cn('overflow-hidden text-teks-utama', kelasKartu)}
            aria-live="polite"
            aria-label="Absensi"
        >
            {toko ? (
                <PetaToko pilihan={toko} keadaan={keadaanPosisi} namaKaryawan={namaKaryawan} />
            ) : (
                <div className="relative h-36">
                    <GambarToko malam={malam} siang={AbsensiTerbuka !== null} />
                    <div className="absolute inset-0 p-4">{kepala}</div>
                </div>
            )}
            <div className="flex flex-col gap-4 p-4">
                {toko ? kepala : null}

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
                        {...(toko?.DiToko ? { keterangan: `Anda berada di ${toko.Toko.Nama}` } : {})}
                        saatSelesai={(hasil) => void Kirim(hasil)}
                        saatBatal={() => AturPindai(false)}
                        saatGalat={(pesan) => {
                            AturPindai(false);
                            AturGalat(pesan);
                        }}
                    />
                ) : null}

                {AbsensiTerbuka && menitMasuk !== null ? (
                    <GarisShift
                        shift={shift}
                        masukPada={AbsensiTerbuka.MasukPada}
                        menitMasuk={menitMasuk}
                        detik={detikBekerja}
                        inisial={AmbilInisial(namaKaryawan)}
                    />
                ) : susulan ? (
                    <p className="text-isi text-teks-sekunder">
                        Absen Anda ditutup otomatis pukul {FormatJam(susulan.KeluarPada)}. Masih bekerja? Absen pulang
                        sekarang, bisa sampai pukul {FormatJam(susulan.SampaiPada)}.
                    </p>
                ) : selesai && berikutnya ? (
                    <p className="text-isi text-teks-sekunder tabular-nums">Berikutnya {berikutnya}</p>
                ) : null}

                {rekan.length > 0 && !selesai ? (
                    <p className="flex items-center gap-2.5 text-label text-teks-sekunder">
                        <InisialRekan nama={rekan} />
                        Bersama {TulisNamaRekan(rekan)}
                    </p>
                ) : null}
                {toko === null && namaOutlet ? (
                    <p className="flex items-center gap-1.5 text-label text-teks-sekunder">
                        <MapPinIcon aria-hidden="true" className="size-4 shrink-0 text-brand" />
                        {namaOutlet}
                    </p>
                ) : null}

                {keluar ? (
                    pindai ? null : (
                        <GeserAbsen
                            nama="Absen pulang"
                            petunjuk="Geser untuk pulang"
                            disabled={!daring}
                            sibuk={sibuk}
                            langkah={langkah}
                            saatSelesai={Mulai}
                        />
                    )
                ) : (
                    <div className="flex flex-col gap-2">
                        <button
                            type="button"
                            disabled={!daring || sibuk}
                            aria-busy={sibuk || undefined}
                            onClick={Mulai}
                            className={cn(
                                'flex h-14 items-center justify-center gap-2.5 rounded-2xl text-subjudul font-semibold text-brand-gelap transition-transform duration-150 select-none focus-visible:ring-4 focus-visible:ring-aksen/50 focus-visible:outline-none enabled:active:scale-[0.98] disabled:opacity-60',
                                selesai ? 'bg-permukaan-redup' : 'bg-aksen',
                            )}
                        >
                            {sibuk ? (
                                <Spinner
                                    role={undefined}
                                    aria-label={undefined}
                                    aria-hidden="true"
                                    className="size-6"
                                />
                            ) : (
                                <ScanFaceIcon aria-hidden="true" className="size-6" />
                            )}
                            {langkah ?? (selesai ? 'Absen masuk lagi' : 'Absen masuk')}
                        </button>
                        {kesiapan}
                    </div>
                )}
            </div>
        </section>
    );
}
