import { Link, router } from '@inertiajs/react';
import { CheckIcon, ChevronRightIcon } from 'lucide-react';

import IkonMenuAbsen, { type NamaIkonAbsen } from '@/Komponen/Absensi/IkonMenuAbsen';
import KartuPasangDiHp from '@/Komponen/Absensi/KartuPasangDiHp';
import KartuSlipGaji from '@/Komponen/Absensi/KartuSlipGaji';
import type { FokusJadwal } from '@/Komponen/Absensi/PanelJadwalSaya';
import { cn } from '@/Komponen/Ui/utils';
import { kelasKartu } from '@/Fitur/Absensi/GayaAbsen';
import type { KeadaanPasangPwa } from '@/Fitur/Absensi/usePasangPwa';
import { NamaHari } from '@/Fitur/Karyawan/LogikaJadwal';
import type { PropsAbsenSaya } from '@/Tipe/Karyawan';

const kelasBaris =
    'flex min-h-14 w-full items-center gap-3 px-4 py-2.5 text-left focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none focus-visible:ring-inset';

function IsiBaris({ ikon, judul, rincian }: { ikon: NamaIkonAbsen; judul: string; rincian?: string | undefined }) {
    return (
        <>
            <IkonMenuAbsen nama={ikon} className="size-9" />
            <span className="flex min-w-0 flex-1 flex-col">
                <span className="text-isi text-teks-utama">{judul}</span>
                {rincian ? <span className="truncate text-keterangan text-teks-sekunder">{rincian}</span> : null}
            </span>
            <ChevronRightIcon aria-hidden="true" className="size-4 shrink-0 text-teks-sekunder" />
        </>
    );
}

/** Buka dashboard dan Keluar: di tab Akun, dan di bawah sambutan selama wajah belum terdaftar. */
export function AksiAkun({ Berlogin, BisaDashboard }: Pick<PropsAbsenSaya, 'Berlogin' | 'BisaDashboard'>) {
    if (!Berlogin && !BisaDashboard) {
        return null;
    }

    return (
        <div className={cn('flex flex-col divide-y divide-garis overflow-hidden', kelasKartu)}>
            {BisaDashboard ? (
                <Link href="/kelola" className={kelasBaris}>
                    <IsiBaris ikon="dashboard" judul="Buka dashboard" />
                </Link>
            ) : null}
            {Berlogin ? (
                <button type="button" onClick={() => router.post('/keluar')} className={kelasBaris}>
                    <IsiBaris ikon="keluar" judul="Keluar" />
                </button>
            ) : null}
        </div>
    );
}

/** Tab Akun halaman Absen (D-459): slip gaji, permintaan ke manajer, wajah terdaftar, dan pasang di HP. */
export default function TabAkun({
    props,
    pasang,
    saatKoreksi,
    saatJadwal,
}: {
    props: PropsAbsenSaya;
    pasang: KeadaanPasangPwa;
    saatKoreksi: () => void;
    saatJadwal: (fokus: FokusJadwal) => void;
}) {
    const { JadwalSaya } = props;
    const menunggu = JadwalSaya?.Masuk.length ?? 0;

    return (
        <>
            <KartuSlipGaji slip={props.SlipGaji ?? []} alamatSlip={`${props.AlamatDasar}/slip`} />
            <div className={cn('flex flex-col divide-y divide-garis overflow-hidden', kelasKartu)}>
                <button type="button" onClick={saatKoreksi} className={kelasBaris}>
                    <IsiBaris ikon="koreksi" judul="Minta koreksi absen" rincian="Absen gagal atau jamnya salah" />
                </button>
                {JadwalSaya ? (
                    <>
                        <button type="button" onClick={() => saatJadwal('tukar')} className={kelasBaris}>
                            <IsiBaris
                                ikon="tukar"
                                judul="Tukar shift"
                                rincian={menunggu > 0 ? `${String(menunggu)} menunggu jawaban Anda` : undefined}
                            />
                        </button>
                        <button type="button" onClick={() => saatJadwal('libur')} className={kelasBaris}>
                            <IsiBaris
                                ikon="libur"
                                judul="Waktu tidak bisa kerja"
                                rincian={
                                    [...new Set(JadwalSaya.TidakBisa.map((t) => NamaHari[t.HariKe - 1]))].join(', ') ||
                                    'Belum diisi'
                                }
                            />
                        </button>
                    </>
                ) : null}
                <p className={kelasBaris}>
                    <IkonMenuAbsen nama="wajah" className="size-9" />
                    <span className="flex-1 text-isi text-teks-utama">Wajah terdaftar</span>
                    <CheckIcon aria-hidden="true" className="size-5 shrink-0 text-sukses" />
                </p>
            </div>
            <KartuPasangDiHp keadaan={pasang} />
            <AksiAkun Berlogin={props.Berlogin} BisaDashboard={props.BisaDashboard} />
        </>
    );
}
