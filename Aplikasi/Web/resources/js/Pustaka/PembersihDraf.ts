import { router } from '@inertiajs/react';

import { BuangSemuaDraf, IzinkanDraf } from '@/Pustaka/DrafLokal';

/** Buang draf form begitu pengguna keluar, dari tombol Keluar mana pun. Dipasang sekali di entry point tenant. */
export function PasangPembersihDraf(): void {
    router.on('start', ({ detail: { visit } }) => {
        if (visit.method === 'post' && visit.url.pathname === '/keluar') {
            BuangSemuaDraf();
        }
    });
    router.on('httpException', IzinkanDraf);
    router.on('networkError', IzinkanDraf);
}
