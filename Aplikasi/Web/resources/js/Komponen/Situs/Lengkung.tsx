import { cn } from '@/Komponen/Ui/utils';

/** Garis bergelombang seperti tepi payung (motif merek, D-442); tergambar sekali saat muncul. Murni hiasan. */
export default function Lengkung({ className }: { className?: string }) {
    return (
        <svg aria-hidden viewBox="0 0 300 18" preserveAspectRatio="none" className={cn('h-3 fill-none', className)}>
            <path
                pathLength={1}
                className="gambar-lengkung stroke-aksen"
                strokeWidth={4}
                strokeLinecap="round"
                d="M3 4q24.5 18 49 0q24.5 18 49 0q24.5 18 49 0q24.5 18 49 0q24.5 18 49 0q24.5 18 49 0"
            />
        </svg>
    );
}
