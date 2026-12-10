import { AmbilTandaDesimal } from '@/Pustaka/HitungDesimal';
import type { BarisLabaRugi } from '@/Tipe/Akuntansi';

export type TampilanLabaRugi = 'ringkas' | 'akuntan';

const KUNCI_TAMPILAN = 'laba-rugi-tampilan';

/** Istilah pembukuan diganti kata pemilik usaha di tampilan ringkas. Baris laba tidak diganti. */
const ISTILAH_RINGKAS: Record<string, string> = {
    'Harga pokok penjualan': 'Modal barang yang terjual (HPP)',
    'Total HPP': 'Total modal barang terjual',
    Beban: 'Biaya usaha',
    'Total beban': 'Total biaya usaha',
};

/** Tampilan terakhir yang dipilih pengguna di peramban ini. Bawaan ringkas. */
export function BacaTampilanLabaRugi(): TampilanLabaRugi {
    try {
        return window.localStorage.getItem(KUNCI_TAMPILAN) === 'akuntan' ? 'akuntan' : 'ringkas';
    } catch {
        return 'ringkas';
    }
}

export function SimpanTampilanLabaRugi(tampilan: TampilanLabaRugi): void {
    try {
        window.localStorage.setItem(KUNCI_TAMPILAN, tampilan);
    } catch {
        // Pilihan tampilan hanya kemudahan, tidak wajib tersimpan.
    }
}

/**
 * D-394: tampilan ringkas laba rugi untuk pemilik usaha. Kode akun disembunyikan, akun yang nilainya nol di kedua
 * periode tidak ditampilkan, dan istilah pembukuan diganti kata sehari-hari. Angkanya tidak diubah sama sekali, jadi
 * tampilan akuntan dan ringkas selalu bertemu di total yang sama.
 */
export function SusunTampilanRingkas(baris: BarisLabaRugi[]): BarisLabaRugi[] {
    const akunTersisa = baris.filter(
        (b) =>
            b.Jenis === 'Akun' &&
            (AmbilTandaDesimal(b.Nilai ?? '0') !== 0 || AmbilTandaDesimal(b.NilaiSebelumnya ?? '0') !== 0),
    );
    const kelompokBerisi = new Set(akunTersisa.map((b) => b.Kelompok));

    return baris
        .filter((b) => {
            if (b.Jenis === 'Akun') {
                return akunTersisa.includes(b);
            }

            // Kepala dan jumlah kelompok yang semua akunnya nol tidak ditampilkan, baris laba selalu tampil.
            return b.Jenis === 'Laba' || kelompokBerisi.has(b.Kelompok);
        })
        .map((b) => ({ ...b, Kode: null, Label: ISTILAH_RINGKAS[b.Label] ?? b.Label }));
}
