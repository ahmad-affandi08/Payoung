import { PlusIcon, Trash2Icon } from 'lucide-react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import Tombol from '@/Komponen/Formulir/Tombol';
import { Button } from '@/Komponen/Ui/button';
import type { DasarTunjangan, SiklusGaji, TunjanganKaryawan } from '@/Tipe/Karyawan';

export const MAKS_TUNJANGAN = 10;

type PropsBidangTunjangan = {
    nilai: TunjanganKaryawan[];
    siklusGaji: SiklusGaji;
    saatBerubah: (nilai: TunjanganKaryawan[]) => void;
    /** Galat server berkunci `Tunjangan`, `Tunjangan.{i}.Nama`, dst. */
    galat: Record<string, string | undefined>;
};

/**
 * Tunjangan tetap karyawan (D-376): tunjangan jabatan per siklus gaji (ikut prorata bila mulai/berhenti di tengah
 * periode), atau uang makan/transport per hari masuk. Masuk otomatis ke rekap gaji berikutnya. Maks. 10 baris.
 */
export default function BidangTunjangan({ nilai, siklusGaji, saatBerubah, galat }: PropsBidangTunjangan) {
    const siklus = siklusGaji === 'Mingguan' ? 'minggu' : 'bulan';
    const Ubah = (i: number, ubah: Partial<TunjanganKaryawan>) =>
        saatBerubah(nilai.map((t, j) => (j === i ? { ...t, ...ubah } : t)));

    return (
        <fieldset className="flex flex-col gap-3">
            <legend className="text-label font-semibold text-teks-utama">Tunjangan tetap</legend>
            <p className="text-keterangan text-teks-sekunder">
                Masuk otomatis ke rekap gaji. Uang makan atau transport bisa dihitung per hari masuk.
            </p>
            {nilai.map((t, i) => (
                <div
                    key={i}
                    className="grid gap-3 rounded-panel border border-garis p-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end"
                >
                    <BidangTeks
                        label="Nama tunjangan"
                        nilai={t.Nama}
                        saatBerubah={(n) => Ubah(i, { Nama: n })}
                        galat={galat[`Tunjangan.${String(i)}.Nama`]}
                        maxLength={80}
                        required
                    />
                    <BidangPilihan
                        label="Dihitung"
                        nilai={t.Dasar}
                        opsi={[
                            { Nilai: 'Tetap', Label: `Per ${siklus}` },
                            { Nilai: 'PerHariMasuk', Label: 'Per hari masuk' },
                        ]}
                        saatBerubah={(n) =>
                            Ubah(i, { Dasar: (n === 'PerHariMasuk' ? 'PerHariMasuk' : 'Tetap') as DasarTunjangan })
                        }
                        galat={galat[`Tunjangan.${String(i)}.Dasar`]}
                    />
                    <BidangUang
                        label={t.Dasar === 'PerHariMasuk' ? 'Jumlah per hari' : `Jumlah per ${siklus}`}
                        nilai={t.Jumlah}
                        saatBerubah={(n) => Ubah(i, { Jumlah: n })}
                        galat={galat[`Tunjangan.${String(i)}.Jumlah`]}
                        required
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Hapus tunjangan ${t.Nama || String(i + 1)}`}
                        onClick={() => saatBerubah(nilai.filter((_, j) => j !== i))}
                        className="justify-self-end pointer-coarse:size-11"
                    >
                        <Trash2Icon aria-hidden className="size-4 text-bahaya" />
                    </Button>
                </div>
            ))}
            {galat.Tunjangan ? <p className="text-keterangan font-semibold text-bahaya">{galat.Tunjangan}</p> : null}
            {nilai.length < MAKS_TUNJANGAN ? (
                <div>
                    <Tombol
                        type="button"
                        varian="sekunder"
                        onClick={() => saatBerubah([...nilai, { Nama: '', Dasar: 'Tetap', Jumlah: '' }])}
                    >
                        <PlusIcon aria-hidden className="size-4" />
                        Tambah tunjangan
                    </Tombol>
                </div>
            ) : null}
        </fieldset>
    );
}
