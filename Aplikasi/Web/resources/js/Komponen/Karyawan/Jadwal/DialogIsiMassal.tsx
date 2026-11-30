import { router } from '@inertiajs/react';
import { useState } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import GrupCentang from '@/Komponen/Formulir/GrupCentang';
import Tombol from '@/Komponen/Formulir/Tombol';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import { FormatTanggalPendek, LabelShift, NamaHari, NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';
import type { BarisJadwal, ShiftKerja } from '@/Tipe/Karyawan';

type Props = {
    alamat: string;
    uuidOutlet: string;
    senin: string;
    hari: string[];
    karyawan: BarisJadwal[];
    shift: ShiftKerja[];
    saatTutup: () => void;
};

const NamaBulan = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

/** Bulan dari minggu yang tampil dan dua bulan sesudahnya, nilai `YYYY-MM`. */
export function OpsiBulanIsiMassal(senin: string): { Nilai: string; Label: string }[] {
    const tahun = Number(senin.slice(0, 4));
    const bulan = Number(senin.slice(5, 7)) - 1;

    return [0, 1, 2].map((tambah) => {
        const t = tahun + Math.floor((bulan + tambah) / 12);
        const b = (bulan + tambah) % 12;

        return { Nilai: `${t}-${String(b + 1).padStart(2, '0')}`, Label: `${NamaBulan[b]} ${t}` };
    });
}

/**
 * Isi massal (D-251): satu shift bernama dipasang ke banyak karyawan dan hari sekaligus. Hanya hari yang masih kosong
 * yang terisi, hari yang sudah berjadwal atau bertumpuk dilewati dan dihitung di pesan hasil. Rentang "Sebulan" (D-343)
 * mengisi semua tanggal di bulan terpilih yang jatuh pada hari pekan tercentang, mulai hari ini.
 */
export default function DialogIsiMassal({ alamat, uuidOutlet, senin, hari, karyawan, shift, saatTutup }: Props) {
    const aktif = shift.filter((s) => s.Aktif);
    const [uuidShift, AturShift] = useState(aktif[0]?.Uuid ?? '');
    const [orang, AturOrang] = useState<string[]>([]);
    const [tanggal, AturTanggal] = useState<string[]>([]);
    const [rentang, AturRentang] = useState<'Minggu' | 'Bulan'>('Minggu');
    const opsiBulan = OpsiBulanIsiMassal(senin);
    const [bulan, AturBulan] = useState(opsiBulan[0]?.Nilai ?? '');
    const [hariPekan, AturHariPekan] = useState<string[]>([]);
    const sebulan = rentang === 'Bulan';
    const [galat, AturGalat] = useState<Record<string, string>>({});
    const [memproses, AturMemproses] = useState(false);
    const pilihOrang = karyawan.filter((k) => k.Aktif).map((k) => ({ nilai: k.Uuid, label: k.Nama }));
    const pilihHari = hari.map((t) => ({ nilai: t, label: `${NamaHariDariTanggal(t)} ${FormatTanggalPendek(t)}` }));
    const pilihHariPekan = NamaHari.map((nama, i) => ({ nilai: String(i + 1), label: nama }));
    const Kirim = () =>
        router.post(
            `${alamat}/isi-massal`,
            sebulan
                ? {
                      UuidOutlet: uuidOutlet,
                      Bulan: bulan,
                      UuidShift: uuidShift,
                      UuidKaryawan: orang,
                      HariPekan: hariPekan.map(Number),
                  }
                : { UuidOutlet: uuidOutlet, Senin: senin, UuidShift: uuidShift, UuidKaryawan: orang, Tanggal: tanggal },
            {
                preserveScroll: true,
                onStart: () => AturMemproses(true),
                onFinish: () => AturMemproses(false),
                onError: (errors) => AturGalat(errors),
                onSuccess: saatTutup,
            },
        );

    return (
        <DialogFormulir
            judul="Isi jadwal sekaligus"
            keterangan="Pilih shift, karyawan, dan hari. Hari yang sudah berjadwal tidak diubah."
            galatUmum={galat.Umum}
            saatTutup={saatTutup}
            lebar="lebar"
        >
            {aktif.length === 0 ? (
                <p className="text-isi text-teks-sekunder">
                    Belum ada shift aktif. Buat shift dulu lewat menu Atur › Shift kerja.
                </p>
            ) : (
                <form
                    noValidate
                    className="flex flex-col gap-3"
                    onSubmit={(peristiwa) => {
                        peristiwa.preventDefault();
                        Kirim();
                    }}
                >
                    <BidangPilihan
                        label="Shift"
                        nilai={uuidShift}
                        opsi={aktif.map((s) => ({ Nilai: s.Uuid, Label: LabelShift(s) }))}
                        saatBerubah={AturShift}
                        galat={galat.UuidShift}
                        required
                    />
                    <BidangPilihan
                        label="Untuk"
                        nilai={rentang}
                        opsi={[
                            {
                                Nilai: 'Minggu',
                                Label: `Minggu ini (${FormatTanggalPendek(hari[0] ?? senin)} sampai ${FormatTanggalPendek(hari[hari.length - 1] ?? senin)})`,
                            },
                            { Nilai: 'Bulan', Label: 'Sebulan penuh' },
                        ]}
                        saatBerubah={(nilai) => AturRentang(nilai === 'Bulan' ? 'Bulan' : 'Minggu')}
                    />
                    {sebulan && (
                        <>
                            <BidangPilihan
                                label="Bulan"
                                nilai={bulan}
                                opsi={opsiBulan}
                                saatBerubah={AturBulan}
                                galat={galat.Bulan}
                                required
                            />
                            <p className="text-keterangan text-teks-sekunder">
                                Diisi mulai hari ini. Tanggal yang sudah lewat tidak diisi.
                            </p>
                        </>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Tombol varian="sekunder" onClick={() => AturOrang(pilihOrang.map((o) => o.nilai))}>
                            Pilih semua karyawan
                        </Tombol>
                        <Tombol
                            varian="sekunder"
                            onClick={() =>
                                sebulan
                                    ? AturHariPekan(['1', '2', '3', '4', '5', '6'])
                                    : AturTanggal(hari.filter((t) => NamaHariDariTanggal(t) !== 'Minggu'))
                            }
                        >
                            Senin sampai Sabtu
                        </Tombol>
                        <Tombol
                            varian="sekunder"
                            onClick={() =>
                                sebulan ? AturHariPekan(pilihHariPekan.map((h) => h.nilai)) : AturTanggal(hari)
                            }
                        >
                            Semua hari
                        </Tombol>
                    </div>
                    <GrupCentang
                        legenda="Karyawan"
                        opsi={pilihOrang}
                        terpilih={orang}
                        saatBerubah={AturOrang}
                        galat={galat.UuidKaryawan}
                        required
                    />
                    {sebulan ? (
                        <GrupCentang
                            legenda="Hari setiap pekan"
                            opsi={pilihHariPekan}
                            terpilih={hariPekan}
                            saatBerubah={AturHariPekan}
                            galat={galat.HariPekan}
                            required
                        />
                    ) : (
                        <GrupCentang
                            legenda="Hari"
                            opsi={pilihHari}
                            terpilih={tanggal}
                            saatBerubah={AturTanggal}
                            galat={galat.Tanggal}
                            required
                        />
                    )}
                    <DialogFooter className="sm:justify-start">
                        <Tombol
                            type="submit"
                            memproses={memproses}
                            disabled={
                                uuidShift === '' ||
                                orang.length === 0 ||
                                (sebulan ? hariPekan.length === 0 : tanggal.length === 0)
                            }
                        >
                            Isi jadwal
                        </Tombol>
                        <Tombol varian="sekunder" onClick={saatTutup}>
                            Batal
                        </Tombol>
                    </DialogFooter>
                </form>
            )}
        </DialogFormulir>
    );
}
