import { toast } from 'sonner';

/** Petunjuk saat papan klip ditolak peramban (izin mati atau halaman tidak aman). */
export const PESAN_GAGAL_SALIN = 'Belum tersalin. Pilih teksnya, lalu salin manual.';

/** Salin ke papan klip. False = gagal, dan teksnya ditampilkan supaya bisa disalin manual (butuh tata letak bertoast). */
export async function SalinTeks(teks: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(teks);

        return true;
    } catch {
        toast.error(PESAN_GAGAL_SALIN, { description: teks, duration: 15_000 });

        return false;
    }
}
