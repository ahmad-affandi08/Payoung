import { cn } from '@/Komponen/Ui/utils';

/** Pilihan berjajar satu baris di halaman Absen (Bulan | Daftar, Masuk | Pulang). `gelap` = di atas kepala berwarna. */
export default function PilihSegmen<T extends string>({
    label,
    opsi,
    nilai,
    saatPilih,
    gelap = false,
}: {
    label: string;
    opsi: { Nilai: T; Label: string }[];
    nilai: T;
    saatPilih: (nilai: T) => void;
    gelap?: boolean;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className={cn(
                'grid auto-cols-fr grid-flow-col rounded-full p-1',
                gelap ? 'bg-brand-gelap/60' : 'bg-permukaan-redup',
            )}
        >
            {opsi.map((o) => (
                <button
                    key={o.Nilai}
                    type="button"
                    aria-pressed={nilai === o.Nilai}
                    onClick={() => saatPilih(o.Nilai)}
                    className={cn(
                        'h-9 rounded-full px-4 text-label font-semibold focus-visible:ring-2 focus-visible:ring-aksen focus-visible:outline-none pointer-coarse:h-11',
                        nilai === o.Nilai
                            ? 'bg-permukaan text-brand-gelap shadow-sm'
                            : gelap
                              ? 'text-permukaan'
                              : 'text-teks-sekunder',
                    )}
                >
                    {o.Label}
                </button>
            ))}
        </div>
    );
}
