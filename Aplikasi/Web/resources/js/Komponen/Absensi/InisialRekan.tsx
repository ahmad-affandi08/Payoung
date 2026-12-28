import { AmbilInisial } from '@/Fitur/Absensi/LogikaHariIni';

const NamaDepan = (nama: string): string => nama.trim().split(/\s+/)[0] ?? nama;

/** `Dewi`, `Dewi dan Yoga`, `Dewi, Yoga, dan 2 lainnya`. */
export function TulisNamaRekan(nama: string[]): string {
    const depan = nama.map(NamaDepan);

    return depan.length <= 2
        ? depan.join(' dan ')
        : `${depan.slice(0, 2).join(', ')}, dan ${String(depan.length - 2)} lainnya`;
}

/** Rekan satu shift sebagai inisial bertumpuk (paling banyak tiga). Dekoratif, namanya ditulis di sebelahnya. */
export default function InisialRekan({ nama }: { nama: string[] }) {
    return (
        <span aria-hidden="true" className="flex shrink-0 -space-x-2">
            {nama.slice(0, 3).map((n, i) => (
                <span
                    key={n}
                    className={`grid size-7 place-items-center rounded-full border-2 border-permukaan text-keterangan font-semibold text-brand-gelap ${
                        i % 2 === 0 ? 'bg-aksen-lembut' : 'bg-brand-lembut-sorot'
                    }`}
                >
                    {AmbilInisial(n).slice(0, 1)}
                </span>
            ))}
        </span>
    );
}
