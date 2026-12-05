import { router } from '@inertiajs/react';
import { useState } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import Tombol from '@/Komponen/Formulir/Tombol';
import PemilihJam from '@/Komponen/Tanggal/PemilihJam';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import { CekJam, FormatTanggalPendek, LabelShift, NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';
import type { ShiftKerja } from '@/Tipe/Karyawan';

type Props = {
    alamat: string;
    uuidOutlet: string;
    /** Tanggal yang boleh dipilih (hari ini dan sesudahnya di minggu tampil). */
    tanggal: string[];
    tanggalAwal: string;
    shift: ShiftKerja[];
    saatTutup: () => void;
};

const JAM_SENDIRI = 'jam-sendiri';

/**
 * Buat shift kosong (F-18, D-361): shift tanpa orang di satu hari yang bisa diambil karyawan outlet ini dari halaman
 * Absen, lalu Anda setujui. Bisa beberapa sekaligus (misal butuh 2 orang tambahan malam Minggu).
 */
export default function DialogShiftKosong({ alamat, uuidOutlet, tanggal, tanggalAwal, shift, saatTutup }: Props) {
    const aktif = shift.filter((s) => s.Aktif);
    const [isian, AturIsian] = useState({
        Tanggal: tanggalAwal,
        UuidShift: aktif[0]?.Uuid ?? JAM_SENDIRI,
        JamMulai: aktif[0]?.JamMulai ?? '',
        JamSelesai: aktif[0]?.JamSelesai ?? '',
        Jumlah: '1',
        Catatan: '',
    });
    const [galat, AturGalat] = useState<Record<string, string>>({});
    const [memproses, AturMemproses] = useState(false);
    const jamSendiri = isian.UuidShift === JAM_SENDIRI;
    const PilihShift = (uuid: string) => {
        const s = aktif.find((x) => x.Uuid === uuid);

        AturIsian((lama) => ({
            ...lama,
            UuidShift: uuid,
            ...(s ? { JamMulai: s.JamMulai, JamSelesai: s.JamSelesai } : {}),
        }));
    };
    const Kirim = () => {
        if (!CekJam(isian.JamMulai) || !CekJam(isian.JamSelesai)) {
            AturGalat({ JamMulai: 'Isi jam mulai dan selesai (JJ:MM).' });

            return;
        }

        router.post(
            `${alamat}/shift-kosong`,
            {
                UuidOutlet: uuidOutlet,
                Tanggal: isian.Tanggal,
                JamMulai: isian.JamMulai,
                JamSelesai: isian.JamSelesai,
                UuidShift: jamSendiri ? null : isian.UuidShift,
                Jumlah: Number(isian.Jumlah || '1'),
                Catatan: isian.Catatan,
            },
            {
                preserveScroll: true,
                onStart: () => AturMemproses(true),
                onFinish: () => AturMemproses(false),
                onError: (errors) => AturGalat(errors),
                onSuccess: saatTutup,
            },
        );
    };

    return (
        <DialogFormulir
            judul="Buat shift kosong"
            keterangan="Karyawan outlet ini bisa mengambilnya dari halaman Absen. Shift masuk jadwal setelah Anda setujui."
            galatUmum={galat.Umum}
            saatTutup={saatTutup}
        >
            <form
                noValidate
                className="flex flex-col gap-3"
                onSubmit={(peristiwa) => {
                    peristiwa.preventDefault();
                    Kirim();
                }}
            >
                <BidangPilihan
                    label="Hari"
                    nilai={isian.Tanggal}
                    opsi={tanggal.map((t) => ({
                        Nilai: t,
                        Label: `${NamaHariDariTanggal(t)}, ${FormatTanggalPendek(t)}`,
                    }))}
                    saatBerubah={(nilai) => AturIsian((lama) => ({ ...lama, Tanggal: nilai }))}
                    galat={galat.Tanggal}
                    required
                />
                <BidangPilihan
                    label="Shift"
                    nilai={isian.UuidShift}
                    opsi={[
                        ...aktif.map((s) => ({ Nilai: s.Uuid, Label: LabelShift(s) })),
                        { Nilai: JAM_SENDIRI, Label: 'Jam sendiri' },
                    ]}
                    saatBerubah={PilihShift}
                />
                {jamSendiri ? (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <PemilihJam
                            label="Jam mulai"
                            contoh="17:00"
                            nilai={isian.JamMulai}
                            saatBerubah={(nilai) => AturIsian((lama) => ({ ...lama, JamMulai: nilai }))}
                            galat={galat.JamMulai}
                            required
                        />
                        <PemilihJam
                            label="Jam selesai"
                            contoh="22:00"
                            nilai={isian.JamSelesai}
                            saatBerubah={(nilai) => AturIsian((lama) => ({ ...lama, JamSelesai: nilai }))}
                            galat={galat.JamSelesai}
                            required
                        />
                    </div>
                ) : galat.JamMulai ? (
                    <p className="text-keterangan text-bahaya-teks">{galat.JamMulai}</p>
                ) : null}
                <div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
                    <BidangTeks
                        label="Berapa orang"
                        nilai={isian.Jumlah}
                        inputMode="numeric"
                        maxLength={2}
                        saatBerubah={(nilai) => AturIsian((lama) => ({ ...lama, Jumlah: nilai.replace(/\D/g, '') }))}
                        galat={galat.Jumlah}
                        required
                    />
                    <BidangTeks
                        label="Catatan (opsional)"
                        nilai={isian.Catatan}
                        maxLength={200}
                        saatBerubah={(nilai) => AturIsian((lama) => ({ ...lama, Catatan: nilai }))}
                        galat={galat.Catatan}
                    />
                </div>
                <DialogFooter className="sm:justify-start">
                    <Tombol type="submit" memproses={memproses}>
                        Buat shift kosong
                    </Tombol>
                    <Tombol varian="sekunder" onClick={saatTutup}>
                        Batal
                    </Tombol>
                </DialogFooter>
            </form>
        </DialogFormulir>
    );
}
