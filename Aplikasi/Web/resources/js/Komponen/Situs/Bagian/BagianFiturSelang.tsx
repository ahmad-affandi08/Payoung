import { Check } from 'lucide-react';

import IkonSitus from '@/Komponen/Situs/IkonSitus';
import PanggungSpesimen from '@/Komponen/Situs/PanggungSpesimen';
import { SPESIMEN } from '@/Komponen/Situs/SpesimenSitus';
import TombolSitus from '@/Komponen/Situs/TombolSitus';
import { cn } from '@/Komponen/Ui/utils';
import type { BagianSitus } from '@/Tipe/Situs';

import { CekGelap, GambarBagian, KepalaBagian, WadahBagian, type LatarBagian } from './KepalaBagian';

type Props = {
    bagian: Extract<BagianSitus, { Jenis: 'FiturSelang' }>;
    latar: LatarBagian;
    garisAtas?: boolean | undefined;
};

/** Posisi label melayang di atas panggung: pertama kanan atas, kedua kiri bawah. */
const POSISI_LENCANA = ['top-3 right-3 bg-aksen', 'bottom-3 left-3 bg-permukaan'];

/**
 * Fitur selang-seling (D-442): teks dan tampilan aplikasi bergantian sisi, dengan label kecil melayang di atas
 * tampilan. Di HP menumpuk: teks dulu, lalu tampilannya.
 */
export default function BagianFiturSelang({ bagian, latar, garisAtas }: Props) {
    const gelap = CekGelap(latar);

    return (
        <WadahBagian latar={latar} garisAtas={garisAtas}>
            <KepalaBagian label={bagian.Label} judul={bagian.Judul} subjudul={bagian.Subjudul} gelap={gelap} />
            <div className="flex flex-col gap-16 sm:gap-24">
                {bagian.Item.map((item, i) => {
                    const Spesimen = !item.Gambar && item.Spesimen ? SPESIMEN[item.Spesimen] : null;
                    const balik = i % 2 === 1;

                    return (
                        <article
                            key={`${item.Judul}-${i}`}
                            className="muncul-saat-gulir grid items-center gap-8 lg:grid-cols-2 lg:gap-14"
                        >
                            <div className={cn('flex min-w-0 flex-col items-start gap-4', balik && 'lg:order-2')}>
                                {item.Label ? (
                                    <p
                                        className={cn(
                                            'flex items-center gap-2 text-subjudul font-bold',
                                            gelap ? 'text-aksen' : 'text-brand',
                                        )}
                                    >
                                        {item.Ikon ? <IkonSitus nama={item.Ikon} className="size-6" /> : null}
                                        {item.Label}
                                    </p>
                                ) : null}
                                <h3
                                    className={cn(
                                        'text-judul-bagian-hp font-bold',
                                        gelap ? 'text-permukaan' : 'text-teks-utama',
                                    )}
                                >
                                    {item.Judul}
                                </h3>
                                {item.Teks ? (
                                    <p
                                        className={cn(
                                            'text-pengantar whitespace-pre-line',
                                            gelap ? 'text-brand-gelap-teks' : 'text-teks-sekunder',
                                        )}
                                    >
                                        {item.Teks}
                                    </p>
                                ) : null}
                                {item.Poin.length > 0 ? (
                                    <ul className="flex flex-col gap-2">
                                        {item.Poin.map((p, n) => (
                                            <li
                                                key={`${p.Teks}-${n}`}
                                                className={cn(
                                                    'text-isi flex gap-3',
                                                    gelap ? 'text-permukaan' : 'text-teks-utama',
                                                )}
                                            >
                                                <Check
                                                    aria-hidden
                                                    strokeWidth={3}
                                                    className="mt-1 size-4 shrink-0 text-sukses"
                                                />
                                                <span>{p.Teks}</span>
                                            </li>
                                        ))}
                                    </ul>
                                ) : null}
                                {item.Tombol ? (
                                    <TombolSitus href={item.Tombol.Tautan} varian={gelap ? 'aksen' : 'utama'}>
                                        {item.Tombol.Label}
                                    </TombolSitus>
                                ) : null}
                            </div>
                            <div className="relative min-w-0">
                                <PanggungSpesimen warna="lembut" className="min-h-72 py-12">
                                    {item.Gambar ? (
                                        <GambarBagian gambar={item.Gambar} className="h-auto w-full rounded-kontrol" />
                                    ) : Spesimen ? (
                                        <Spesimen />
                                    ) : null}
                                </PanggungSpesimen>
                                {(item.Lencana ?? []).map((l, n) => (
                                    <span
                                        key={l.Teks}
                                        style={{ animationDelay: `${n * -1800}ms` }}
                                        className={cn(
                                            'payung-apung absolute rounded-full px-4 py-2 text-label font-semibold text-teks-utama shadow-lg',
                                            POSISI_LENCANA[n],
                                        )}
                                    >
                                        {l.Teks}
                                    </span>
                                ))}
                            </div>
                        </article>
                    );
                })}
            </div>
        </WadahBagian>
    );
}
