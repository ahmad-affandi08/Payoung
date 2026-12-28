import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { cn } from '@/Komponen/Ui/utils';
import { FormatJam, formatBulan, formatHari, formatHariSingkat, SelisihDetik } from '@/Fitur/Absensi/FormatAbsensi';
import { kelasKartu } from '@/Fitur/Absensi/GayaAbsen';
import { TanggalWib } from '@/Fitur/Absensi/LogikaHariIni';
import { FormatDurasi, FormatTanggalWaktu } from '@/Pustaka/FormatWaktu';
import type { RiwayatAbsenSaya } from '@/Tipe/Karyawan';

/** Foto absen sendiri, hanya bila toko menyimpan foto bukti. */
function FotoAbsen({ alamat, label }: { alamat: string; label: string }) {
    return (
        <a
            href={alamat}
            target="_blank"
            rel="noreferrer"
            aria-label={label}
            className="rounded-lg focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
        >
            <img src={alamat} alt="" loading="lazy" className="h-12 w-10 rounded-lg bg-permukaan-redup object-cover" />
        </a>
    );
}

/** Baris absen di tab Riwayat (D-180, D-459): tanggal, jam, lama kerja atau catatannya, dan foto masuk/pulang. */
export default function GarisWaktuRiwayat({
    riwayat,
    sekarang,
    alamatDasar,
    terlambat,
}: {
    riwayat: RiwayatAbsenSaya[];
    sekarang: Date;
    alamatDasar: string;
    /** Menit terlambat per tanggal (`TTTT-BB-HH`). */
    terlambat: Map<string, number>;
}) {
    return (
        <ul className="flex flex-col gap-2.5" aria-label="Daftar absen">
            {riwayat.map((baris) => {
                const masuk = new Date(baris.MasukPada);
                const keluar = baris.KeluarPada === null ? null : new Date(baris.KeluarPada);
                // D-250: keluar di hari kalender lain tampil dengan tanggalnya, supaya catatan yang melintasi hari tidak
                // terlihat seperti shift biasa.
                const keluarHariLain = keluar !== null && TanggalWib(keluar) !== TanggalWib(masuk);
                const menitTerlambat = terlambat.get(TanggalWib(masuk)) ?? 0;

                return (
                    <li key={baris.MasukPada} className={cn('flex items-center gap-3 p-3', kelasKartu)}>
                        <span className="flex w-10 shrink-0 flex-col items-center" aria-hidden="true">
                            <span className="text-judul leading-tight font-bold text-teks-utama tabular-nums">
                                {formatHari.format(masuk)}
                            </span>
                            <span className="text-keterangan text-teks-sekunder">
                                {formatHariSingkat.format(masuk)}
                            </span>
                        </span>
                        <span className="flex min-w-0 flex-1 flex-col items-start gap-0.5">
                            <span className="text-isi font-semibold text-teks-utama tabular-nums">
                                {FormatJam(baris.MasukPada)}
                                {keluar
                                    ? ` – ${keluarHariLain ? `${formatHari.format(keluar)} ${formatBulan.format(keluar)} ` : ''}${FormatJam(baris.KeluarPada as string)}`
                                    : ' – …'}
                                <span className="sr-only"> ({FormatTanggalWaktu(baris.MasukPada)})</span>
                            </span>
                            <span className="flex flex-wrap gap-x-2 text-keterangan text-teks-sekunder">
                                <span className="tabular-nums">
                                    {FormatDurasi(SelisihDetik(baris.MasukPada, keluar ?? sekarang))}
                                </span>
                                {baris.KeluarOtomatis ? (
                                    <span>Lupa absen pulang</span>
                                ) : keluar ? (
                                    <span className="sr-only">Selesai</span>
                                ) : (
                                    <span>Belum absen pulang</span>
                                )}
                                {menitTerlambat > 0 ? (
                                    <span className="font-semibold text-peringatan">
                                        Terlambat {menitTerlambat} menit
                                    </span>
                                ) : null}
                            </span>
                            {baris.NamaOutlet ? (
                                <span className="w-full truncate text-keterangan text-teks-sekunder">
                                    {baris.NamaOutlet}
                                </span>
                            ) : null}
                            {baris.KeluarOtomatis ? (
                                <LabelStatus jenis="peringatan" teks="Ditutup otomatis" />
                            ) : baris.PerluDicek ? (
                                <LabelStatus jenis="peringatan" teks="Perlu dicek" />
                            ) : null}
                        </span>
                        {baris.FotoMasuk || baris.FotoKeluar ? (
                            <span className="flex shrink-0 gap-1">
                                {baris.FotoMasuk ? (
                                    <FotoAbsen
                                        alamat={`${alamatDasar}/foto/${baris.Uuid ?? ''}/masuk`}
                                        label="Foto absen masuk"
                                    />
                                ) : null}
                                {baris.FotoKeluar ? (
                                    <FotoAbsen
                                        alamat={`${alamatDasar}/foto/${baris.Uuid ?? ''}/keluar`}
                                        label="Foto absen pulang"
                                    />
                                ) : null}
                            </span>
                        ) : null}
                    </li>
                );
            })}
        </ul>
    );
}
