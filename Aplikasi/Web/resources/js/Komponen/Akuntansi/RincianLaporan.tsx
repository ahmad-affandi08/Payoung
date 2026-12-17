import { Link } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';

import Tombol from '@/Komponen/Formulir/Tombol';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import { KunciKueri } from '@/Pustaka/KunciKueri';
import type {
    HasilRincianLaporan,
    SasaranRincianAkun,
    SasaranRincianLaporan,
    SaringLaporanKeuangan,
} from '@/Tipe/Akuntansi';

const alamat = '/kelola/akuntansi/laporan/rincian';
const alamatUang = '/kelola/laporan/pemasukan-pengeluaran/rincian';

/** Id baris laporan (`Akun|uuid`, `Sumber|jenis`) menjadi sasaran rincian, atau null bila barisnya tidak bisa dirinci. */
export function SasaranDariBaris(id: string, jenis: SasaranRincianAkun['jenis']): SasaranRincianAkun | null {
    const [tipe, nilai] = id.split('|');

    if (jenis === 'akun') {
        return tipe === 'Akun' && nilai ? { jenis, id: nilai } : null;
    }

    return (tipe === 'Akun' || tipe === 'Sumber') && nilai ? { jenis, id } : null;
}

/** Nama baris yang bisa diklik untuk membuka rincian transaksinya. */
export function TombolRincian({
    label,
    saatKlik,
    className,
}: {
    label: string;
    saatKlik: () => void;
    className?: string;
}) {
    return (
        <button
            type="button"
            className={`rounded-sm text-left underline decoration-dotted underline-offset-4 ${className ?? ''}`}
            aria-label={`Lihat transaksi: ${label}`}
            onClick={saatKlik}
        >
            {label}
        </button>
    );
}

function BuatQuery(sasaran: SasaranRincianLaporan, saring: SaringLaporanKeuangan): URLSearchParams {
    const query = new URLSearchParams({ dari: saring.Dari, sampai: saring.Sampai });

    if (sasaran.jenis === 'uang') {
        query.set('arah', sasaran.arah);
        query.set('kelompok', sasaran.kelompok);
        query.set('label', sasaran.label);
    } else {
        query.set(sasaran.jenis === 'akun' ? 'akun' : 'arus', sasaran.id);
    }

    if (saring.Outlet !== '') {
        query.set('outlet', saring.Outlet);
    }

    return query;
}

async function AmbilRincian(query: URLSearchParams, uang: boolean): Promise<HasilRincianLaporan> {
    const respons = await fetch(`${uang ? alamatUang : alamat}?${query.toString()}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    });

    if (!respons.ok) {
        throw new Error(`Rincian gagal dimuat (${String(respons.status)})`);
    }

    return (await respons.json()) as HasilRincianLaporan;
}

function Rentang(dari: string, sampai: string): string {
    return dari === sampai ? FormatTanggal(dari) : `${FormatTanggal(dari)} sampai ${FormatTanggal(sampai)}`;
}

type PropsRincianLaporan = {
    /** Nama angka yang dirinci, misalnya "Beban listrik dan air". */
    judul: string;
    sasaran: SasaranRincianLaporan;
    saring: SaringLaporanKeuangan;
    /** Kalimat tambahan di bawah judul, misalnya bahwa neraca menampilkan perubahan, bukan seluruh saldo. */
    catatan?: string;
    saatTutup: () => void;
};

/**
 * Dialog "transaksi apa saja di balik angka ini" untuk laba rugi, neraca, dan arus kas. Bahasanya bahasa pemilik usaha
 * (tanggal, keterangan, jumlah), bukan debit dan kredit. Datanya sama dengan buku besar dan arus kas, jadi totalnya
 * selalu cocok dengan angka di laporan.
 */
export default function RincianLaporan({ judul, sasaran, saring, catatan, saatTutup }: PropsRincianLaporan) {
    const query = BuatQuery(sasaran, saring);
    const hasil = useQuery({
        queryKey: KunciKueri.Laporan('rincian', Object.fromEntries(query)),
        queryFn: () => AmbilRincian(query, sasaran.jenis === 'uang'),
        staleTime: 30_000,
    });
    const data = hasil.data;
    const arus = sasaran.jenis !== 'akun';
    const uang = sasaran.jenis === 'uang';
    const keluar = data?.Total.startsWith('-') ?? false;
    const adaMinus = data?.Baris.some((b) => b.Jumlah.startsWith('-')) ?? false;

    return (
        <DialogFormulir
            judul={judul}
            keterangan={
                <>
                    <span>Periode {Rentang(saring.Dari, saring.Sampai)}.</span>
                    {catatan ? <span>{catatan}</span> : null}
                </>
            }
            lebar="lebar"
            saatTutup={saatTutup}
        >
            {hasil.isPending ? <p className="text-isi text-teks-sekunder">Memuat rincian…</p> : null}
            {hasil.isError ? (
                <p className="text-isi text-bahaya" role="alert">
                    Rincian belum bisa dimuat. Tutup lalu coba klik lagi.
                </p>
            ) : null}
            {data !== undefined && data.Baris.length === 0 ? (
                <p className="text-isi text-teks-sekunder">Tidak ada transaksi pada periode ini.</p>
            ) : null}
            {data !== undefined && data.Baris.length > 0 ? (
                <>
                    <p className="text-isi text-teks-utama">
                        {uang ? (keluar ? 'Uang keluar' : 'Uang masuk') : arus ? 'Uang bersih' : 'Totalnya'}{' '}
                        <strong>{FormatRupiah(uang && keluar ? data.Total.slice(1) : data.Total)}</strong> dari{' '}
                        {String(data.Jumlah)} transaksi.
                    </p>
                    <ul className="flex flex-col divide-y divide-garis" aria-label={`Transaksi ${judul}`}>
                        {data.Baris.map((b, i) => (
                            <li
                                key={`${b.UuidJurnal}-${String(i)}`}
                                className="flex items-start justify-between gap-4 py-3"
                            >
                                <span className="flex min-w-0 flex-col gap-1">
                                    <span className="text-keterangan text-teks-sekunder">
                                        {FormatTanggal(b.Tanggal)}
                                    </span>
                                    <span className="break-words text-teks-utama">{b.Keterangan}</span>
                                    <span className="text-keterangan text-teks-sekunder">
                                        {b.LabelSumber}
                                        {b.NomorSumber ? ' | ' : ''}
                                        {b.NomorSumber && b.TautanSumber ? (
                                            <Link
                                                href={b.TautanSumber}
                                                className="font-semibold text-brand underline underline-offset-2"
                                            >
                                                {b.NomorSumber}
                                            </Link>
                                        ) : (
                                            b.NomorSumber
                                        )}
                                    </span>
                                </span>
                                <span className="flex shrink-0 flex-col items-end gap-1 font-semibold text-teks-utama tabular-nums">
                                    {FormatRupiah(b.Jumlah)}
                                    {arus ? (
                                        <LabelStatus
                                            jenis={b.Jumlah.startsWith('-') ? 'bahaya' : 'sukses'}
                                            teks={b.Jumlah.startsWith('-') ? 'Uang keluar' : 'Uang masuk'}
                                        />
                                    ) : null}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {adaMinus && !arus ? (
                        <p className="text-keterangan text-teks-sekunder">
                            Tanda minus berarti pengurang, misalnya retur atau pembatalan.
                        </p>
                    ) : null}
                    {data.Terpotong ? (
                        <p className="text-keterangan text-teks-sekunder">
                            Menampilkan {String(data.Baris.length)} dari {String(data.Jumlah)} transaksi pertama.
                            {sasaran.jenis === 'akun' ? ' Untuk semuanya, buka buku besar akun ini.' : ''}
                        </p>
                    ) : null}
                </>
            ) : null}
            <DialogFooter className="sm:justify-start">
                <Tombol varian="sekunder" onClick={saatTutup}>
                    Tutup
                </Tombol>
                {sasaran.jenis === 'akun' ? (
                    <Link
                        href={`/kelola/akuntansi/laporan/buku-besar?${new URLSearchParams({ akun: sasaran.id, dari: saring.Dari, sampai: saring.Sampai, ...(saring.Outlet ? { outlet: saring.Outlet } : {}) }).toString()}`}
                        className="inline-flex items-center text-label font-semibold text-brand underline underline-offset-2"
                    >
                        Buka di buku besar
                    </Link>
                ) : null}
            </DialogFooter>
        </DialogFormulir>
    );
}
