import { IdHariJadwal } from '@/Komponen/Absensi/PanelJadwalSaya';
import { cn } from '@/Komponen/Ui/utils';
import { GeserTanggal, NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';

/** Dua minggu ke depan di kepala tab Jadwal (D-459): titik = ada shift. Mengetuk tanggal menggulir ke shiftnya. */
export default function DeretHari({ hariIni, bershift }: { hariIni: string; bershift: Set<string> }) {
    return (
        <ol
            className="-mx-5 flex snap-x scroll-px-5 gap-1.5 overflow-x-auto px-5 [scrollbar-width:none]"
            aria-label="Dua minggu ke depan"
        >
            {Array.from({ length: 14 }, (_, i) => GeserTanggal(hariIni, i)).map((tanggal, i) => {
                const ada = bershift.has(tanggal);
                const hari = NamaHariDariTanggal(tanggal);

                return (
                    <li key={tanggal} className="w-12 shrink-0 snap-start">
                        <button
                            type="button"
                            disabled={!ada}
                            aria-label={`${hari} ${String(Number(tanggal.slice(8)))}, ${ada ? 'ada shift' : 'tidak ada shift'}`}
                            onClick={() =>
                                document
                                    .getElementById(IdHariJadwal(tanggal))
                                    ?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                            }
                            className={cn(
                                'flex w-full flex-col items-center gap-0.5 rounded-xl py-2 text-keterangan focus-visible:ring-2 focus-visible:ring-aksen focus-visible:outline-none focus-visible:ring-inset',
                                i === 0 ? 'bg-permukaan text-brand-gelap' : ada ? '' : 'opacity-60',
                            )}
                        >
                            {hari.slice(0, 3)}
                            <span className="text-subjudul font-bold tabular-nums">{Number(tanggal.slice(8))}</span>
                            <span className={cn('size-1.5 rounded-full', ada ? 'bg-aksen' : 'bg-transparent')} />
                        </button>
                    </li>
                );
            })}
        </ol>
    );
}
