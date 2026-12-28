import type { StatusMesin } from '@/Fitur/Absensi/MesinWajah';

/**
 * Kesiapan pemindai wajah di bawah tombol absen (D-370, D-459): hanya tampil selama belum siap atau gagal dimuat.
 * Tanpa internet sudah dijelaskan spanduk di atas halaman.
 */
export default function PanelKesiapanAbsen({ daring, mesin }: { daring: boolean; mesin: StatusMesin }) {
    if (!daring || mesin.Tahap === 'siap' || mesin.Tahap === 'belum') {
        return null;
    }

    return (
        <p role="status" className="text-center text-keterangan text-teks-sekunder tabular-nums">
            {mesin.Tahap === 'galat' ? 'Pemindai gagal dimuat' : `Menyiapkan pemindai ${String(mesin.Persen)}%`}
        </p>
    );
}
