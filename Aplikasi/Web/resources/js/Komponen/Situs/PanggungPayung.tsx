import type { CSSProperties, ReactNode } from 'react';

import { cn } from '@/Komponen/Ui/utils';

export type LayarPayung = { src: string; alt: string; total: string | null };

/** Bidang isometrik: titik (x, y) pada lantai, diangkat setinggi z. */
const Iso = (x: number, y: number, z: number) => `matrix(.866,.5,-.866,.5,${x},${y - z})`;

type PropsBalok = {
    x: number;
    y: number;
    z?: number;
    lebar: number;
    tinggi: number;
    sudut?: number;
    tebal?: number;
    kelas: string;
    /** Urutan jatuh saat halaman dibuka. */
    urut: number;
    /** Melayang naik-turun terus (D-442). */
    apung?: boolean;
    children?: ReactNode;
};

function Balok({ x, y, z = 0, lebar, tinggi, sudut = 18, tebal = 10, kelas, urut, apung, children }: PropsBalok) {
    const tunda: CSSProperties = { animationDelay: `${urut * 110}ms` };

    // Dua <g> pembungkus tanpa atribut transform: animasi CSS tidak menimpa matriks isometrik di dalamnya.
    return (
        <g className="payung-jatuh" style={tunda}>
            <g className={apung ? 'payung-apung' : undefined} style={{ animationDelay: `${urut * -700}ms` }}>
                {Array.from({ length: tebal / 2 }, (_, i) => (
                    <rect
                        key={i}
                        width={lebar}
                        height={tinggi}
                        rx={sudut}
                        className="fill-garis"
                        transform={Iso(x, y, z - (tebal - i * 2))}
                    />
                ))}
                <g transform={Iso(x, y, z)}>
                    <rect width={lebar} height={tinggi} rx={sudut} className={kelas} />
                    {children}
                </g>
            </g>
        </g>
    );
}

function Lencana({ x, y, z, teks, urut }: { x: number; y: number; z: number; teks: string; urut: number }) {
    return (
        <Balok x={x} y={y} z={z} lebar={112} tinggi={48} sudut={12} tebal={8} kelas="fill-aksen" urut={urut} apung>
            <text x={56} y={31} textAnchor="middle" fontSize={19} fontWeight={700} className="fill-teks-utama">
                {teks}
            </text>
        </Balok>
    );
}

type PropsPanggungPayung = {
    layar: LayarPayung[];
    aktif: number;
    /** Indeks gambar yang boleh diunduh (yang sedang tampil dan berikutnya). */
    dimuat: number[];
    className?: string;
};

/**
 * Ilustrasi hero (D-442): layar kasir miring yang isinya berganti per jenis usaha, dinaungi payung, dikelilingi struk,
 * QRIS, dan lencana yang melayang. Satu gambar untuk pembaca layar (teks alternatif layar yang sedang tampil).
 */
export default function PanggungPayung({ layar, aktif, dimuat, className }: PropsPanggungPayung) {
    const total = layar[aktif]?.total ?? null;

    return (
        <svg
            role="img"
            aria-label={layar[aktif]?.alt ?? ''}
            viewBox="70 -45 1130 645"
            // Hiasan tanpa interaksi: boleh melampaui bingkai saat jatuh, tanpa menutup tombol di atasnya.
            className={cn('pointer-events-none block h-auto overflow-visible', className)}
        >
            <g aria-hidden>
                <g className="payung-buka">
                    <path
                        className="fill-brand opacity-55"
                        d="M140 340C140 130 345 10 620 10S1100 130 1100 340q-80-64-160 0q-80-64-160 0q-80-64-160 0q-80-64-160 0q-80-64-160 0q-80-64-160 0z"
                    />
                    <path className="stroke-aksen" strokeWidth={12} strokeLinecap="round" d="M620 10V-4" />
                </g>

                <Balok x={600} y={150} lebar={500} tinggi={340} sudut={30} tebal={26} kelas="fill-brand" urut={1} />
                <Balok x={600} y={190} z={40} lebar={440} tinggi={284} tebal={16} kelas="fill-teks-utama" urut={2}>
                    {layar.map((l, i) =>
                        dimuat.includes(i) ? (
                            <image
                                key={l.src}
                                href={l.src}
                                x={12}
                                y={12}
                                width={416}
                                height={260}
                                className={cn('payung-layar', i === aktif ? '' : 'payung-layar-sembunyi')}
                            />
                        ) : null,
                    )}
                </Balok>

                <Balok x={262} y={210} z={70} lebar={170} tinggi={190} kelas="fill-permukaan" urut={3} apung>
                    <text x={18} y={34} fontSize={22} fontWeight={700} className="fill-teks-utama">
                        Struk
                    </text>
                    {[120, 100, 134, 86].map((w, i) => (
                        <rect key={w} x={18} y={52 + i * 20} width={w} height={8} rx={4} className="fill-garis" />
                    ))}
                    <text
                        key={total}
                        x={18}
                        y={165}
                        fontSize={22}
                        fontWeight={700}
                        className="payung-angka fill-teks-utama"
                    >
                        {total}
                    </text>
                </Balok>
                <Balok
                    x={935}
                    y={190}
                    z={80}
                    lebar={190}
                    tinggi={124}
                    kelas="fill-brand stroke-brand-lembut"
                    urut={4}
                    apung
                >
                    <text x={18} y={36} fontSize={30} fontWeight={700} className="fill-permukaan stroke-none">
                        QRIS
                    </text>
                    <text
                        key={total}
                        x={18}
                        y={100}
                        fontSize={20}
                        fontWeight={700}
                        className="payung-angka fill-aksen stroke-none"
                    >
                        {total}
                    </text>
                </Balok>
                <Lencana x={430} y={165} z={120} teks="Lunas" urut={5} />
                <Lencana x={770} y={118} z={150} teks="Offline" urut={6} />
                <Lencana x={1000} y={440} z={40} teks="Stok -2" urut={7} />
            </g>
        </svg>
    );
}
