import { Link } from '@inertiajs/react';
import { EyeIcon, EyeOffIcon } from 'lucide-react';
import { useState } from 'react';

import DaftarSlipGaji from '@/Komponen/Absensi/DaftarSlipGaji';
import MotifPayung from '@/Komponen/Absensi/MotifPayung';
import { cn } from '@/Komponen/Ui/utils';
import { kelasKartu } from '@/Fitur/Absensi/GayaAbsen';
import { FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import type { SlipGajiSaya } from '@/Tipe/Karyawan';

/**
 * Slip gaji di tab Akun (D-376, D-459): yang terbaru sebagai kartu besar, sebelumnya sebagai daftar. Nominal disembunyikan
 * sampai ikon mata diketuk karena halaman ini sering dibuka di depan orang lain.
 */
export default function KartuSlipGaji({ slip, alamatSlip }: { slip: SlipGajiSaya[]; alamatSlip: string }) {
    const [lihat, AturLihat] = useState(false);
    const terbaru = slip[0];

    if (!terbaru) {
        return (
            <section className={cn('flex flex-col gap-1 p-4', kelasKartu)} aria-labelledby="judul-slip-gaji">
                <h2 id="judul-slip-gaji" className="text-subjudul font-semibold text-teks-utama">
                    Slip gaji
                </h2>
                <p className="text-isi text-teks-sekunder">Belum ada slip. Slip muncul di sini setelah gaji dibayar.</p>
            </section>
        );
    }

    const Ikon = lihat ? EyeOffIcon : EyeIcon;

    return (
        <>
            <section
                className="relative overflow-hidden rounded-2xl bg-aksen p-4 text-brand-gelap shadow-sm"
                aria-label="Slip gaji terbaru"
            >
                <span className="text-permukaan">
                    <MotifPayung className="-top-14 -right-12 size-52 opacity-25" />
                </span>
                <div className="relative flex flex-col gap-1">
                    <div className="flex items-center gap-1">
                        <h2 className="text-label font-semibold">Gaji {terbaru.LabelPeriode}</h2>
                        <button
                            type="button"
                            aria-pressed={lihat}
                            aria-label="Tampilkan nominal gaji"
                            onClick={() => AturLihat(!lihat)}
                            className="-my-2 grid size-11 place-items-center rounded-full focus-visible:ring-2 focus-visible:ring-brand-gelap focus-visible:outline-none"
                        >
                            <Ikon aria-hidden="true" className="size-5" />
                        </button>
                    </div>
                    <p className="text-tampilan font-bold tabular-nums">
                        {lihat ? FormatRupiah(terbaru.Bersih) : 'Rp ••••••'}
                    </p>
                    <div className="flex items-center justify-between gap-3 pt-1">
                        <span className="text-label">
                            {terbaru.TanggalBayar ? `Dibayar ${FormatTanggal(terbaru.TanggalBayar)}` : null}
                        </span>
                        <Link
                            href={`${alamatSlip}/${terbaru.UuidRekap}`}
                            aria-label={`Lihat slip ${terbaru.LabelPeriode}`}
                            className="inline-flex h-11 shrink-0 items-center rounded-xl bg-brand-gelap px-4 text-label font-semibold text-permukaan focus-visible:ring-2 focus-visible:ring-brand-gelap focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            Lihat slip
                        </Link>
                    </div>
                </div>
            </section>
            {slip.length > 1 ? (
                <DaftarSlipGaji
                    slip={slip.slice(1)}
                    alamatSlip={alamatSlip}
                    judul="Slip sebelumnya"
                    sembunyikan={!lihat}
                    className={cn('border-0', kelasKartu)}
                />
            ) : null}
        </>
    );
}
