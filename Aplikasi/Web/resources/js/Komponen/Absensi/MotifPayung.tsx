import { cn } from '@/Komponen/Ui/utils';

const Titik = (jari: number, sudut: number) =>
    `${(jari * Math.cos(sudut)).toFixed(2)} ${(jari * Math.sin(sudut)).toFixed(2)}`;

/** Delapan bilah payung dilihat dari atas. */
const bilah = Array.from({ length: 8 }, (_, k) => {
    const awal = (k * Math.PI) / 4;

    return `M0 0L${Titik(100, awal)}Q${Titik(74, awal + Math.PI / 8)} ${Titik(100, awal + Math.PI / 4)}Z`;
});

/** Motif merek payung untuk latar kepala dan kartu halaman Absen (D-459). Warna dari `text-*` induk. */
export default function MotifPayung({ className }: { className?: string }) {
    return (
        <svg
            viewBox="-102 -102 204 204"
            aria-hidden="true"
            className={cn('pointer-events-none absolute fill-current', className)}
        >
            {bilah.map((d, i) => (
                <path key={d} d={d} opacity={i % 2 === 0 ? 1 : 0.45} />
            ))}
            <circle r="5" />
        </svg>
    );
}
