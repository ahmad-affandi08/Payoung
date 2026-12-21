import { ArrowRightIcon, PauseIcon, PlayIcon } from 'lucide-react';
import { useCallback, useEffect, useState, useSyncExternalStore } from 'react';

import Lengkung from '@/Komponen/Situs/Lengkung';
import PanggungPayung from '@/Komponen/Situs/PanggungPayung';
import { AmbilFotoSpesimen } from '@/Komponen/Situs/SpesimenSitus';
import TombolSitus from '@/Komponen/Situs/TombolSitus';
import { cn } from '@/Komponen/Ui/utils';
import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import type { BagianSitus } from '@/Tipe/Situs';

type Props = { bagian: Extract<BagianSitus, { Jenis: 'HeroPayung' }>; utama: boolean };

/** Selang pergantian layar kasir. */
export const SELANG_LAYAR_MS = 3500;

const KELAS_JUDUL = 'payung-naik text-balance text-permukaan';

const KUERI_KURANGI_GERAK = '(prefers-reduced-motion: reduce)';

function LanggananKurangiGerak(saatUbah: () => void): () => void {
    if (typeof window.matchMedia !== 'function') {
        return () => undefined;
    }

    const kueri = window.matchMedia(KUERI_KURANGI_GERAK);
    kueri.addEventListener('change', saatUbah);

    return () => kueri.removeEventListener('change', saatUbah);
}

function AmbilKurangiGerak(): boolean {
    return typeof window.matchMedia === 'function' && window.matchMedia(KUERI_KURANGI_GERAK).matches;
}

/**
 * Pembuka beranda "satu payung" (D-442): judul di tengah, lalu layar kasir miring yang berganti per jenis usaha.
 *
 * Gerakan berulang (pengecualian §17.6.4 atas permintaan pemilik produk) tetap punya jalan keluar: tombol Jeda
 * menghentikan pergantian dan semua yang melayang (WCAG 2.2.2), memilih jenis usaha menghentikan pergantian, dan
 * `prefers-reduced-motion: reduce` mematikan seluruhnya. Teks lengkap ada di HTML tanpa menunggu animasi.
 */
export default function BagianHeroPayung({ bagian, utama }: Props) {
    const kurangiGerak = useSyncExternalStore(LanggananKurangiGerak, AmbilKurangiGerak, () => false);
    const daftar = bagian.Layar.map((l) => {
        const foto = l.Gambar
            ? { src: l.Gambar.Url, alt: l.Gambar.Alt }
            : l.Spesimen
              ? AmbilFotoSpesimen(l.Spesimen)
              : null;

        return { label: l.Label, src: foto?.src ?? '', alt: foto?.alt ?? l.Label, total: l.Total };
    });
    const jumlah = daftar.length;
    const [aktif, AturAktif] = useState(0);
    const [dipilih, AturDipilih] = useState(false);
    const [jeda, AturJeda] = useState(false);
    const [dimuat, AturDimuat] = useState<number[]>([0, 1]);
    const berputar = jumlah > 1 && !kurangiGerak && !dipilih && !jeda;

    const Tampilkan = useCallback(
        (indeks: number) => {
            AturAktif(indeks);
            AturDimuat((lama) => [...new Set([...lama, indeks, (indeks + 1) % jumlah])]);
        },
        [jumlah],
    );

    useEffect(() => {
        if (!berputar) {
            return;
        }

        const pewaktu = window.setTimeout(() => Tampilkan((aktif + 1) % jumlah), SELANG_LAYAR_MS);

        return () => window.clearTimeout(pewaktu);
    }, [berputar, aktif, jumlah, Tampilkan]);

    // Jeda berlaku sehalaman, termasuk label melayang di blok fitur di bawahnya.
    useEffect(() => {
        document.documentElement.classList.toggle('payung-jeda', jeda);

        return () => document.documentElement.classList.remove('payung-jeda');
    }, [jeda]);

    const isiJudul = (
        <>
            {bagian.Judul}
            {bagian.JudulSorot ? (
                <>
                    {' '}
                    <span className="relative inline-block whitespace-nowrap text-aksen sm:block">
                        <span className="relative inline-block">
                            {bagian.JudulSorot}
                            <Lengkung className="absolute -bottom-3 left-0 w-full" />
                        </span>
                    </span>
                </>
            ) : null}
        </>
    );

    return (
        <section className="overflow-hidden bg-brand-gelap text-center">
            <div className="mx-auto flex max-w-6xl flex-col items-center px-4 pt-8 sm:pt-10">
                {utama ? (
                    <JudulHalaman skala="sorotan" className={KELAS_JUDUL}>
                        {isiJudul}
                    </JudulHalaman>
                ) : (
                    <h2 className={cn('text-sorotan-hp font-bold sm:text-sorotan', KELAS_JUDUL)}>{isiJudul}</h2>
                )}
                {bagian.Teks ? (
                    <p className="payung-naik text-pengantar mt-6 max-w-2xl whitespace-pre-line text-brand-gelap-teks [animation-delay:120ms]">
                        {bagian.Teks}
                    </p>
                ) : null}
                {bagian.TombolUtama || bagian.TombolKedua ? (
                    <div className="payung-naik mt-6 flex w-full flex-col justify-center gap-3 [animation-delay:220ms] sm:w-auto sm:flex-row">
                        {bagian.TombolUtama ? (
                            <TombolSitus
                                href={bagian.TombolUtama.Tautan}
                                ukuran="besar"
                                varian="aksen"
                                className="group"
                            >
                                {bagian.TombolUtama.Label}
                                <ArrowRightIcon
                                    aria-hidden
                                    className="size-5 transition-transform group-hover:translate-x-1 motion-reduce:transition-none"
                                />
                            </TombolSitus>
                        ) : null}
                        {bagian.TombolKedua ? (
                            <TombolSitus href={bagian.TombolKedua.Tautan} ukuran="besar" varian="terang">
                                {bagian.TombolKedua.Label}
                            </TombolSitus>
                        ) : null}
                    </div>
                ) : null}
                {(bagian.Poin ?? []).length > 0 ? (
                    <ul className="mt-5 flex flex-wrap justify-center gap-x-6 gap-y-2">
                        {(bagian.Poin ?? []).map((p) => (
                            <li key={p.Teks} className="flex items-center gap-2 text-label text-brand-gelap-teks">
                                <span aria-hidden className="size-1.5 rounded-full bg-aksen" />
                                {p.Teks}
                            </li>
                        ))}
                    </ul>
                ) : null}

                <div className="mt-6 flex flex-wrap justify-center gap-2" role="group" aria-label="Lihat layar kasir">
                    {daftar.map((l, i) => (
                        <button
                            key={`${l.label}-${i}`}
                            type="button"
                            aria-pressed={i === aktif}
                            onClick={() => {
                                AturDipilih(true);
                                Tampilkan(i);
                            }}
                            className={cn(
                                'min-h-11 rounded-full border px-4 text-label font-semibold transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none motion-reduce:transition-none',
                                i === aktif
                                    ? 'border-permukaan bg-permukaan text-brand-gelap'
                                    : 'border-brand-gelap-gulir text-permukaan hover:bg-brand-gelap-sorot',
                            )}
                        >
                            {l.label}
                        </button>
                    ))}
                    {kurangiGerak ? null : (
                        <button
                            type="button"
                            onClick={() => {
                                // "Putar" menyambung lagi walau pengunjung sebelumnya memilih sendiri.
                                AturJeda(berputar);
                                AturDipilih(false);
                            }}
                            aria-label={berputar ? 'Jeda animasi' : 'Putar animasi'}
                            className="inline-flex size-11 items-center justify-center rounded-full text-brand-gelap-teks hover:bg-brand-gelap-sorot hover:text-permukaan focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        >
                            {berputar ? (
                                <PauseIcon aria-hidden className="size-5" />
                            ) : (
                                <PlayIcon aria-hidden className="size-5" />
                            )}
                        </button>
                    )}
                </div>

                <PanggungPayung
                    layar={daftar}
                    aktif={aktif}
                    dimuat={dimuat}
                    className="mt-2 w-[116%] max-w-none sm:w-full sm:max-w-[58rem]"
                />
            </div>
        </section>
    );
}
