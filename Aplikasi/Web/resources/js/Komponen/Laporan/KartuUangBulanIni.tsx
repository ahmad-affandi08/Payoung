import { Link } from '@inertiajs/react';

import Panel from '@/Komponen/Kelola/Panel';
import { Button } from '@/Komponen/Ui/button';
import { FormatPersen, FormatRupiah } from '@/Pustaka/Format';
import { AmbilTandaDesimal } from '@/Pustaka/HitungDesimal';
import { FrasaPembanding } from '@/Pustaka/PeriodeLaporan';
import type { UangBulanIni } from '@/Tipe/Laporan';

/** "naik 12,5% dari bulan lalu" atau null bila belum ada pembanding atau tidak berubah. */
function TeksPerubahan(persen: string | null, pembanding: string): string | null {
    if (persen === null || AmbilTandaDesimal(persen) === 0) {
        return null;
    }

    const turun = persen.startsWith('-');

    return `${turun ? 'turun' : 'naik'} ${FormatPersen(turun ? persen.slice(1) : persen)}% ${FrasaPembanding(pembanding)}`;
}

function Pendamping({ judul, nilai }: { judul: string; nilai: string }) {
    return (
        <div className="flex min-w-0 flex-col gap-0.5">
            <p className="text-keterangan text-teks-sekunder">{judul}</p>
            <p className="text-isi font-semibold text-teks-utama tabular-nums wrap-anywhere">{FormatRupiah(nilai)}</p>
        </div>
    );
}

/**
 * D-394: jawaban pemilik atas "uang saya bulan ini bagaimana" tanpa membuka laporan. Angkanya dari laporan
 * Pemasukan & Pengeluaran yang sama (basis kas, tanpa HPP): uang masuk, uang keluar, selisihnya, dan uang yang
 * sekarang ada di kas dan bank. Kalimat penjelas hanya muncul bila ada perubahan yang berarti.
 */
export default function KartuUangBulanIni({ data }: { data: UangBulanIni }) {
    const perubahan = TeksPerubahan(data.PerubahanSelisih, data.Pembanding);
    const tanggung = [
        { judul: 'Piutang', nilai: data.Piutang },
        { judul: 'Hutang', nilai: data.Hutang },
        { judul: 'Dana menunggu cair', nilai: data.MenungguCair },
    ].filter((b) => AmbilTandaDesimal(b.nilai) !== 0);

    return (
        <Panel
            tingkat="h2"
            judul="Uang bulan ini"
            aksi={
                <Button asChild variant="link" className="h-auto p-0 text-label font-semibold">
                    <Link href={`/kelola/laporan/pemasukan-pengeluaran?Dari=${data.Dari}&Sampai=${data.Sampai}`}>
                        Lihat rinciannya
                    </Link>
                </Button>
            }
        >
            <div className="flex flex-col gap-1">
                <p className="text-label text-teks-sekunder">Selisih uang masuk dan keluar</p>
                <p className="text-tampilan font-semibold text-teks-utama tabular-nums wrap-anywhere">
                    {FormatRupiah(data.Selisih)}
                </p>
                {perubahan ? <p className="text-keterangan text-teks-sekunder">{perubahan}</p> : null}
            </div>
            <div className="grid grid-cols-1 gap-3 border-t border-garis pt-3 sm:grid-cols-3">
                <Pendamping judul="Uang masuk" nilai={data.Masuk} />
                <Pendamping judul="Uang keluar" nilai={data.Keluar} />
                <Pendamping judul="Uang di kas dan bank sekarang" nilai={data.UangDiKasBank} />
            </div>
            {data.Penjelasan.length > 0 ? (
                <ul className="flex flex-col gap-1 border-t border-garis pt-3 text-isi text-teks-utama">
                    {data.Penjelasan.map((kalimat) => (
                        <li key={kalimat}>{kalimat}</li>
                    ))}
                </ul>
            ) : null}
            {tanggung.length > 0 ? (
                <p className="border-t border-garis pt-3 text-keterangan text-teks-sekunder">
                    {tanggung.map((b) => `${b.judul} ${FormatRupiah(b.nilai)}`).join(' | ')}
                </p>
            ) : null}
        </Panel>
    );
}
