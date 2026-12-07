import { useId } from 'react';

import { GabungDijelaskanOleh, GalatBidang } from '@/Komponen/Formulir/BagianBidang';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/Komponen/Ui/input-group';
import { Label } from '@/Komponen/Ui/label';
import { RadioGroup, RadioGroupItem } from '@/Komponen/Ui/radio-group';
import { Switch } from '@/Komponen/Ui/switch';
import { cn } from '@/Komponen/Ui/utils';
import { FormatRupiah } from '@/Pustaka/Format';
import { BulatkanDesimal, CekDesimalValid, KalikanDesimal } from '@/Pustaka/HitungDesimal';

export type KunciAturanJadwal =
    | 'BatasJamMingguan'
    | 'JedaIstirahatMinimalJam'
    | 'LiburMinimalPerMinggu'
    | 'TargetPersenBiayaStaf'
    | 'TransaksiPerStafPerJam';

/** Nilai yang langsung terisi saat aturan dinyalakan (sama dengan bawaan server untuk dua aturan pertama). */
export const NilaiAwalAturanJadwal: Record<KunciAturanJadwal, string> = {
    BatasJamMingguan: '40',
    JedaIstirahatMinimalJam: '8',
    LiburMinimalPerMinggu: '1',
    TargetPersenBiayaStaf: '25',
    TransaksiPerStafPerJam: '15',
};

/**
 * Kalimat contoh dampak aturan dari angka yang sedang diisi (D-361 v2), supaya pemilik toko langsung paham akibatnya.
 * Kosong bila angkanya belum sah. Uang dihitung dengan desimal BigInt, tidak pernah float.
 */
export function SusunContohAturan(kunci: KunciAturanJadwal, nilai: string): string {
    if (nilai === '' || !CekDesimalValid(nilai) || Number(nilai) <= 0) {
        return '';
    }

    switch (kunci) {
        case 'BatasJamMingguan':
            return `Contoh: 6 hari x 8 jam = 48 jam seminggu ${48 > Number(nilai) ? 'diberi tanda' : 'masih aman'}.`;
        case 'JedaIstirahatMinimalJam': {
            const masuk = (23 + Number(nilai)) % 24;

            return `Contoh: pulang 23.00, paling cepat masuk lagi ${String(Math.floor(masuk)).padStart(2, '0')}.00 tanpa tanda.`;
        }
        case 'LiburMinimalPerMinggu': {
            const kerja = 7 - Number(nilai);

            return kerja < 1
                ? ''
                : `Contoh: karyawan paling banyak masuk ${kerja} hari seminggu, yang ke-${kerja + 1} diberi tanda.`;
        }
        case 'TargetPersenBiayaStaf':
            // Rp 2.000.000 x persen / 100 = Rp 20.000 x persen.
            return `Contoh: penjualan sehari Rp 2.000.000, gaji staf sehari sebaiknya paling banyak ${FormatRupiah(BulatkanDesimal(KalikanDesimal('20000', nilai, 2), 0))}.`;
        case 'TransaksiPerStafPerJam':
            return `Contoh: jam ramai 40 pembeli, disarankan ${Math.ceil(40 / Number(nilai))} karyawan.`;
    }
}

type PropsKartuAturan = {
    kunci: KunciAturanJadwal;
    judul: string;
    keterangan: string;
    labelAngka: string;
    satuan: string;
    nilai: string;
    desimal?: boolean;
    galat?: string | undefined;
    disabled?: boolean;
    saatBerubah: (nilai: string) => void;
};

/**
 * Satu aturan jadwal: saklar Aktif di kiri, judul dan akibatnya, lalu angka bersatuan (hanya saat aktif) dan kalimat
 * contoh dampaknya. Mati = dikirim kosong (server menyimpan null, aturan tidak dipakai).
 */
export function KartuAturan({
    kunci,
    judul,
    keterangan,
    labelAngka,
    satuan,
    nilai,
    desimal = false,
    galat,
    disabled = false,
    saatBerubah,
}: PropsKartuAturan) {
    const id = useId();
    const aktif = nilai !== '';
    const contoh = SusunContohAturan(kunci, nilai);

    return (
        <div
            className={cn(
                'flex flex-col gap-3 rounded-panel border p-3',
                aktif ? 'border-garis' : 'border-garis bg-latar',
            )}
        >
            <div className="flex items-start gap-3">
                <Switch
                    id={`${id}-saklar`}
                    checked={aktif}
                    disabled={disabled}
                    onCheckedChange={(nyala) => saatBerubah(nyala ? NilaiAwalAturanJadwal[kunci] : '')}
                    className="mt-0.5"
                />
                <div className="flex min-w-0 flex-col gap-0.5">
                    <Label htmlFor={`${id}-saklar`} className="text-isi font-semibold text-teks-utama">
                        {judul}
                    </Label>
                    <p className="text-keterangan text-teks-sekunder">{keterangan}</p>
                </div>
            </div>
            {aktif ? (
                <div className="flex flex-col gap-1 pl-12">
                    <Label htmlFor={`${id}-angka`} className="text-label font-normal text-teks-utama">
                        {labelAngka}
                    </Label>
                    <InputGroup
                        className={cn(
                            'h-8 w-36 bg-permukaan pointer-coarse:h-11',
                            galat ? 'border-bahaya' : 'border-garis-input',
                        )}
                    >
                        <InputGroupInput
                            id={`${id}-angka`}
                            inputMode={desimal ? 'decimal' : 'numeric'}
                            autoComplete="off"
                            maxLength={desimal ? 6 : 3}
                            value={nilai}
                            disabled={disabled}
                            aria-invalid={galat ? true : undefined}
                            aria-describedby={GabungDijelaskanOleh(contoh && `${id}-contoh`, galat && `${id}-galat`)}
                            onChange={(e) =>
                                saatBerubah(
                                    desimal
                                        ? e.target.value.replace(',', '.').replace(/[^\d.]/g, '')
                                        : e.target.value.replace(/\D/g, ''),
                                )
                            }
                            className="h-full text-right text-isi text-teks-utama tabular-nums"
                        />
                        <InputGroupAddon
                            align="inline-end"
                            aria-hidden="true"
                            className="text-isi font-normal text-teks-sekunder"
                        >
                            {satuan}
                        </InputGroupAddon>
                    </InputGroup>
                    {contoh ? (
                        <p id={`${id}-contoh`} className="text-keterangan text-teks-sekunder">
                            {contoh}
                        </p>
                    ) : null}
                    {galat ? <GalatBidang id={`${id}-galat`}>{galat}</GalatBidang> : null}
                </div>
            ) : null}
        </div>
    );
}

const OpsiTerbit = [
    {
        Nilai: 'Langsung',
        Judul: 'Langsung berlaku',
        Keterangan: 'Jadwal yang disimpan langsung terlihat karyawan dan dipakai absensi. Cocok untuk toko kecil.',
    },
    {
        Nilai: 'Draf',
        Judul: 'Draf dulu, lalu terbitkan',
        Keterangan: 'Susun jadwal dengan tenang, karyawan baru melihatnya setelah Anda menekan Terbitkan.',
    },
] as const;

/** Dua kartu pilihan cara jadwal sampai ke karyawan (saklar `JadwalPerluTerbit`). */
export function PilihanTerbitJadwal({
    perluTerbit,
    saatBerubah,
    disabled = false,
}: {
    perluTerbit: boolean;
    saatBerubah: (perluTerbit: boolean) => void;
    disabled?: boolean;
}) {
    const id = useId();

    return (
        <RadioGroup
            value={perluTerbit ? 'Draf' : 'Langsung'}
            disabled={disabled}
            aria-label="Cara jadwal sampai ke karyawan"
            className="grid gap-2 sm:grid-cols-2"
            onValueChange={(baru) => saatBerubah(baru === 'Draf')}
        >
            {OpsiTerbit.map((o) => (
                <Label
                    key={o.Nilai}
                    htmlFor={`${id}-${o.Nilai}`}
                    className="flex cursor-pointer items-start gap-3 rounded-panel border border-garis-input p-3 font-normal has-data-[state=checked]:border-brand has-data-[state=checked]:bg-brand-lembut"
                >
                    <RadioGroupItem id={`${id}-${o.Nilai}`} value={o.Nilai} className="mt-0.5" />
                    <span className="flex flex-col gap-0.5">
                        <span className="text-isi font-semibold text-teks-utama">{o.Judul}</span>
                        <span className="text-keterangan text-teks-sekunder">{o.Keterangan}</span>
                    </span>
                </Label>
            ))}
        </RadioGroup>
    );
}
