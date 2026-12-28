import { useCallback, useEffect, useState } from 'react';

import type { Titik } from '@/Fitur/Absensi/LogikaPeta';

export type KeadaanPosisi = {
    posisi: Titik | null;
    /** Lokasi belum diizinkan dan masih bisa diminta: tampilkan tombolnya. */
    bisaMinta: boolean;
    Minta: () => void;
};

/**
 * Posisi HP untuk peta (D-459). Hanya dipantau bila izin lokasi sudah pernah diberikan, atau setelah karyawan
 * mengetuk tombolnya, jadi membuka halaman tidak pernah memunculkan permintaan izin. Posisi ini tidak dikirim ke mana
 * pun: absen mengambil lokasinya sendiri saat dilakukan.
 */
export function usePosisi(aktif: boolean): KeadaanPosisi {
    const [posisi, AturPosisi] = useState<Titik | null>(null);
    const [izin, AturIzin] = useState<'belum' | 'boleh' | 'tolak'>(() =>
        'geolocation' in navigator ? 'belum' : 'tolak',
    );

    useEffect(() => {
        let terpasang = true;
        let status: PermissionStatus | null = null;
        const Catat = () => {
            if (terpasang && status !== null && status.state !== 'prompt') {
                AturIzin(status.state === 'granted' ? 'boleh' : 'tolak');
            }
        };
        // Peramban lama tanpa Permissions API: tetap 'belum', karyawan bisa mengetuk tombolnya.
        void navigator.permissions
            ?.query({ name: 'geolocation' })
            .then((hasil) => {
                status = hasil;
                // Izin yang diberikan saat absen pertama langsung menyalakan peta, tanpa mengetuk tombolnya.
                hasil.onchange = Catat;
                Catat();
            })
            .catch(() => undefined);

        return () => {
            terpasang = false;

            if (status !== null) {
                status.onchange = null;
            }
        };
    }, []);

    useEffect(() => {
        if (!aktif || izin !== 'boleh') {
            return;
        }

        const pantau = navigator.geolocation.watchPosition(
            (p) => AturPosisi({ Lintang: p.coords.latitude, Bujur: p.coords.longitude }),
            (kesalahan) => {
                if (kesalahan.code === kesalahan.PERMISSION_DENIED) {
                    AturPosisi(null);
                    AturIzin('tolak');
                }
            },
            { enableHighAccuracy: true, maximumAge: 15_000 },
        );

        return () => navigator.geolocation.clearWatch(pantau);
    }, [aktif, izin]);

    return { posisi, bisaMinta: izin === 'belum', Minta: useCallback(() => AturIzin('boleh'), []) };
}
