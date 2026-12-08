import DaftarSlipGaji from '@/Komponen/Absensi/DaftarSlipGaji';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { SlipGajiSaya } from '@/Tipe/Karyawan';

type PropsSlipGajiSaya = { NamaKaryawan: string; Slip: SlipGajiSaya[] };

/**
 * Slip gaji milik sendiri dari menu akun (F-18, D-379), untuk karyawan berakun yang tidak memakai halaman Absen. Hanya
 * gaji yang sudah dibayar, terbaru di atas. Tiap baris membuka slip yang bisa dicetak atau disimpan PDF.
 */
export default function HalamanSlipGajiSaya({ NamaKaryawan, Slip }: PropsSlipGajiSaya) {
    return (
        <TataLetakAplikasi judul="Slip gaji saya">
            <p className="text-isi text-teks-sekunder">Slip gaji {NamaKaryawan} yang sudah dibayar.</p>
            <DaftarSlipGaji slip={Slip} alamatSlip="/kelola/slip-gaji" />
        </TataLetakAplikasi>
    );
}
