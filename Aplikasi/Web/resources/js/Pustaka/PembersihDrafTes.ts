import { beforeEach, expect, it, vi } from 'vitest';

import { BacaDraf, BuatKunciDraf, TulisDraf } from '@/Pustaka/DrafLokal';
import { PasangPembersihDraf } from '@/Pustaka/PembersihDraf';

type Pendengar = (peristiwa: unknown) => void;
const pendengar = vi.hoisted(() => new Map<string, Pendengar>());

vi.mock('@inertiajs/react', () => ({
    router: { on: (jenis: string, fungsi: Pendengar) => pendengar.set(jenis, fungsi) },
}));

const kunci = BuatKunciDraf('toko-roti', 'pengguna-1', 'penawaran');
const Mulai = (method: string, jalur: string) =>
    pendengar.get('start')?.({ detail: { visit: { method, url: new URL(jalur, 'https://dashboard.payoung.test') } } });

beforeEach(() => {
    window.localStorage.clear();
    PasangPembersihDraf();
    BacaDraf(kunci);
    TulisDraf(kunci, { a: 1 });
});

it('Keluar membuang semua draf dan form yang ditutup sesudahnya tidak menulisnya lagi', () => {
    window.localStorage.setItem('kunci-lain', 'tetap');
    Mulai('post', '/keluar');
    TulisDraf(kunci, { a: 2 });

    expect(window.localStorage.getItem(kunci)).toBeNull();
    expect(window.localStorage.getItem('kunci-lain')).toBe('tetap');

    // Masuk lagi: form yang baru dibuka membaca draf (kosong), lalu menyimpan seperti biasa.
    expect(BacaDraf(kunci)).toBeNull();
    TulisDraf(kunci, { a: 3 });
    expect(BacaDraf(kunci)?.Data).toEqual({ a: 3 });
});

it('kunjungan lain tidak menyentuh draf, dan Keluar yang gagal mengizinkan draf ditulis lagi', () => {
    Mulai('post', '/kelola/penawaran');
    expect(BacaDraf(kunci)?.Data).toEqual({ a: 1 });

    Mulai('post', '/keluar');
    pendengar.get('networkError')?.({});
    TulisDraf(kunci, { a: 4 });
    expect(BacaDraf(kunci)?.Data).toEqual({ a: 4 });
});
