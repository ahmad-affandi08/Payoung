import type { ReactNode } from 'react';

import { cn } from '@/Komponen/Ui/utils';

export type NamaIkonAbsen =
    'jadwal' | 'tukar' | 'ambil' | 'gaji' | 'koreksi' | 'libur' | 'rekan' | 'wajah' | 'hp' | 'dashboard' | 'keluar';

const garis = { fill: 'none', strokeWidth: 3, strokeLinecap: 'round', strokeLinejoin: 'round' } as const;

/** Ikon berwarna halaman Absen (D-459), 48x48, seluruh warnanya token merek. */
const gambar: Record<NamaIkonAbsen, ReactNode> = {
    jadwal: (
        <>
            <rect x="6" y="9" width="36" height="33" rx="8" className="fill-brand/25" />
            <path d="M6 17a8 8 0 0 1 8-8h20a8 8 0 0 1 8 8v3H6Z" className="fill-brand" />
            <rect x="14" y="5" width="4" height="9" rx="2" className="fill-brand-gelap" />
            <rect x="30" y="5" width="4" height="9" rx="2" className="fill-brand-gelap" />
            {[13, 21, 29].map((x) => (
                <rect
                    key={x}
                    x={x}
                    y="25"
                    width="6"
                    height="5"
                    rx="1.5"
                    className={x === 29 ? 'fill-aksen' : 'fill-permukaan'}
                />
            ))}
            {[13, 21].map((x) => (
                <rect key={x} x={x} y="32.5" width="6" height="5" rx="1.5" className="fill-permukaan" />
            ))}
        </>
    ),
    tukar: (
        <>
            <rect x="4" y="8" width="25" height="25" rx="7" className="fill-brand" />
            <rect x="19" y="17" width="25" height="25" rx="7" className="fill-aksen" />
            <path d="M10 20.5h11l-4-4M38 30H27l4 4" {...garis} className="stroke-permukaan" />
        </>
    ),
    ambil: (
        <>
            <path
                d="M5 15a5 5 0 0 1 5-5h28a5 5 0 0 1 5 5v4.5a4.5 4.5 0 0 0 0 9V33a5 5 0 0 1-5 5H10a5 5 0 0 1-5-5v-4.5a4.5 4.5 0 0 0 0-9Z"
                className="fill-aksen"
            />
            <path d="M31 14v20" {...garis} strokeWidth="2.5" strokeDasharray="1 5" className="stroke-permukaan" />
            <path d="M18.5 18v12M12.5 24h12" {...garis} strokeWidth="3.5" className="stroke-brand-gelap" />
        </>
    ),
    gaji: (
        <>
            <path d="M9 6h24a4 4 0 0 1 4 4v32l-5-3.5-5 3.5-5-3.5-5 3.5-5-3.5L9 42Z" className="fill-brand/25" />
            <path d="M15 15h14M15 22h9" {...garis} className="stroke-brand" />
            <circle cx="33" cy="30" r="11" className="fill-aksen" />
            <path
                d="M28 34v-8h3.5a2.5 2.5 0 0 1 0 5H28m3 0 2.5 3M36 36v-7m0 1.5a2 2 0 1 1 0 3"
                {...garis}
                strokeWidth="2"
                className="stroke-brand-gelap"
            />
        </>
    ),
    koreksi: (
        <>
            <circle cx="21" cy="24" r="17" className="fill-brand/25" />
            <circle cx="21" cy="24" r="11.5" className="fill-permukaan" />
            <path d="M21 17v7.5l5 3" {...garis} className="stroke-brand" />
            <path d="M29 38.5 41 26.5l4 4-12 12-5.5 1.5Z" className="fill-aksen" />
            <path d="m38.5 29 4 4" strokeWidth="2" className="stroke-brand-gelap" />
        </>
    ),
    libur: (
        <>
            <circle cx="24" cy="24" r="18" className="fill-brand" />
            <path
                d="M30.5 29A11.5 11.5 0 0 1 20 13.5 11.5 11.5 0 1 0 33.5 28a11 11 0 0 1-3 1Z"
                className="fill-aksen-lembut"
            />
            <circle cx="32" cy="17" r="2" className="fill-aksen" />
            <circle cx="27.5" cy="12.5" r="1.3" className="fill-permukaan" />
        </>
    ),
    rekan: (
        <>
            <circle cx="32" cy="17" r="7" className="fill-brand/60" />
            <path d="M20 40c0-8 5-13 12-13s12 5 12 13Z" className="fill-brand/60" />
            <circle cx="18" cy="16" r="8.5" className="fill-aksen" />
            <path d="M3 42c0-10 6-15 15-15s15 5 15 15Z" className="fill-brand" />
        </>
    ),
    wajah: (
        <>
            <rect x="5" y="5" width="38" height="38" rx="11" className="fill-brand/25" />
            <circle cx="24" cy="24" r="11" className="fill-aksen" />
            <circle cx="20" cy="22.5" r="1.7" className="fill-brand-gelap" />
            <circle cx="28" cy="22.5" r="1.7" className="fill-brand-gelap" />
            <path d="M20 28c2 2 6 2 8 0" {...garis} strokeWidth="2" className="stroke-brand-gelap" />
            <path d="M11 17v-6h6M31 11h6v6M37 31v6h-6M17 37h-6v-6" {...garis} className="stroke-brand" />
        </>
    ),
    hp: (
        <>
            <rect x="12" y="4" width="24" height="40" rx="6" className="fill-brand-gelap" />
            <rect x="15" y="9" width="18" height="29" rx="2" className="fill-brand-lembut-sorot" />
            <path d="M24 15v13m-5.5-5 5.5 5.5 5.5-5.5" {...garis} strokeWidth="3.5" className="stroke-aksen" />
        </>
    ),
    dashboard: (
        <>
            <rect x="5" y="6" width="17" height="20" rx="5" className="fill-brand" />
            <rect x="26" y="6" width="17" height="12" rx="5" className="fill-aksen" />
            <rect x="5" y="30" width="17" height="12" rx="5" className="fill-brand/25" />
            <rect x="26" y="22" width="17" height="20" rx="5" className="fill-brand/60" />
        </>
    ),
    keluar: (
        <>
            <rect x="8" y="5" width="22" height="38" rx="6" className="fill-brand/25" />
            <circle cx="24" cy="24" r="2" className="fill-brand" />
            <path d="M27 24h15m-6-6 6 6-6 6" {...garis} strokeWidth="3.5" className="stroke-brand" />
        </>
    ),
};

export default function IkonMenuAbsen({ nama, className }: { nama: NamaIkonAbsen; className?: string }) {
    return (
        <svg viewBox="0 0 48 48" aria-hidden="true" className={cn('size-11 shrink-0', className)}>
            {gambar[nama]}
        </svg>
    );
}
