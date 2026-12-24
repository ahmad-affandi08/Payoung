import { act, cleanup, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

import { KunciDraf, type Draf } from './Tipe';
import { useSimpanOtomatis } from './useSimpanOtomatis';

const BuatDraf = (judul: string): Draf => ({
    Slug: 'beranda',
    Judul: judul,
    JudulSeo: '',
    DeskripsiSeo: '',
    UuidGambarOg: null,
    TampilDiSitemap: true,
    Bagian: [],
});

let jawab: ((r: Response) => void)[] = [];
const Berhasil = () => new Response('{"AdaPerubahan":true}', { status: 200 });

beforeEach(() => {
    jawab = [];
    vi.useFakeTimers();
    vi.stubGlobal(
        'fetch',
        vi.fn(() => new Promise<Response>((selesai) => jawab.push(selesai))),
    );
});
afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

const kunciAwal = KunciDraf(BuatDraf('Awal'));
const SaatTersimpan = vi.fn();

function useUji({ judul }: { judul: string }) {
    return useSimpanOtomatis({
        draf: BuatDraf(judul),
        kunciTersimpan: kunciAwal,
        url: '/situs/halaman/H1',
        aktif: true,
        saatTersimpan: SaatTersimpan,
    });
}

it('Terbitkan saat simpan otomatis berjalan menunggu simpan itu selesai, bukan gagal diam-diam', async () => {
    const { result } = renderHook(useUji, { initialProps: { judul: 'Satu' } });
    await act(() => vi.advanceTimersByTimeAsync(2500));
    expect(jawab).toHaveLength(1);

    let hasil: boolean | null = null;
    void result.current.simpanSekarang().then((berhasil) => {
        hasil = berhasil;
    });
    await act(() => vi.advanceTimersByTimeAsync(0));
    expect(hasil).toBeNull();

    await act(async () => jawab[0]?.(Berhasil()));
    expect(hasil).toBe(true);
    expect(jawab).toHaveLength(1);
});

it('perubahan yang jedanya habis saat simpan lama masih berjalan tetap disimpan sesudahnya', async () => {
    const kait = renderHook(useUji, { initialProps: { judul: 'Satu' } });
    await act(() => vi.advanceTimersByTimeAsync(2500));
    kait.rerender({ judul: 'Dua' });
    await act(() => vi.advanceTimersByTimeAsync(2500));
    expect(jawab).toHaveLength(1);

    await act(async () => jawab[0]?.(Berhasil()));
    expect(jawab).toHaveLength(2);
    expect((vi.mocked(fetch).mock.calls[1]?.[1] as { body: string }).body).toContain('"Judul":"Dua"');
});
