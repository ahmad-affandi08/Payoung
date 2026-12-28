import IkonMenuAbsen, { type NamaIkonAbsen } from '@/Komponen/Absensi/IkonMenuAbsen';

export type ButirMenuAbsen = { Ikon: NamaIkonAbsen; Label: string; saatBuka: () => void };

/** Menu bergambar empat kolom di Beranda halaman Absen (D-459). */
export default function MenuAbsen({ butir }: { butir: ButirMenuAbsen[] }) {
    return (
        <ul className="grid grid-cols-4 gap-y-3 pt-2" aria-label="Menu cepat">
            {butir.map((b) => (
                <li key={b.Label}>
                    <button
                        type="button"
                        onClick={b.saatBuka}
                        className="flex w-full flex-col items-center gap-1.5 rounded-2xl px-1 py-1.5 text-center text-keterangan text-teks-utama transition-transform duration-150 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none active:scale-95"
                    >
                        <IkonMenuAbsen nama={b.Ikon} />
                        {b.Label}
                    </button>
                </li>
            ))}
        </ul>
    );
}
