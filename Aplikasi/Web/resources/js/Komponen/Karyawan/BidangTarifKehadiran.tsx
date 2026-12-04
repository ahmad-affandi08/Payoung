import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import { ToggleGroup, ToggleGroupItem } from '@/Komponen/Ui/toggle-group';
import type { DasarGaji, SatuanTarif, SiklusGaji } from '@/Tipe/Karyawan';

export type JenisTarifKehadiran = 'Lembur' | 'Terlambat' | 'TidakMasuk';

const judul: Record<JenisTarifKehadiran, string> = {
    Lembur: 'Tarif lembur per jam (opsional)',
    Terlambat: 'Potongan per menit terlambat (opsional)',
    TidakMasuk: 'Potongan per hari tidak masuk (opsional)',
};

/** Dasar upah sejam untuk tarif persen, sama dengan server (`PenghitungTarifKehadiran`). */
export function JelaskanUpahSejam(siklus: SiklusGaji, dasar: DasarGaji): string {
    if (dasar === 'PerHariMasuk') {
        return 'upah harian × 25 ÷ 173';
    }

    return siklus === 'Mingguan' ? 'gaji mingguan ÷ 40' : 'gaji bulanan ÷ 173';
}

export function SusunKeteranganTarif(jenis: JenisTarifKehadiran, satuan: SatuanTarif, upahSejam: string): string {
    if (satuan === 'Nominal') {
        return {
            Lembur: 'Dipakai rekap gaji untuk lembur yang tercatat dari absensi. Kosong = lembur tidak dibayar otomatis.',
            Terlambat: 'Kosong = keterlambatan tidak memotong gaji.',
            TidakMasuk: 'Untuk hari berjadwal tanpa absensi. Kosong = tidak memotong gaji.',
        }[jenis];
    }

    return {
        Lembur: `Persen dari upah sejam (${upahSejam}). Contoh: 150 berarti 1,5 kali upah sejam.`,
        Terlambat: `Persen dari upah per menit (upah sejam ÷ 60, ${upahSejam}). 100 = dipotong sebesar upah selama terlambat.`,
        TidakMasuk:
            'Persen dari upah sehari (gaji pokok ÷ hari berjadwal di periode rekap). 100 = sehari tidak dibayar.',
    }[jenis];
}

/** Persen dari pengguna: koma jadi titik, hanya angka, maks. 4 digit bulat dan 2 desimal. */
export function BersihkanMasukanPersen(teks: string): string {
    const bersih = teks.replace(',', '.').replace(/[^\d.]/g, '');
    const [bulat = '', ...sisa] = bersih.split('.');

    return sisa.length === 0 ? bulat.slice(0, 4) : `${bulat.slice(0, 4)}.${sisa.join('').slice(0, 2)}`;
}

type PropsBidangTarifKehadiran = {
    jenis: JenisTarifKehadiran;
    satuan: SatuanTarif;
    nilai: string;
    siklusGaji: SiklusGaji;
    dasarGaji: DasarGaji;
    saatBerubah: (nilai: string) => void;
    /** Ganti satuan mengosongkan nilai: Rp 15.000 tidak berarti 15.000%. */
    saatBerubahSatuan: (satuan: SatuanTarif) => void;
    galat?: string | undefined;
};

/**
 * Tarif lembur atau potongan kehadiran karyawan dalam rupiah atau persen dari upah (F-18, D-358). Pilihan Rp/% ada di
 * baris judul, isiannya berganti antara isian Rupiah dan isian persen.
 */
export default function BidangTarifKehadiran({
    jenis,
    satuan,
    nilai,
    siklusGaji,
    dasarGaji,
    saatBerubah,
    saatBerubahSatuan,
    galat,
}: PropsBidangTarifKehadiran) {
    const label = judul[jenis];
    const keterangan = SusunKeteranganTarif(jenis, satuan, JelaskanUpahSejam(siklusGaji, dasarGaji));

    return (
        <div className="flex flex-col gap-1">
            <div className="flex items-center justify-between gap-2">
                <span aria-hidden="true" className="text-label font-semibold text-teks-utama">
                    {label}
                </span>
                <ToggleGroup
                    type="single"
                    variant="outline"
                    size="sm"
                    value={satuan}
                    onValueChange={(baru) =>
                        baru === 'Nominal' || baru === 'Persen' ? saatBerubahSatuan(baru) : undefined
                    }
                    aria-label={`Satuan ${label.replace(' (opsional)', '').toLowerCase()}`}
                    className="shrink-0"
                >
                    <ToggleGroupItem value="Nominal" aria-label="Rupiah" className="px-3">
                        Rp
                    </ToggleGroupItem>
                    <ToggleGroupItem value="Persen" aria-label="Persen" className="px-3">
                        %
                    </ToggleGroupItem>
                </ToggleGroup>
            </div>
            {satuan === 'Persen' ? (
                <BidangTeks
                    label={`${label.replace(' (opsional)', '')} dalam persen`}
                    labelTersembunyi
                    nilai={nilai}
                    saatBerubah={(teks) => saatBerubah(BersihkanMasukanPersen(teks))}
                    inputMode="decimal"
                    keterangan={keterangan}
                    galat={galat}
                />
            ) : (
                <BidangUang
                    label={label}
                    labelTersembunyi
                    nilai={nilai}
                    saatBerubah={saatBerubah}
                    keterangan={keterangan}
                    galat={galat}
                />
            )}
        </div>
    );
}
