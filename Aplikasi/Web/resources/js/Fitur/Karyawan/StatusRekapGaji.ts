import type { StatusRekapGaji } from '@/Tipe/Karyawan';

/** Warna label status rekap gaji (D-376): draf menunggu, disetujui netral, dibayar selesai. */
export function JenisStatusRekap(status: StatusRekapGaji): 'peringatan' | 'netral' | 'sukses' {
    return status === 'Dibayar' ? 'sukses' : status === 'Disetujui' ? 'netral' : 'peringatan';
}

/** Kalimat langkah berikutnya di bawah judul rincian rekap, menurut status dan izin menyetujui. */
export function KeteranganStatusRekap(status: StatusRekapGaji, bisaSetujui: boolean): string {
    switch (status) {
        case 'Draf':
            return bisaSetujui
                ? 'Draf. Periksa angka tiap karyawan, lalu setujui sebelum dibayar.'
                : 'Draf. Menunggu persetujuan Pemilik atau Admin sebelum dibayar.';
        case 'Disetujui':
            return 'Disetujui dan terkunci. Gaji siap dibayar.';
        default:
            return 'Sudah dibayar dan dicatat ke pembukuan.';
    }
}
