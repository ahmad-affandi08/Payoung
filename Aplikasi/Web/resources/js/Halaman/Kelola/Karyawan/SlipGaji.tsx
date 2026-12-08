import LembarSlipGaji from '@/Komponen/Karyawan/LembarSlipGaji';
import type { PropsSlipGaji } from '@/Tipe/Karyawan';

/** Slip gaji dari rekap (back-office, F-18 v3.35): satu atau semua karyawan, untuk dicetak atau disimpan PDF. */
export default function HalamanSlipGaji(props: PropsSlipGaji) {
    return <LembarSlipGaji {...props} />;
}
