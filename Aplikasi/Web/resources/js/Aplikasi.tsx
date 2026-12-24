import './Gaya/Dasbor.css';
import { PasangPembersihDraf } from '@/Pustaka/PembersihDraf';
import { PasangPenandaNavigasi } from '@/Pustaka/PenandaNavigasi';
import { TutupLayarMuat } from '@/Pustaka/LayarMuat';

import { createInertiaApp } from '@inertiajs/react';
import { QueryClientProvider } from '@tanstack/react-query';
import { StrictMode, type ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

import { BuatKlienKueri } from './Pustaka/KlienKueri';

// Tetap, bukan dari env build: APP_NAME lokal yang basi pernah tertanam di bundel (judul tab "PAYOU").
const NamaAplikasi = 'Payoung';
const klienKueri = BuatKlienKueri();
// Halaman Platform Pengelola & situs pemasaran dikecualikan: bundle-nya terpisah (Pengelola.tsx, Situs.tsx).
const daftarHalaman = import.meta.glob<{ default: ComponentType }>([
    './Halaman/**/*.tsx',
    '!./Halaman/Pengelola/**',
    '!./Halaman/Situs/**',
]);

async function MuatHalaman(nama: string): Promise<ComponentType> {
    const MuatModul = daftarHalaman[`./Halaman/${nama}.tsx`];

    if (!MuatModul) {
        throw new Error(`Halaman Inertia tidak ditemukan: ${nama}`);
    }

    return (await MuatModul()).default;
}

void createInertiaApp({
    title: (judul) => (judul ? `${judul} | ${NamaAplikasi}` : NamaAplikasi),
    resolve: MuatHalaman,
    setup({ el, App, props }) {
        PasangPenandaNavigasi();
        PasangPembersihDraf();
        TutupLayarMuat();
        createRoot(el).render(
            <StrictMode>
                <QueryClientProvider client={klienKueri}>
                    <App {...props} />
                </QueryClientProvider>
            </StrictMode>,
        );
    },
    progress: false,
});
