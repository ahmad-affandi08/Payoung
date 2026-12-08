import LembarSlipGaji from '@/Komponen/Karyawan/LembarSlipGaji';
import type { PropsSlipGaji } from '@/Tipe/Karyawan';

/** Slip gaji milik karyawan sendiri dari halaman Absen berlogin (D-376). */
export default function HalamanSlipGajiSaya(props: PropsSlipGaji) {
    return <LembarSlipGaji {...props} />;
}
