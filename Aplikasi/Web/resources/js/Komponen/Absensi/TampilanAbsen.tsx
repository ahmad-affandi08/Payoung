import { Head } from '@inertiajs/react';
import {
    CalendarDaysIcon,
    ClockIcon,
    HistoryIcon,
    HouseIcon,
    ScanFaceIcon,
    UserRoundIcon,
    WifiOffIcon,
    type LucideIcon,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { flushSync } from 'react-dom';

import DeretHari from '@/Komponen/Absensi/DeretHari';
import GarisWaktuRiwayat from '@/Komponen/Absensi/GarisWaktuRiwayat';
import KalenderJadwalSaya from '@/Komponen/Absensi/KalenderJadwalSaya';
import KartuMingguIni from '@/Komponen/Absensi/KartuMingguIni';
import KepalaAbsen from '@/Komponen/Absensi/KepalaAbsen';
import KepalaRiwayat from '@/Komponen/Absensi/KepalaRiwayat';
import LembarAbsen, { type IsiLembarAbsen } from '@/Komponen/Absensi/LembarAbsen';
import MenuAbsen, { type ButirMenuAbsen } from '@/Komponen/Absensi/MenuAbsen';
import PanelAbsen, { type KendaliAbsen } from '@/Komponen/Absensi/PanelAbsen';
import PanelDaftarWajah from '@/Komponen/Absensi/PanelDaftarWajah';
import PanelJadwalSaya, { type FokusJadwal } from '@/Komponen/Absensi/PanelJadwalSaya';
import PanelKesiapanAbsen from '@/Komponen/Absensi/PanelKesiapanAbsen';
import PilihSegmen from '@/Komponen/Absensi/PilihSegmen';
import ShiftKosongBeranda from '@/Komponen/Absensi/ShiftKosongBeranda';
import TabAkun, { AksiAkun } from '@/Komponen/Absensi/TabAkun';
import { cn } from '@/Komponen/Ui/utils';
import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { formatHariTanggal, SalamWaktu } from '@/Fitur/Absensi/FormatAbsensi';
import { kelasKartu, kelasTombolAbsen } from '@/Fitur/Absensi/GayaAbsen';
import { AdaShiftNanti, AmbilInisial, MenitWib, PilihShift, TanggalWib } from '@/Fitur/Absensi/LogikaHariIni';
import { SusunRiwayatBulan } from '@/Fitur/Absensi/LogikaKalender';
import { PilihToko } from '@/Fitur/Absensi/LogikaPeta';
import { useSekarang, useStatusDaring } from '@/Fitur/Absensi/useKondisiPerangkat';
import { useMesinWajah } from '@/Fitur/Absensi/useMesinWajah';
import { JalurHalamanAbsen, usePasangPwa } from '@/Fitur/Absensi/usePasangPwa';
import { usePosisi } from '@/Fitur/Absensi/usePosisi';
import type { PropsAbsenSaya } from '@/Tipe/Karyawan';

type Tab = 'beranda' | 'jadwal' | 'riwayat' | 'akun';
/** Tampilan tab Jadwal. `bukaTukar` dan `fokus` = bagian yang langsung dibuka. */
type BukaanJadwal = { Tampil: 'daftar' | 'bulan'; BukaTukar: string | null; Fokus: FokusJadwal | null };

const daftarBiasa: BukaanJadwal = { Tampil: 'daftar', BukaTukar: null, Fokus: null };

/**
 * Tampilan halaman Absen (F-18 bagian 4, D-37, D-180, D-198), dipakai halaman berlogin `/kelola/absen` dan tautan
 * pribadi `/{slug}/absen/{token}`: karyawan masuk dengan akunnya atau membuka tautannya, mendaftarkan wajah sekali, lalu
 * absen masuk/pulang. Wajah didaftarkan sekali (persetujuan UU PDP, langsung aktif); tiap absen: lokasi GPS + pindai
 * wajah, server mengambil keputusan akhir. Bisa dipasang ke layar utama HP sebagai PWA (D-211).
 *
 * Tampilan (D-459): kepala warna merek bermotif payung di tiap tab. Beranda = kartu absen berpeta toko, menu bergambar,
 * shift kosong, minggu ini. Jadwal = daftar dua minggu atau kalender sebulan. Riwayat = jam kerja sebulan dan foto absen.
 * Akun = slip gaji dan permintaan ke manajer. Navigasi bawah dengan tombol Absen bulat di tengah. Sebelum wajah
 * terdaftar: sambutan tiga langkah dengan tombol menempel di bawah.
 */
export default function TampilanAbsen(props: PropsAbsenSaya) {
    const { NamaToko, NamaKaryawan, AlamatDasar, Berlogin, Wajah, Riwayat, JadwalSaya, KalenderJadwal } = props;
    const daring = useStatusDaring();
    const sekarang = useSekarang();
    const [tab, AturTab] = useState<Tab>('beranda');
    const [jadwal, AturJadwal] = useState<BukaanJadwal>(daftarBiasa);
    const [lembar, AturLembar] = useState<IsiLembarAbsen | null>(null);
    const kendali = useRef<KendaliAbsen>(null);
    // Model wajah disiapkan di latar belakang begitu halaman terbuka, jadi pemindai langsung siap saat tombol diketuk.
    const mesin = useMesinWajah(props.AlamatModelWajah, daring && Wajah?.Status !== 'Menunggu');
    // PWA (D-211): bisa dipasang ke layar utama HP; manifest versi berlogin butuh cookie sesi.
    const pasang = usePasangPwa(AlamatDasar);
    const jalur = JalurHalamanAbsen(AlamatDasar);

    const disetujui = Wajah?.Status === 'Disetujui';
    const hariIni = props.HariIni ?? TanggalWib(sekarang);
    const shiftHariIni = props.ShiftHariIni ?? [];
    const hadirHariIni =
        props.MingguIni?.Hadir.includes(hariIni) ?? Riwayat.some((r) => TanggalWib(new Date(r.MasukPada)) === hariIni);
    const selesaiHariIni =
        hadirHariIni &&
        props.AbsensiTerbuka === null &&
        !props.PulangSusulan &&
        !AdaShiftNanti(shiftHariIni, MenitWib(sekarang));
    const menitHariIni = Riwayat.filter((r) => r.KeluarPada && TanggalWib(new Date(r.MasukPada)) === hariIni).reduce(
        (jumlah, r) =>
            jumlah +
            Math.max(0, Math.round((Date.parse(r.KeluarPada ?? r.MasukPada) - Date.parse(r.MasukPada)) / 60000)),
        0,
    );
    const lokasiToko = props.LokasiToko ?? [];
    const keadaanPosisi = usePosisi(disetujui && tab === 'beranda' && lokasiToko.length > 0);

    // Shift hari ini lengkap dengan rekan, diingat saat kalender dipindah ke bulan lain.
    const [hariKalender, AturHariKalender] = useState(() => KalenderJadwal?.Hari.find((h) => h.Tanggal === hariIni));
    const hariKalenderBaru = KalenderJadwal?.Hari.find((h) => h.Tanggal === hariIni);

    if (hariKalenderBaru && hariKalenderBaru !== hariKalender) {
        AturHariKalender(hariKalenderBaru);
    }

    const shiftRinci = hariKalender?.Tanggal === hariIni ? hariKalender.Shift : [];
    const shiftKini = PilihShift(
        shiftHariIni,
        MenitWib(props.AbsensiTerbuka ? new Date(props.AbsensiTerbuka.MasukPada) : sekarang),
    );
    const rinciKini = shiftRinci.find(
        (s) => s.JamMulai === shiftKini?.JamMulai && s.JamSelesai === shiftKini.JamSelesai,
    );
    const rincianShift = useMemo(
        () => new Map((KalenderJadwal?.Hari ?? []).flatMap((h) => h.Shift.map((s) => [s.Uuid, s] as const))),
        [KalenderJadwal],
    );
    const terlambat = useMemo(
        () =>
            new Map(
                (KalenderJadwal?.Hari ?? []).map(
                    (h) => [h.Tanggal, Math.max(0, ...h.Absen.map((a) => a.TerlambatMenit))] as const,
                ),
            ),
        [KalenderJadwal],
    );
    // Bulan ini: absen terakhir dari server (berfoto), lalu sisanya dari kalender. Bulan lain: dari kalender saja.
    const riwayatBulan = KalenderJadwal ? SusunRiwayatBulan(KalenderJadwal.Hari) : [];
    const tertua = Riwayat.at(-1);
    const daftarRiwayat =
        KalenderJadwal && !hariIni.startsWith(KalenderJadwal.Bulan)
            ? riwayatBulan
            : [
                  ...Riwayat,
                  ...(tertua
                      ? riwayatBulan.filter((r) => r.MasukPada.slice(0, 10) < TanggalWib(new Date(tertua.MasukPada)))
                      : []),
              ];

    const BukaTab = (tujuan: Tab) => {
        AturJadwal(daftarBiasa);
        AturTab(tujuan);
        window.scrollTo({ top: 0 });
    };
    const BukaJadwal = (Fokus: FokusJadwal) => {
        BukaTab('jadwal');
        AturJadwal({ ...daftarBiasa, Fokus });
    };
    // Tombol bulat di navigasi: dari tab mana pun langsung ke pemindai, tetap di dalam ketukan supaya kamera diizinkan.
    const MulaiAbsen = () => {
        flushSync(() => AturTab('beranda'));
        kendali.current?.Mulai();
    };

    const menu: ButirMenuAbsen[] = [
        ...(JadwalSaya
            ? [
                  { Ikon: 'jadwal' as const, Label: 'Jadwal saya', saatBuka: () => BukaTab('jadwal') },
                  { Ikon: 'tukar' as const, Label: 'Tukar shift', saatBuka: () => BukaJadwal('tukar') },
                  { Ikon: 'ambil' as const, Label: 'Ambil shift', saatBuka: () => BukaJadwal('ambil') },
              ]
            : []),
        { Ikon: 'gaji', Label: 'Slip gaji', saatBuka: () => BukaTab('akun') },
        { Ikon: 'koreksi', Label: 'Minta koreksi', saatBuka: () => AturLembar('koreksi') },
        ...(JadwalSaya
            ? [
                  { Ikon: 'libur' as const, Label: 'Tidak bisa kerja', saatBuka: () => BukaJadwal('libur') },
                  { Ikon: 'rekan' as const, Label: 'Rekan hari ini', saatBuka: () => AturLembar('rekan') },
              ]
            : []),
        ...(pasang.bisaPasang || pasang.petunjukIos
            ? [
                  {
                      Ikon: 'hp' as const,
                      Label: 'Pasang di HP',
                      saatBuka: () => (pasang.bisaPasang ? void pasang.Pasang() : BukaTab('akun')),
                  },
              ]
            : []),
    ];
    const TombolNavigasi = (kunci: Tab, label: string, Ikon: LucideIcon) => (
        <li>
            <button
                type="button"
                aria-current={tab === kunci ? 'page' : undefined}
                onClick={() => BukaTab(kunci)}
                className={cn(
                    'flex min-h-16 w-full flex-col items-center justify-center gap-1 text-keterangan focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none focus-visible:ring-inset',
                    tab === kunci ? 'font-semibold text-brand' : 'text-teks-sekunder',
                )}
            >
                <Ikon aria-hidden="true" className={cn('size-6', tab === kunci ? 'fill-brand/20' : '')} />
                {label}
            </button>
        </li>
    );
    const Profil = (besar: boolean) => (
        <span
            aria-hidden="true"
            className={cn(
                'grid shrink-0 place-items-center rounded-full bg-aksen font-semibold text-brand-gelap ring-4 ring-permukaan/20',
                besar ? 'size-16 text-judul' : 'size-12 text-subjudul',
            )}
        >
            {AmbilInisial(NamaKaryawan)}
        </span>
    );

    return (
        <div className="flex min-h-dvh flex-col bg-latar">
            <Head title={`Absen | ${NamaToko}`}>
                <link
                    rel="manifest"
                    href={`${jalur}/manifest`}
                    crossOrigin={Berlogin ? 'use-credentials' : undefined}
                />
                <meta name="apple-mobile-web-app-capable" content="yes" />
                <meta name="apple-mobile-web-app-title" content="Absen" />
            </Head>

            {!disetujui || tab === 'beranda' ? (
                <KepalaAbsen className="pb-32">
                    <div className="flex items-center gap-3">
                        {Profil(false)}
                        <div className="flex min-w-0 flex-1 flex-col">
                            <p className="truncate text-label text-brand-lembut-sorot">{SalamWaktu(sekarang)}</p>
                            <JudulHalaman skala="ringkas" className="truncate text-permukaan">
                                {NamaKaryawan}
                            </JudulHalaman>
                        </div>
                        <p className="shrink-0 text-right text-label text-brand-lembut-sorot">
                            {formatHariTanggal.format(sekarang)}
                        </p>
                    </div>
                    {!disetujui ? (
                        <p className="text-judul font-semibold">
                            {Wajah?.Status === 'Menunggu'
                                ? 'Wajah sedang diperiksa'
                                : 'Satu langkah lagi sebelum absen'}
                        </p>
                    ) : null}
                </KepalaAbsen>
            ) : tab === 'jadwal' ? (
                <KepalaAbsen>
                    <div className="flex items-center justify-between gap-4">
                        <JudulHalaman className="text-permukaan">Jadwal</JudulHalaman>
                        {KalenderJadwal ? (
                            <PilihSegmen
                                label="Tampilan jadwal"
                                gelap
                                opsi={[
                                    { Nilai: 'daftar', Label: 'Daftar' },
                                    { Nilai: 'bulan', Label: 'Bulan' },
                                ]}
                                nilai={jadwal.Tampil}
                                saatPilih={(Tampil) => AturJadwal({ ...daftarBiasa, Tampil })}
                            />
                        ) : null}
                    </div>
                    {jadwal.Tampil === 'daftar' && JadwalSaya ? (
                        <DeretHari hariIni={hariIni} bershift={new Set(JadwalSaya.Shift.map((s) => s.Tanggal))} />
                    ) : null}
                </KepalaAbsen>
            ) : tab === 'riwayat' ? (
                <KepalaAbsen>
                    <KepalaRiwayat kalender={KalenderJadwal} />
                </KepalaAbsen>
            ) : (
                <KepalaAbsen className="pb-28">
                    <div className="flex items-center gap-4 pt-1">
                        {Profil(true)}
                        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <JudulHalaman className="truncate text-permukaan">{NamaKaryawan}</JudulHalaman>
                            <p className="truncate text-label text-brand-lembut-sorot">{NamaToko}</p>
                        </div>
                    </div>
                </KepalaAbsen>
            )}

            <main
                className={cn(
                    'relative mx-auto flex w-full max-w-md flex-1 flex-col gap-4 px-4 pb-32',
                    kelasTombolAbsen,
                    !disetujui ? '-mt-28' : tab === 'beranda' ? '-mt-28' : tab === 'akun' ? '-mt-22' : 'pt-4',
                )}
            >
                {!daring ? (
                    <div className={cn('p-1', kelasKartu)}>
                        <Pemberitahuan jenis="peringatan">
                            <span className="inline-flex items-center gap-2">
                                <WifiOffIcon aria-hidden="true" className="size-4 shrink-0" />
                                Tidak ada koneksi internet. Absen butuh internet karena lokasi dan wajah diperiksa
                                server.
                            </span>
                        </Pemberitahuan>
                    </div>
                ) : null}

                {Wajah?.Status === 'Menunggu' ? (
                    <section className={cn('flex flex-col items-center gap-3 p-6 text-center', kelasKartu)}>
                        <span className="grid size-14 place-items-center rounded-full bg-info-lembut text-info">
                            <ClockIcon aria-hidden="true" className="size-7" />
                        </span>
                        <p className="text-isi text-teks-utama">
                            Wajah Anda sudah terdaftar dan menunggu persetujuan pengelola. Setelah disetujui, buka lagi
                            halaman ini untuk absen.
                        </p>
                    </section>
                ) : !disetujui ? (
                    <PanelDaftarWajah
                        Wajah={props.Wajah}
                        AlamatModelWajah={props.AlamatModelWajah}
                        JumlahFotoDaftar={props.JumlahFotoDaftar}
                        alamatDasar={AlamatDasar}
                        daring={daring}
                    />
                ) : null}
                {!disetujui ? <AksiAkun Berlogin={Berlogin} BisaDashboard={props.BisaDashboard} /> : null}
                {!disetujui ? null : tab === 'beranda' ? (
                    <>
                        <PanelAbsen
                            ref={kendali}
                            AbsensiTerbuka={props.AbsensiTerbuka}
                            PulangSusulan={props.PulangSusulan ?? null}
                            AlamatModelWajah={props.AlamatModelWajah}
                            SimpanFoto={props.SimpanFoto}
                            alamatDasar={AlamatDasar}
                            daring={daring}
                            sekarang={sekarang}
                            shiftHariIni={shiftHariIni}
                            shiftBerikutnya={props.ShiftBerikutnya ?? null}
                            selesaiHariIni={selesaiHariIni}
                            menitHariIni={menitHariIni}
                            kesiapan={<PanelKesiapanAbsen daring={daring} mesin={mesin} />}
                            namaKaryawan={NamaKaryawan}
                            toko={PilihToko(lokasiToko, keadaanPosisi.posisi)}
                            keadaanPosisi={keadaanPosisi}
                            namaShift={rinciKini?.Nama ?? null}
                            rekan={rinciKini?.Rekan ?? []}
                        />
                        {Riwayat.length === 0 && props.AbsensiTerbuka === null ? (
                            <p
                                className="rounded-2xl bg-sukses-lembut px-4 py-3 text-label font-semibold text-sukses"
                                role="status"
                            >
                                Wajah terdaftar. Mulai sekarang cukup ketuk Absen masuk lalu hadapkan wajah ke kamera.
                            </p>
                        ) : null}
                        <MenuAbsen butir={menu} />
                        {JadwalSaya ? (
                            <ShiftKosongBeranda daftar={JadwalSaya.ShiftTerbuka} saatBuka={() => BukaJadwal('ambil')} />
                        ) : null}
                        {props.MingguIni ? <KartuMingguIni minggu={props.MingguIni} hariIni={hariIni} /> : null}
                    </>
                ) : tab === 'jadwal' && JadwalSaya ? (
                    jadwal.Tampil === 'bulan' && KalenderJadwal ? (
                        <KalenderJadwalSaya
                            key={KalenderJadwal.Bulan}
                            kalender={KalenderJadwal}
                            alamatDasar={AlamatDasar}
                            uuidBisaTukar={JadwalSaya.Shift.map((s) => s.Uuid)}
                            saatTukar={(BukaTukar) => AturJadwal({ ...daftarBiasa, BukaTukar })}
                            kepala={
                                JadwalSaya.Masuk.length > 0 ? (
                                    <button
                                        type="button"
                                        onClick={() => AturJadwal(daftarBiasa)}
                                        className="rounded-xl bg-peringatan-lembut px-3 py-2 text-left text-label font-semibold text-peringatan"
                                    >
                                        {JadwalSaya.Masuk.length} permintaan tukar shift menunggu jawaban Anda. Buka
                                        Daftar
                                    </button>
                                ) : null
                            }
                        />
                    ) : (
                        <PanelJadwalSaya
                            key={`${jadwal.BukaTukar ?? ''}${jadwal.Fokus ?? ''}`}
                            jadwal={JadwalSaya}
                            alamatDasar={AlamatDasar}
                            bukaTukar={jadwal.BukaTukar}
                            fokus={jadwal.Fokus}
                            hariIni={hariIni}
                            rincian={rincianShift}
                        />
                    )
                ) : tab === 'riwayat' ? (
                    daftarRiwayat.length > 0 ? (
                        <GarisWaktuRiwayat
                            riwayat={daftarRiwayat}
                            sekarang={sekarang}
                            alamatDasar={AlamatDasar}
                            terlambat={terlambat}
                        />
                    ) : (
                        <p className={cn('p-4 text-isi text-teks-sekunder', kelasKartu)}>
                            Belum ada absen. Riwayat muncul di sini.
                        </p>
                    )
                ) : (
                    <TabAkun
                        props={props}
                        pasang={pasang}
                        saatKoreksi={() => AturLembar('koreksi')}
                        saatJadwal={BukaJadwal}
                    />
                )}
            </main>

            {disetujui ? (
                <nav
                    className="fixed inset-x-0 bottom-0 z-10 bg-permukaan shadow-lg ring-1 ring-garis tepi-bawah-aman"
                    aria-label="Menu absen"
                >
                    <ul className={cn('mx-auto grid max-w-md', JadwalSaya ? 'grid-cols-5' : 'grid-cols-4')}>
                        {TombolNavigasi('beranda', 'Beranda', HouseIcon)}
                        {JadwalSaya ? TombolNavigasi('jadwal', 'Jadwal', CalendarDaysIcon) : null}
                        <li>
                            <button
                                type="button"
                                onClick={MulaiAbsen}
                                className="group flex min-h-16 w-full flex-col items-center justify-end pb-2 text-keterangan font-semibold text-brand-gelap focus-visible:outline-none"
                            >
                                <span className="absolute -top-7 grid size-16 place-items-center rounded-full bg-aksen shadow-md ring-[6px] ring-permukaan transition-transform duration-150 group-focus-visible:ring-brand group-active:scale-95">
                                    <ScanFaceIcon aria-hidden="true" className="size-8" />
                                </span>
                                Absen
                            </button>
                        </li>
                        {TombolNavigasi('riwayat', 'Riwayat', HistoryIcon)}
                        {TombolNavigasi('akun', 'Akun', UserRoundIcon)}
                    </ul>
                </nav>
            ) : null}

            <LembarAbsen isi={lembar} saatTutup={() => AturLembar(null)} alamatDasar={AlamatDasar} shift={shiftRinci} />
        </div>
    );
}
