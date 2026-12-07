import { cn } from '@/Komponen/Ui/utils';
import { FormatMenitRingkas, SusunHariMinggu, type KeadaanHari } from '@/Fitur/Absensi/LogikaHariIni';
import type { MingguIniAbsen } from '@/Tipe/Karyawan';

const kelasHari: Record<KeadaanHari, string> = {
    hadir: 'bg-sukses-lembut text-sukses',
    'hari-ini': 'bg-brand-gelap text-permukaan',
    libur: 'border border-dashed border-garis-input bg-permukaan text-teks-sekunder',
    terjadwal: 'bg-brand-lembut text-teks-utama',
    kosong: 'bg-permukaan-redup text-teks-sekunder',
};

const labelKeadaan: Record<KeadaanHari, string> = {
    hadir: 'hadir',
    'hari-ini': 'hari ini',
    libur: 'libur tetap',
    terjadwal: 'berjadwal',
    kosong: 'tanpa jadwal',
};

/** Minggu ini sekilas (D-370): tujuh hari berkeadaan, jam kerja minggu ini, dan jumlah hari hadir. */
export default function KartuMingguIni({ minggu, hariIni }: { minggu: MingguIniAbsen; hariIni: string }) {
    const hari = SusunHariMinggu(minggu, hariIni);

    return (
        <section
            className="flex flex-col gap-3 rounded-panel border border-garis bg-permukaan p-4"
            aria-labelledby="judul-minggu-ini"
        >
            <div className="flex items-baseline justify-between gap-2">
                <h2 id="judul-minggu-ini" className="text-subjudul font-semibold text-teks-utama">
                    Minggu ini
                </h2>
                <p className="text-keterangan text-teks-sekunder tabular-nums">
                    {FormatMenitRingkas(minggu.Menit)} | hadir {minggu.Hadir.length} hari
                </p>
            </div>
            <ol className="grid grid-cols-7 gap-1 text-center">
                {hari.map((h) => (
                    <li key={h.Tanggal} className="flex flex-col items-center gap-1">
                        <span
                            className={cn(
                                'grid size-8 place-items-center rounded-full text-label font-semibold tabular-nums',
                                kelasHari[h.Keadaan],
                            )}
                            aria-label={`${h.Label} ${h.Angka}, ${labelKeadaan[h.Keadaan]}`}
                        >
                            {h.Angka}
                        </span>
                        <span aria-hidden="true" className="text-keterangan text-teks-sekunder">
                            {h.Label}
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}
