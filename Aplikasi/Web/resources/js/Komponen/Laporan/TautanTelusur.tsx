import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

/** Query yang hanya milik tabel asal, tidak boleh ikut ke tab tujuan. */
const kunciTabel = ['cari', 'urut', 'halaman', 'perHalaman'];

/** Alamat laporan yang sedang dibuka dengan sebagian saringan diganti, saringan lain (periode, outlet) tetap. */
export function BuatAlamatTelusur(url: string, ubah: Record<string, string>): string {
    const [jalur = '', query = ''] = url.split('?');
    const parameter = new URLSearchParams(query);
    kunciTabel.forEach((kunci) => parameter.delete(kunci));
    Object.entries(ubah).forEach(([kunci, nilai]) => parameter.set(kunci, nilai));

    return `${jalur}?${parameter.toString()}`;
}

/** Nama baris laporan yang membuka transaksi penyusunnya di laporan yang sama (D-448). */
export default function TautanTelusur({ ubah, children }: { ubah: Record<string, string>; children: ReactNode }) {
    const { url } = usePage();

    return (
        <Link href={BuatAlamatTelusur(url, ubah)} className="break-words text-brand underline">
            {children}
        </Link>
    );
}
