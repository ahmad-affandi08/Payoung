import { useState } from 'react';

import FormMintaKoreksi from '@/Komponen/Absensi/FormMintaKoreksi';
import PilihSegmen from '@/Komponen/Absensi/PilihSegmen';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/Komponen/Ui/sheet';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { AmbilInisial } from '@/Fitur/Absensi/LogikaHariIni';
import { kelasTombolAbsen } from '@/Fitur/Absensi/GayaAbsen';
import type { ShiftKalender } from '@/Tipe/Karyawan';

function KoreksiAbsen({ alamatDasar, saatTutup }: { alamatDasar: string; saatTutup: () => void }) {
    const [jenis, AturJenis] = useState<'Masuk' | 'Keluar'>('Masuk');
    const [terkirim, AturTerkirim] = useState(false);

    if (terkirim) {
        return (
            <Pemberitahuan jenis="sukses">
                Permintaan terkirim ke manajer. Jam absen Anda akan diperbaiki setelah diperiksa.
            </Pemberitahuan>
        );
    }

    return (
        <>
            <PilihSegmen
                label="Absen yang dikoreksi"
                opsi={[
                    { Nilai: 'Masuk', Label: 'Masuk' },
                    { Nilai: 'Keluar', Label: 'Pulang' },
                ]}
                nilai={jenis}
                saatPilih={AturJenis}
            />
            <FormMintaKoreksi
                jenis={jenis}
                alamatDasar={alamatDasar}
                pengantar="Tulis tanggal, jam yang benar, dan alasannya. Manajer akan memeriksa lalu memperbaikinya."
                saatSelesai={() => AturTerkirim(true)}
                saatBatal={saatTutup}
            />
        </>
    );
}

export type IsiLembarAbsen = 'koreksi' | 'rekan';

/** Lembar bawah halaman Absen (D-459): minta koreksi, atau rekan yang satu shift hari ini. */
export default function LembarAbsen({
    isi,
    saatTutup,
    alamatDasar,
    shift,
}: {
    isi: IsiLembarAbsen | null;
    saatTutup: () => void;
    alamatDasar: string;
    shift: ShiftKalender[];
}) {
    const rekan = [...new Set(shift.flatMap((s) => s.Rekan))];

    return (
        <Sheet open={isi !== null} onOpenChange={(buka) => (buka ? undefined : saatTutup())}>
            <SheetContent
                side="bottom"
                className={`mx-auto max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-t-3xl border-0 bg-permukaan p-5 tepi-bawah-aman ${kelasTombolAbsen}`}
            >
                <SheetTitle className="pr-10 text-subjudul font-semibold text-teks-utama">
                    {isi === 'rekan' ? 'Rekan hari ini' : 'Minta koreksi absen'}
                </SheetTitle>
                <SheetDescription className="sr-only">
                    {isi === 'rekan' ? 'Rekan yang satu shift dengan Anda.' : 'Kirim permintaan koreksi ke manajer.'}
                </SheetDescription>
                {isi === 'koreksi' ? <KoreksiAbsen alamatDasar={alamatDasar} saatTutup={saatTutup} /> : null}
                {isi === 'rekan' && rekan.length === 0 ? (
                    <p className="pb-4 text-isi text-teks-sekunder">
                        {shift.length === 0
                            ? 'Anda tidak punya shift hari ini.'
                            : 'Tidak ada rekan lain di shift Anda hari ini.'}
                    </p>
                ) : null}
                {isi === 'rekan' && rekan.length > 0 ? (
                    <ul className="flex flex-col gap-3 pb-4">
                        {rekan.map((nama) => (
                            <li key={nama} className="flex items-center gap-3 text-isi text-teks-utama">
                                <span
                                    aria-hidden="true"
                                    className="grid size-10 shrink-0 place-items-center rounded-full bg-aksen-lembut text-label font-semibold text-brand-gelap"
                                >
                                    {AmbilInisial(nama)}
                                </span>
                                {nama}
                            </li>
                        ))}
                    </ul>
                ) : null}
            </SheetContent>
        </Sheet>
    );
}
