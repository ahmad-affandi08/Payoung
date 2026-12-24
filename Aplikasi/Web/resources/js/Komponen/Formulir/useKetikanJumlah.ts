import { useLayoutEffect, useRef, useState, type ChangeEvent } from 'react';

import { CekMasukanJumlahValid, LepasPemisahTampilan, NormalisasiMasukanJumlah } from '@/Pustaka/MasukanJumlah';

type OpsiKetikanJumlah = {
    /** Teks terformat dari nilai saat ini, tampil selama tidak sedang diketik. */
    terformat: string;
    desimal: number;
    digitBulat: number;
    saatBerubah: (nilai: string) => void;
};

/** Karakter yang baru diketik ('' = menghapus), atau null bila isinya ditempel/diisi sekaligus (dibaca apa adanya). */
function AmbilSisipan(peristiwa: InputEvent): string | null {
    const jenis = peristiwa.inputType ?? '';

    if (jenis.startsWith('delete')) {
        return '';
    }

    if (jenis === 'insertCompositionText') {
        return peristiwa.data?.slice(-1) ?? '';
    }

    return jenis === 'insertText' && peristiwa.data?.length === 1 ? peristiwa.data : null;
}

/**
 * Ketikan kuantitas (`BidangJumlah`, `BidangHpp`): ketikan setengah jadi dipertahankan selama fokus, ketikan tidak sah
 * diabaikan, dan pemisah ribuan tampilan dilepas pada suntingan pertama tanpa menggeser kursor.
 */
export function useKetikanJumlah({ terformat, desimal, digitBulat, saatBerubah }: OpsiKetikanJumlah) {
    const [teksKetik, AturTeksKetik] = useState<string | null>(null);
    const masukan = useRef<HTMLInputElement>(null);
    const kursor = useRef<number | null>(null);
    const tampil = teksKetik ?? terformat;

    useLayoutEffect(() => {
        if (kursor.current !== null) {
            masukan.current?.setSelectionRange(kursor.current, kursor.current);
            kursor.current = null;
        }
    }, [tampil]);

    const Ubah = (peristiwa: ChangeEvent<HTMLInputElement>) => {
        let mentah = peristiwa.target.value;
        const sisipan = AmbilSisipan(peristiwa.nativeEvent as InputEvent);
        const lepas =
            teksKetik === null && desimal > 0 && terformat.includes('.') && sisipan !== null
                ? LepasPemisahTampilan(mentah, peristiwa.target.selectionStart ?? mentah.length, sisipan)
                : null;
        mentah = lepas?.teks ?? mentah;

        if (!CekMasukanJumlahValid(mentah, { desimal, digitBulat })) {
            return;
        }

        kursor.current = lepas?.kursor ?? null;
        AturTeksKetik(mentah);
        saatBerubah(NormalisasiMasukanJumlah(mentah, { desimal, digitBulat }));
    };

    return { ref: masukan, value: tampil, onChange: Ubah, onBlur: () => AturTeksKetik(null) };
}
