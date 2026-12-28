import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';

import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import { cn } from '@/Komponen/Ui/utils';
import { FormatMenitRingkas } from '@/Fitur/Absensi/LogikaHariIni';
import { GeserBulan, NamaBulanTahun, RingkasBulan, SusunJamKerja } from '@/Fitur/Absensi/LogikaKalender';
import { usePindahBulan } from '@/Fitur/Absensi/usePindahBulan';
import type { KalenderJadwal } from '@/Tipe/Karyawan';

/** Kepala tab Riwayat (D-459): bulan yang bisa digeser, total jam kerja, hari masuk, terlambat, dan jam kerja per hari. */
export default function KepalaRiwayat({ kalender }: { kalender: KalenderJadwal | undefined }) {
    const { memuat, Pindah } = usePindahBulan();
    const judul = <JudulHalaman className="flex-1 text-permukaan">Riwayat</JudulHalaman>;

    if (!kalender) {
        return judul;
    }

    const { Bulan, BulanMin, HariIni, Hari } = kalender;
    const ringkas = RingkasBulan(Hari);
    const { Batang, TotalMenit } = SusunJamKerja(Hari);
    const tertinggi = Math.max(1, ...Batang.map((b) => b.Menit));

    return (
        <>
            <div className="flex items-center">
                {judul}
                {[
                    { Label: 'Bulan sebelumnya', Geser: -1, Mati: Bulan <= BulanMin, Ikon: ChevronLeftIcon },
                    {
                        Label: 'Bulan berikutnya',
                        Geser: 1,
                        Mati: Bulan >= HariIni.slice(0, 7),
                        Ikon: ChevronRightIcon,
                    },
                ].map(({ Label, Geser, Mati, Ikon }) => (
                    <button
                        key={Label}
                        type="button"
                        aria-label={Label}
                        disabled={memuat || Mati}
                        onClick={() => Pindah(GeserBulan(Bulan, Geser))}
                        className={cn(
                            'grid size-11 place-items-center rounded-full focus-visible:ring-2 focus-visible:ring-aksen focus-visible:outline-none disabled:opacity-40',
                            Geser > 0 ? '-mr-3 order-3' : '',
                        )}
                    >
                        <Ikon aria-hidden="true" className="size-5" />
                    </button>
                ))}
                <span className="order-2 text-label font-semibold" aria-live="polite">
                    {NamaBulanTahun(Bulan)}
                </span>
            </div>
            <div className={cn('flex flex-col gap-4', memuat ? 'opacity-60' : '')}>
                <div className="flex items-end justify-between gap-3">
                    <p className="flex flex-col">
                        <span className="text-sorotan-hp font-bold tabular-nums">
                            {Math.floor(TotalMenit / 60)} <span className="text-judul">jam</span>
                        </span>
                        <span className="text-label text-brand-lembut-sorot">{ringkas.Hadir} hari masuk</span>
                    </p>
                    <p className="flex flex-col text-right">
                        <span className="text-judul font-bold text-aksen tabular-nums">{ringkas.Terlambat} kali</span>
                        <span className="text-label text-brand-lembut-sorot">terlambat</span>
                    </p>
                </div>
                <div
                    role="img"
                    aria-label={`Jam kerja per hari ${NamaBulanTahun(Bulan)}, total ${FormatMenitRingkas(TotalMenit)}`}
                    className="flex h-20 items-end gap-1"
                >
                    {Batang.map((b) => (
                        <span
                            key={b.Tanggal}
                            className={cn(
                                'min-h-1 flex-1 rounded-sm',
                                b.Menit === 0
                                    ? 'bg-permukaan/20'
                                    : b.Terlambat
                                      ? 'bg-aksen'
                                      : b.Tanggal === HariIni
                                        ? 'bg-permukaan'
                                        : 'bg-permukaan/50',
                            )}
                            style={{ height: `${String((b.Menit / tertinggi) * 100)}%` }}
                        />
                    ))}
                </div>
            </div>
        </>
    );
}
