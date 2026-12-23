import { useEffect } from 'react';

/**
 * D-448: bawa pengguna ke isian bermasalah pertama. Tombol simpan biasanya di bawah formulir, sedangkan pesannya bisa
 * jauh di atas dan tidak terlihat. Bila tidak ada isian yang ditandai, yang dituju daftar masalah di atas halaman, lalu
 * teks masalah pertama di formulir (misal "Tambahkan minimal satu produk.", yang tidak menempel ke satu isian).
 * Bagian yang disembunyikan (mis. halaman di belakang dialog terbuka) dilewati.
 */
export function FokusKeMasalah(akar: ParentNode = document): void {
    const Cari = (pemilih: string) =>
        [...akar.querySelectorAll<HTMLElement>(pemilih)].find(
            (elemen) => elemen.closest('[hidden], [aria-hidden="true"]') === null,
        );
    const isian = Cari('[aria-invalid="true"]');
    const tujuan = isian ?? Cari('[data-daftar-masalah]') ?? Cari('form [role="alert"], form p.text-bahaya');

    tujuan?.scrollIntoView({ block: 'center' });
    isian?.focus({ preventScroll: true });
}

/** Formulir yang ditolak sebelum dikirim (pemeriksaan di peramban) juga membawa pengguna ke isian bermasalahnya. */
export function PakaiFokusSaatKirimDitolak(): void {
    useEffect(() => {
        let mulaiKirim = false;
        let pewaktu: number | undefined;
        const CatatMulai = () => {
            mulaiKirim = true;
        };
        const Tangani = (kejadian: Event) => {
            const formulir = kejadian.target;
            mulaiKirim = false;
            // Ditunda agar pesan sudah dirender. Bila permintaan berangkat, tunggu jawaban server saja.
            window.clearTimeout(pewaktu);
            pewaktu = window.setTimeout(() => {
                if (!mulaiKirim && formulir instanceof HTMLFormElement && formulir.isConnected) {
                    FokusKeMasalah(formulir);
                }
            }, 50);
        };
        document.addEventListener('inertia:start', CatatMulai);
        document.addEventListener('submit', Tangani, true);

        return () => {
            window.clearTimeout(pewaktu);
            document.removeEventListener('inertia:start', CatatMulai);
            document.removeEventListener('submit', Tangani, true);
        };
    }, []);
}
