import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarDaysIcon,
    ClockIcon,
    FingerprintIcon,
    HistoryIcon,
    MenuIcon,
    WifiIcon,
    WifiOffIcon,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';

import GarisWaktuRiwayat from '@/Komponen/Absensi/GarisWaktuRiwayat';
import KalenderJadwalSaya from '@/Komponen/Absensi/KalenderJadwalSaya';
import KartuMingguIni from '@/Komponen/Absensi/KartuMingguIni';
import DaftarSlipGaji from '@/Komponen/Absensi/DaftarSlipGaji';
import KartuPasangDiHp from '@/Komponen/Absensi/KartuPasangDiHp';
import PanelAbsen from '@/Komponen/Absensi/PanelAbsen';
import PanelDaftarWajah from '@/Komponen/Absensi/PanelDaftarWajah';
import PanelKesiapanAbsen from '@/Komponen/Absensi/PanelKesiapanAbsen';
import PanelJadwalSaya from '@/Komponen/Absensi/PanelJadwalSaya';
import Tombol from '@/Komponen/Formulir/Tombol';
import { cn } from '@/Komponen/Ui/utils';
import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { formatHariPanjang, formatJamDetik, SalamWaktu } from '@/Fitur/Absensi/FormatAbsensi';
import { AdaShiftNanti, AmbilInisial, MenitWib, TanggalWib } from '@/Fitur/Absensi/LogikaHariIni';
import { useSekarang, useStatusDaring } from '@/Fitur/Absensi/useKondisiPerangkat';
import { useMesinWajah } from '@/Fitur/Absensi/useMesinWajah';
import { JalurHalamanAbsen, usePasangPwa } from '@/Fitur/Absensi/usePasangPwa';
import type { PropsAbsenSaya } from '@/Tipe/Karyawan';

type Tab = 'absen' | 'jadwal' | 'riwayat' | 'lainnya';

/**
 * Tampilan halaman Absen (F-18 bagian 4, D-37, D-180, D-198), dipakai halaman berlogin `/kelola/absen` dan tautan
 * pribadi `/{slug}/absen/{token}`: karyawan masuk dengan akunnya atau membuka tautannya, mendaftarkan wajah sekali, lalu
 * absen masuk/pulang. Wajah didaftarkan sekali (persetujuan UU PDP, langsung aktif); tiap absen: lokasi GPS + pindai
 * wajah, server mengambil keputusan akhir. Bisa dipasang ke layar utama HP sebagai PWA (D-211).
 *
 * Tampilan (D-370, pola aplikasi absensi besar seperti Talenta, Jibble, Homebase): kepala gelap pendek berisi nama dan
 * jam, kartu putih menumpuk di atasnya (shift hari ini, tombol absen atau cincin progres jam kerja, minggu ini), dan
 * navigasi bawah Absen | Jadwal | Riwayat | Lainnya. Sebelum wajah terdaftar: sambutan tiga langkah dengan tombol
 * menempel di bawah.
 */
/**
 * Pilihan tampilan tab Jadwal (D-371): Bulan (kalender) atau Daftar. `menunggu` = permintaan tukar dari rekan yang
 * hanya bisa dijawab di Daftar, jadi diberi tahu di tampilan Bulan.
 */
function PilihTampilanJadwal({
    nilai,
    saatPilih,
    menunggu,
}: {
    nilai: 'bulan' | 'daftar';
    saatPilih: (n: 'bulan' | 'daftar') => void;
    menunggu: number;
}) {
    return (
        <div className="flex flex-col gap-2">
            <div
                role="group"
                aria-label="Tampilan jadwal"
                className="grid grid-cols-2 rounded-full bg-permukaan-redup p-1"
            >
                {(['bulan', 'daftar'] as const).map((n) => (
                    <button
                        key={n}
                        type="button"
                        aria-pressed={nilai === n}
                        onClick={() => saatPilih(n)}
                        className={cn(
                            'h-9 rounded-full text-label font-semibold pointer-coarse:h-11',
                            nilai === n ? 'bg-permukaan text-brand-gelap ring-1 ring-garis' : 'text-teks-sekunder',
                        )}
                    >
                        {n === 'bulan' ? 'Bulan' : 'Daftar'}
                    </button>
                ))}
            </div>
            {menunggu > 0 ? (
                <button
                    type="button"
                    onClick={() => saatPilih('daftar')}
                    className="rounded-panel bg-peringatan-lembut px-3 py-2 text-left text-label font-semibold text-peringatan"
                >
                    {menunggu} permintaan tukar shift menunggu jawaban Anda. Buka Daftar
                </button>
            ) : null}
        </div>
    );
}

export default function TampilanAbsen(props: PropsAbsenSaya) {
    const { NamaToko, NamaKaryawan, AlamatDasar, Berlogin, BisaDashboard, Wajah, Riwayat } = props;
    const daring = useStatusDaring();
    const sekarang = useSekarang();
    const [tab, AturTab] = useState<Tab>('absen');
    // D-371: tab Jadwal dibuka sebagai kalender bulan; Daftar = tampilan 14 hari (tukar shift, waktu tidak bisa).
    const [tampilJadwal, AturTampilJadwal] = useState<'bulan' | 'daftar'>('bulan');
    const [bukaTukar, AturBukaTukar] = useState<string | null>(null);
    // Model wajah disiapkan di latar belakang begitu halaman terbuka, jadi pemindai langsung siap saat tombol diketuk.
    const mesin = useMesinWajah(props.AlamatModelWajah, daring && Wajah?.Status !== 'Menunggu');
    // PWA (D-211): bisa dipasang ke layar utama HP; manifest versi berlogin butuh cookie sesi.
    const pasang = usePasangPwa(AlamatDasar);
    const jalur = JalurHalamanAbsen(AlamatDasar);

    const jam = formatJamDetik.format(sekarang);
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
    const daftarTab: { Kunci: Tab; Label: string; Ikon: LucideIcon }[] = [
        { Kunci: 'absen', Label: 'Absen', Ikon: FingerprintIcon },
        ...(props.JadwalSaya ? [{ Kunci: 'jadwal' as const, Label: 'Jadwal', Ikon: CalendarDaysIcon }] : []),
        { Kunci: 'riwayat', Label: 'Riwayat', Ikon: HistoryIcon },
        { Kunci: 'lainnya', Label: 'Lainnya', Ikon: MenuIcon },
    ];

    // Buka dashboard & Keluar: di tab Lainnya setelah wajah terdaftar, dan di bawah sambutan sebelum itu.
    const aksiAkun =
        BisaDashboard || Berlogin ? (
            <div className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-4">
                <p className="text-keterangan text-teks-sekunder">{NamaToko}</p>
                {BisaDashboard ? (
                    <Link
                        href="/kelola"
                        className="inline-flex h-8 items-center justify-center rounded-md border border-garis px-4 text-label font-semibold text-teks-utama pointer-coarse:h-11"
                    >
                        Buka dashboard
                    </Link>
                ) : null}
                {Berlogin ? (
                    <Tombol varian="sekunder" onClick={() => router.post('/keluar')}>
                        Keluar
                    </Tombol>
                ) : null}
            </div>
        ) : null;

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

            <header className="bg-brand-gelap text-permukaan">
                <div className="mx-auto flex w-full max-w-md flex-col gap-4 px-5 pt-5 pb-16">
                    <div className="flex items-center gap-3">
                        <span
                            aria-hidden="true"
                            className="grid size-11 shrink-0 place-items-center rounded-full bg-aksen text-isi font-semibold text-brand-gelap"
                        >
                            {AmbilInisial(NamaKaryawan)}
                        </span>
                        <div className="flex min-w-0 flex-1 flex-col">
                            <JudulHalaman skala="ringkas" className="truncate text-permukaan">
                                {NamaKaryawan}
                            </JudulHalaman>
                            <p className="truncate text-keterangan text-brand-gelap-teks">{NamaToko}</p>
                        </div>
                        <span
                            className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-brand-gelap-sorot px-2.5 py-1 text-keterangan font-semibold text-permukaan"
                            role="status"
                        >
                            {daring ? (
                                <WifiIcon aria-hidden="true" className="size-3.5" />
                            ) : (
                                <WifiOffIcon aria-hidden="true" className="size-3.5" />
                            )}
                            {daring ? 'Tersambung' : 'Luring'}
                        </span>
                    </div>
                    {disetujui ? (
                        <div className="flex items-end justify-between gap-3">
                            <p
                                className="flex items-baseline gap-1 font-semibold tabular-nums"
                                aria-label="Jam sekarang"
                            >
                                <span className="text-sorotan-besar-hp text-permukaan">{jam.slice(0, 5)}</span>
                                <span className="text-isi text-brand-gelap-teks">{jam.slice(5)}</span>
                            </p>
                            <p className="pb-1 text-right text-keterangan text-brand-gelap-teks">
                                {SalamWaktu(sekarang)}
                                <br />
                                {formatHariPanjang.format(sekarang)}
                            </p>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-0.5">
                            <p className="text-keterangan text-brand-gelap-teks">{SalamWaktu(sekarang)}</p>
                            <p className="text-judul font-semibold text-permukaan">
                                {Wajah?.Status === 'Menunggu'
                                    ? 'Wajah sedang diperiksa'
                                    : 'Satu langkah lagi sebelum absen'}
                            </p>
                        </div>
                    )}
                </div>
            </header>

            <main
                className={cn(
                    'mx-auto -mt-12 flex w-full max-w-md flex-1 flex-col gap-3 px-4',
                    disetujui ? 'pb-28' : 'pb-32',
                )}
            >
                {!daring ? (
                    <div className="rounded-panel bg-permukaan p-1">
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
                    <section className="flex flex-col items-center gap-3 rounded-panel border border-garis bg-permukaan p-6 text-center">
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
                {!disetujui ? aksiAkun : null}
                {!disetujui ? null : tab === 'absen' ? (
                    <>
                        {Riwayat.length === 0 && props.AbsensiTerbuka === null ? (
                            <p
                                className="rounded-panel bg-sukses-lembut px-4 py-3 text-label font-semibold text-sukses"
                                role="status"
                            >
                                Wajah terdaftar. Mulai sekarang cukup ketuk Absen masuk lalu hadapkan wajah ke kamera.
                            </p>
                        ) : null}
                        <PanelAbsen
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
                        />
                        {props.MingguIni ? <KartuMingguIni minggu={props.MingguIni} hariIni={hariIni} /> : null}
                    </>
                ) : tab === 'jadwal' && props.JadwalSaya ? (
                    tampilJadwal === 'bulan' && props.KalenderJadwal ? (
                        <>
                            <KalenderJadwalSaya
                                key={props.KalenderJadwal.Bulan}
                                kalender={props.KalenderJadwal}
                                alamatDasar={AlamatDasar}
                                uuidBisaTukar={props.JadwalSaya.Shift.map((s) => s.Uuid)}
                                saatTukar={(uuid) => {
                                    AturBukaTukar(uuid);
                                    AturTampilJadwal('daftar');
                                }}
                                kepala={
                                    <PilihTampilanJadwal
                                        nilai="bulan"
                                        saatPilih={AturTampilJadwal}
                                        menunggu={props.JadwalSaya.Masuk.length}
                                    />
                                }
                            />
                        </>
                    ) : (
                        <div className="flex flex-col gap-4 rounded-panel border border-garis bg-permukaan p-4">
                            {props.KalenderJadwal ? (
                                <PilihTampilanJadwal
                                    nilai="daftar"
                                    saatPilih={(n) => {
                                        AturBukaTukar(null);
                                        AturTampilJadwal(n);
                                    }}
                                    menunggu={0}
                                />
                            ) : null}
                            <PanelJadwalSaya
                                key={bukaTukar ?? 'daftar'}
                                jadwal={props.JadwalSaya}
                                alamatDasar={AlamatDasar}
                                bukaTukar={bukaTukar}
                            />
                        </div>
                    )
                ) : tab === 'riwayat' ? (
                    <div className="rounded-panel border border-garis bg-permukaan p-4">
                        {Riwayat.length > 0 ? (
                            <GarisWaktuRiwayat riwayat={Riwayat} sekarang={sekarang} />
                        ) : (
                            <p className="text-isi text-teks-sekunder">Belum ada absen. Riwayat muncul di sini.</p>
                        )}
                    </div>
                ) : (
                    <>
                        <DaftarSlipGaji slip={props.SlipGaji ?? []} alamatSlip={`${AlamatDasar}/slip`} />
                        <KartuPasangDiHp keadaan={pasang} />
                        {aksiAkun}
                    </>
                )}
            </main>

            {disetujui ? (
                <nav
                    className="fixed inset-x-0 bottom-0 z-10 border-t border-garis bg-permukaan tepi-bawah-aman"
                    aria-label="Menu absen"
                >
                    <ul className={cn('mx-auto grid max-w-md', daftarTab.length === 4 ? 'grid-cols-4' : 'grid-cols-3')}>
                        {daftarTab.map(({ Kunci, Label, Ikon }) => (
                            <li key={Kunci}>
                                <button
                                    type="button"
                                    aria-current={tab === Kunci ? 'page' : undefined}
                                    onClick={() => AturTab(Kunci)}
                                    className={cn(
                                        'flex min-h-14 w-full flex-col items-center justify-center gap-0.5 text-keterangan',
                                        tab === Kunci ? 'font-semibold text-brand-gelap' : 'text-teks-sekunder',
                                    )}
                                >
                                    <Ikon aria-hidden="true" className="size-5" />
                                    {Label}
                                </button>
                            </li>
                        ))}
                    </ul>
                </nav>
            ) : null}
        </div>
    );
}
