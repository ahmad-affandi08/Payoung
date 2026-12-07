import { useId } from 'react';

import { GalatBidang } from '@/Komponen/Formulir/BagianBidang';
import { ToggleGroup, ToggleGroupItem } from '@/Komponen/Ui/toggle-group';

/** Hari dalam seminggu, nilai = hari ke (1 = Senin … 7 = Minggu), sama dengan server. */
export const PilihanHariLibur = [
    { Nilai: 1, Pendek: 'Sen', Panjang: 'Senin' },
    { Nilai: 2, Pendek: 'Sel', Panjang: 'Selasa' },
    { Nilai: 3, Pendek: 'Rab', Panjang: 'Rabu' },
    { Nilai: 4, Pendek: 'Kam', Panjang: 'Kamis' },
    { Nilai: 5, Pendek: 'Jum', Panjang: 'Jumat' },
    { Nilai: 6, Pendek: 'Sab', Panjang: 'Sabtu' },
    { Nilai: 7, Pendek: 'Min', Panjang: 'Minggu' },
] as const;

/** `[1, 7]` → `Senin dan Minggu`, `[]` → `Tanpa libur tetap`. */
export function SusunKalimatHariLibur(hari: number[]): string {
    const nama = PilihanHariLibur.filter((h) => hari.includes(h.Nilai)).map((h) => h.Panjang);

    if (nama.length === 0) {
        return 'Tanpa libur tetap';
    }

    return nama.length === 1 ? (nama[0] ?? '') : `${nama.slice(0, -1).join(', ')} dan ${nama[nama.length - 1]}`;
}

type Props = {
    nilai: number[];
    saatBerubah: (hari: number[]) => void;
    galat?: string | undefined;
    disabled?: boolean;
};

/**
 * Hari libur tetap karyawan (F-18, D-369): tujuh tombol hari yang bisa dipilih lebih dari satu. Susun otomatis dan isi
 * massal tidak mengisi hari ini, dan kisi jadwal menandainya "Libur tetap". Paling banyak 6 hari.
 */
export default function BidangHariLibur({ nilai, saatBerubah, galat, disabled = false }: Props) {
    const id = useId();

    return (
        <div className="flex flex-col gap-1" role="group" aria-labelledby={`${id}-label`}>
            <span id={`${id}-label`} className="text-label font-semibold text-teks-utama">
                Hari libur tetap (opsional)
            </span>
            <ToggleGroup
                type="multiple"
                variant="outline"
                size="sm"
                value={nilai.map(String)}
                disabled={disabled}
                onValueChange={(baru) => {
                    const hari = baru.map(Number).sort((a, b) => a - b);

                    if (hari.length <= 6) {
                        saatBerubah(hari);
                    }
                }}
                aria-describedby={`${id}-keterangan`}
                className="flex w-full flex-wrap justify-start"
            >
                {PilihanHariLibur.map((h) => (
                    <ToggleGroupItem
                        key={h.Nilai}
                        value={String(h.Nilai)}
                        aria-label={h.Panjang}
                        className="min-w-11 flex-1 px-2 pointer-coarse:h-11"
                    >
                        {h.Pendek}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
            <p id={`${id}-keterangan`} className="text-keterangan text-teks-sekunder">
                {nilai.length === 0
                    ? 'Susun otomatis dan isi massal tidak akan menjadwalkannya di hari libur ini.'
                    : `Libur setiap ${SusunKalimatHariLibur(nilai)}. Susun otomatis dan isi massal melewatinya.`}
            </p>
            {galat ? <GalatBidang id={`${id}-galat`}>{galat}</GalatBidang> : null}
        </div>
    );
}
