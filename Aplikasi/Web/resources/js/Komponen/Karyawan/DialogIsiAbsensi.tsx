import { router } from '@inertiajs/react';
import { useState } from 'react';

import DialogKonfirmasi from '@/Komponen/Tindakan/DialogKonfirmasi';

type PropsDialogIsiAbsensi = {
    /** Alamat rekap gaji, tanpa garis miring di akhir. */
    alamat: string;
    uuidKaryawan: string[];
    saatTutup: () => void;
    saatBerhasil?: () => void;
};

/** Konfirmasi hitung ulang draf gaji dari absensi (F-18, D-448), menyebut apa yang diganti dan apa yang tetap. */
export default function DialogIsiAbsensi({ alamat, uuidKaryawan, saatTutup, saatBerhasil }: PropsDialogIsiAbsensi) {
    const [memproses, AturMemproses] = useState(false);
    const [galat, AturGalat] = useState<string | undefined>();

    const Kirim = () =>
        router.post(
            `${alamat}/isi-dari-absensi`,
            { Uuid: uuidKaryawan },
            {
                preserveScroll: true,
                onStart: () => AturMemproses(true),
                onFinish: () => AturMemproses(false),
                onError: (errors) => AturGalat(Object.values(errors)[0]),
                onSuccess: () => {
                    saatTutup();
                    saatBerhasil?.();
                },
            },
        );

    return (
        <DialogKonfirmasi
            judul={`Isi gaji ${uuidKaryawan.length.toLocaleString('id-ID')} karyawan dari absensi?`}
            labelAksi="Isi dari absensi"
            varian="utama"
            memproses={memproses}
            galatUmum={galat}
            saatKonfirmasi={Kirim}
            saatBatal={saatTutup}
        >
            <p>
                Hari masuk, jam lembur, terlambat, dan tidak masuk dihitung ulang dari absensi terbaru. Jam lembur yang
                diketik sendiri ikut diganti.
            </p>
            <p>Tambahan, potongan lain, komisi, dan catatan tidak berubah. Karyawan tanpa absensi dilewati.</p>
        </DialogKonfirmasi>
    );
}
