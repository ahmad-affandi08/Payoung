import { MapPinIcon, ScanFaceIcon, TriangleAlertIcon, WifiIcon, WifiOffIcon } from 'lucide-react';

import type { StatusMesin } from '@/Fitur/Absensi/MesinWajah';

/** Teks penanda kesiapan pemindai wajah untuk karyawan. */
function TeksMesin(mesin: StatusMesin): string {
    switch (mesin.Tahap) {
        case 'siap':
            return 'Pemindai wajah siap';
        case 'galat':
            return 'Pemindai gagal dimuat';
        case 'belum':
            return 'Pemindai wajah dicek';
        default:
            return `Menyiapkan pemindai ${String(mesin.Persen)}%`;
    }
}

/**
 * Kesiapan perangkat (internet, lokasi, pemindai wajah) sebagai tiga chip kecil di bawah tombol absen (D-370, dulu tiga
 * kartu + tiga langkah bernomor D-337). Teks selalu tampil, warna ikon hanya penegas.
 */
export default function PanelKesiapanAbsen({ daring, mesin }: { daring: boolean; mesin: StatusMesin }) {
    const kelas =
        'inline-flex items-center gap-1.5 rounded-full bg-permukaan-redup px-2.5 py-1 text-keterangan font-semibold text-teks-utama';

    return (
        <ul className="flex flex-wrap justify-center gap-1.5" aria-label="Kesiapan absen">
            <li className={kelas}>
                {daring ? (
                    <WifiIcon aria-hidden="true" className="size-3.5 text-sukses" />
                ) : (
                    <WifiOffIcon aria-hidden="true" className="size-3.5 text-bahaya" />
                )}
                {daring ? 'Internet siap' : 'Tanpa internet'}
            </li>
            <li className={kelas}>
                <MapPinIcon aria-hidden="true" className="size-3.5 text-brand" />
                Lokasi dicatat
            </li>
            <li className={kelas} role="status">
                {mesin.Tahap === 'galat' ? (
                    <TriangleAlertIcon aria-hidden="true" className="size-3.5 text-bahaya" />
                ) : (
                    <ScanFaceIcon
                        aria-hidden="true"
                        className={`size-3.5 ${mesin.Tahap === 'siap' ? 'text-sukses' : 'text-brand'}`}
                    />
                )}
                {TeksMesin(mesin)}
            </li>
        </ul>
    );
}
