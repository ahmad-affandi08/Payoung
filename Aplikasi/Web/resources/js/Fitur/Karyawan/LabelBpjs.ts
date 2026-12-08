import type { ProgramBpjs, TarifBpjsProgram } from '@/Tipe/Karyawan';

/** Nama program BPJS untuk orang (D-380). */
export const LabelProgramBpjs: Record<ProgramBpjs, string> = {
    Kesehatan: 'BPJS Kesehatan',
    Jht: 'JHT',
    Jp: 'JP',
    Jkk: 'JKK',
    Jkm: 'JKM',
    DitanggungUsaha: 'Kekurangan ditanggung usaha',
};

/** "4" atau "3.700000" → "3,7%". */
export function FormatPersen(persen: string): string {
    const angka = persen.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');

    return `${angka.replace('.', ',')}%`;
}

/** Kalimat tarif satu program: "Usaha 4% + karyawan 1%, upah maks Rp 12.000.000". */
export function KalimatTarif(t: TarifBpjsProgram, rupiah: (n: string) => string): string {
    const bagian =
        t.PersenPekerja.replace(/[0.]/g, '') === ''
            ? `Usaha ${FormatPersen(t.PersenPemberiKerja)}`
            : `Usaha ${FormatPersen(t.PersenPemberiKerja)} + karyawan ${FormatPersen(t.PersenPekerja)}`;

    return t.BatasUpah === null ? bagian : `${bagian}, upah maks ${rupiah(t.BatasUpah)}`;
}
