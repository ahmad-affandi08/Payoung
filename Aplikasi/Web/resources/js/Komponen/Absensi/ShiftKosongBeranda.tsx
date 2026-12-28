import MotifPayung from '@/Komponen/Absensi/MotifPayung';
import { cn } from '@/Komponen/Ui/utils';
import { FormatTanggalPendek, NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';
import type { JadwalSaya } from '@/Tipe/Karyawan';

/** Shift kosong yang bisa diambil, digeser ke samping (D-459). Mengetuk kartu membuka bagiannya di tab Jadwal. */
export default function ShiftKosongBeranda({
    daftar,
    saatBuka,
}: {
    daftar: JadwalSaya['ShiftTerbuka'];
    saatBuka: () => void;
}) {
    const terbuka = daftar.filter((s) => s.Status === 'Terbuka');

    if (terbuka.length === 0) {
        return null;
    }

    return (
        <section className="flex flex-col gap-1 pt-2" aria-labelledby="judul-shift-kosong">
            <div className="flex items-center justify-between gap-2">
                <h2 id="judul-shift-kosong" className="text-subjudul font-semibold text-teks-utama">
                    Shift kosong, bisa Anda ambil
                </h2>
                <button
                    type="button"
                    onClick={saatBuka}
                    className="-mr-2 min-h-11 rounded-lg px-2 text-label font-semibold text-brand focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                >
                    Semua
                </button>
            </div>
            <ul className="-mx-4 flex snap-x scroll-px-4 gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:none]">
                {terbuka.map((s, i) => (
                    <li key={s.Uuid} className="w-56 shrink-0 snap-start">
                        <button
                            type="button"
                            onClick={saatBuka}
                            className={cn(
                                'relative flex h-24 w-full flex-col justify-center overflow-hidden rounded-2xl px-4 text-left focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none focus-visible:ring-inset',
                                i % 2 === 0 && 'bg-aksen text-brand-gelap',
                                i % 2 === 1 && 'bg-brand-gelap text-permukaan',
                            )}
                        >
                            <MotifPayung className="-right-8 -bottom-10 size-32 opacity-15" />
                            <span className="text-label">
                                {NamaHariDariTanggal(s.Tanggal)}, {FormatTanggalPendek(s.Tanggal)}
                            </span>
                            <span className="text-judul font-bold tabular-nums">
                                {s.JamMulai}–{s.JamSelesai}
                            </span>
                            {s.NamaOutlet ? (
                                <span className="w-full truncate text-keterangan">{s.NamaOutlet}</span>
                            ) : null}
                        </button>
                    </li>
                ))}
            </ul>
        </section>
    );
}
