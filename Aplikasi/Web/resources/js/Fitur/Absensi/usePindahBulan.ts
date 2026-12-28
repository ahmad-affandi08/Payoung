import { router } from '@inertiajs/react';
import { useState } from 'react';

/** Pindah bulan kalender jadwal (D-371): memuat ulang hanya `KalenderJadwal` lewat `?bulan=`. Dipakai Jadwal dan Riwayat. */
export function usePindahBulan(): { memuat: boolean; Pindah: (bulan: string) => void } {
    const [memuat, AturMemuat] = useState(false);

    return {
        memuat,
        Pindah: (bulan) =>
            router.reload({
                only: ['KalenderJadwal'],
                data: { bulan },
                onStart: () => AturMemuat(true),
                onFinish: () => AturMemuat(false),
            }),
    };
}
