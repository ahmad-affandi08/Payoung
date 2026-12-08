import LembarSlipGaji from '@/Komponen/Karyawan/LembarSlipGaji';
import type { PropsSlipGaji } from '@/Tipe/Karyawan';

/** Slip gaji milik pemegang tautan absen pribadi (D-376). */
export default function HalamanSlipGajiTautan(props: PropsSlipGaji) {
    return <LembarSlipGaji {...props} />;
}
