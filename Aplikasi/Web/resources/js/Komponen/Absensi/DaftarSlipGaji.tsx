import { Link } from '@inertiajs/react';
import { ChevronRightIcon, ReceiptTextIcon } from 'lucide-react';

import { FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import type { SlipGajiSaya } from '@/Tipe/Karyawan';

/**
 * Slip gaji milik karyawan di tab Lainnya halaman Absen (D-376): rekap yang sudah dibayar, terbaru di atas. Tiap baris
 * membuka slip yang bisa dicetak atau disimpan PDF. Belum ada slip = kalimat apa yang akan muncul.
 */
/** [alamatSlip] = awalan alamat slip; tiap baris membuka `{alamatSlip}/{UuidRekap}`. */
export default function DaftarSlipGaji({ slip, alamatSlip }: { slip: SlipGajiSaya[]; alamatSlip: string }) {
    return (
        <section
            aria-labelledby="judul-slip-gaji"
            className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-4"
        >
            <h2 id="judul-slip-gaji" className="text-subjudul font-semibold text-teks-utama">
                Slip gaji
            </h2>
            {slip.length === 0 ? (
                <p className="text-isi text-teks-sekunder">Belum ada slip. Slip muncul di sini setelah gaji dibayar.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-garis">
                    {slip.map((s) => (
                        <li key={s.UuidRekap}>
                            <Link
                                href={`${alamatSlip}/${s.UuidRekap}`}
                                className="flex min-h-11 items-center gap-3 py-2 text-left"
                            >
                                <ReceiptTextIcon aria-hidden className="size-5 shrink-0 text-brand" />
                                <span className="flex min-w-0 flex-1 flex-col">
                                    <span className="text-isi font-semibold text-teks-utama">{s.LabelPeriode}</span>
                                    {s.TanggalBayar ? (
                                        <span className="text-keterangan text-teks-sekunder">
                                            Dibayar {FormatTanggal(s.TanggalBayar)}
                                        </span>
                                    ) : null}
                                </span>
                                <span className="text-isi font-semibold text-teks-utama tabular-nums">
                                    {FormatRupiah(s.Bersih)}
                                </span>
                                <ChevronRightIcon aria-hidden className="size-4 shrink-0 text-teks-sekunder" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
