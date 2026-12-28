import { NamaBulan } from '@/Pustaka/Anggaran';
import { DurasiShiftMenit } from '@/Fitur/Absensi/LogikaHariIni';
import { NamaHariDariTanggal } from '@/Fitur/Karyawan/LogikaJadwal';
import type { HariKalender, RiwayatAbsenSaya } from '@/Tipe/Karyawan';

/**
 * Logika murni kalender jadwal sebulan di halaman Absen (D-371): kisi Senin–Minggu, label sel, ringkasan bulan, dan
 * kalimat tanggal. Tanggal `TTTT-BB-HH`, bulan `TTTT-BB`, dihitung di UTC supaya tidak bergeser zona.
 */

/** `2026-12` → `Desember 2026`. */
export function NamaBulanTahun(bulan: string): string {
    return `${NamaBulan[Number(bulan.slice(5, 7)) - 1] ?? ''} ${bulan.slice(0, 4)}`;
}

/** Geser bulan `TTTT-BB` sebanyak `n` (negatif = mundur). */
export function GeserBulan(bulan: string, n: number): string {
    const t = new Date(Date.UTC(Number(bulan.slice(0, 4)), Number(bulan.slice(5, 7)) - 1 + n, 1));

    return t.toISOString().slice(0, 7);
}

export type SelKisi = { Tanggal: string; Angka: number; DiBulan: boolean; Hari: HariKalender | null };

/** Kisi bulan Senin di depan: tanggal bulan sebelum/sesudah melengkapi baris pertama dan terakhir (tanpa data). */
export function SusunKisi(bulan: string, hari: HariKalender[]): SelKisi[] {
    const pertama = new Date(`${bulan}-01T00:00:00Z`);
    const geserAwal = (pertama.getUTCDay() + 6) % 7;
    const jumlahHari = new Date(Date.UTC(pertama.getUTCFullYear(), pertama.getUTCMonth() + 1, 0)).getUTCDate();
    const total = Math.ceil((geserAwal + jumlahHari) / 7) * 7;
    const peta = new Map(hari.map((h) => [h.Tanggal, h]));

    return Array.from({ length: total }, (_, i) => {
        const t = new Date(pertama);
        t.setUTCDate(1 - geserAwal + i);
        const tanggal = t.toISOString().slice(0, 10);

        return {
            Tanggal: tanggal,
            Angka: t.getUTCDate(),
            DiBulan: tanggal.startsWith(bulan),
            Hari: peta.get(tanggal) ?? null,
        };
    });
}

export type NadaLabel = 'shift' | 'libur' | 'cuti';

/** Teks pendek di sel: nama shift (atau jam mulai–selesai), `2 shift`, Cuti/Sakit/Izin, atau Libur. */
export function LabelSel(h: HariKalender): { Teks: string; Nada: NadaLabel } | null {
    if (h.Cuti !== null) {
        return { Teks: h.Cuti, Nada: 'cuti' };
    }

    const [s, ...lain] = h.Shift;

    if (s === undefined) {
        return h.LiburTetap ? { Teks: 'Libur', Nada: 'libur' } : null;
    }

    if (lain.length > 0) {
        return { Teks: `${h.Shift.length} shift`, Nada: 'shift' };
    }

    return { Teks: s.Nama ?? `${s.JamMulai.slice(0, 2)}–${s.JamSelesai.slice(0, 2)}`, Nada: 'shift' };
}

const teksStatus = { Hadir: 'hadir', Terlambat: 'terlambat', TidakHadir: 'tidak hadir' } as const;

/** Label pembaca layar satu sel: `Selasa 8 Desember, Pagi 08:00–16:00, hadir, ada shift kosong`. */
export function LabelAksesSel(h: HariKalender): string {
    const tanggal = `${NamaHariDariTanggal(h.Tanggal)} ${Number(h.Tanggal.slice(8, 10))} ${NamaBulan[Number(h.Tanggal.slice(5, 7)) - 1] ?? ''}`;
    const bagian = [
        tanggal,
        ...h.Shift.map((s) => `${s.Nama ? `${s.Nama} ` : ''}${s.JamMulai}–${s.JamSelesai}`),
        h.Cuti ?? (h.Shift.length === 0 ? (h.LiburTetap ? 'libur tetap' : 'tanpa shift') : null),
        h.Status ? teksStatus[h.Status] : null,
        h.ShiftKosong.some((k) => k.Status === 'Terbuka') ? 'ada shift kosong' : null,
    ];

    return bagian.filter(Boolean).join(', ');
}

export type RingkasanBulan = {
    Shift: number;
    Menit: number;
    Hadir: number;
    Terlambat: number;
    TidakHadir: number;
    Libur: number;
};

/** Ringkasan bulan: jumlah shift & jam terjadwal, hari hadir (termasuk terlambat), terlambat, tidak hadir, hari libur. */
export function RingkasBulan(hari: HariKalender[]): RingkasanBulan {
    return hari.reduce<RingkasanBulan>(
        (r, h) => ({
            Shift: r.Shift + h.Shift.length,
            Menit: r.Menit + h.Shift.reduce((n, s) => n + DurasiShiftMenit(s), 0),
            Hadir: r.Hadir + (h.Status === 'Hadir' || h.Status === 'Terlambat' ? 1 : 0),
            Terlambat: r.Terlambat + (h.Status === 'Terlambat' ? 1 : 0),
            TidakHadir: r.TidakHadir + (h.Status === 'TidakHadir' ? 1 : 0),
            Libur: r.Libur + (h.Shift.length === 0 && (h.LiburTetap || h.Cuti !== null) ? 1 : 0),
        }),
        { Shift: 0, Menit: 0, Hadir: 0, Terlambat: 0, TidakHadir: 0, Libur: 0 },
    );
}

/** Selisih hari kalender dari `dari` ke `ke`. */
export function SelisihHari(dari: string, ke: string): number {
    return Math.round((Date.parse(`${ke}T00:00:00Z`) - Date.parse(`${dari}T00:00:00Z`)) / 86_400_000);
}

/** Judul rincian hari: `Hari ini | Selasa, 8 Desember`, `Besok | …`, `Sabtu, 12 Desember | 4 hari lagi`. */
export function JudulHari(tanggal: string, hariIni: string): string {
    const nama = `${NamaHariDariTanggal(tanggal)}, ${Number(tanggal.slice(8, 10))} ${NamaBulan[Number(tanggal.slice(5, 7)) - 1] ?? ''}`;
    const selisih = SelisihHari(hariIni, tanggal);

    if (selisih === 0) {
        return `Hari ini | ${nama}`;
    }

    if (selisih === 1) {
        return `Besok | ${nama}`;
    }

    return selisih > 1 ? `${nama} | ${selisih} hari lagi` : nama;
}

/** Tanggal yang dipilih saat bulan dibuka: hari ini bila ada di bulan itu, selain itu tanggal 1. */
export function PilihanAwal(bulan: string, hariIni: string): string {
    return hariIni.startsWith(bulan) ? hariIni : `${bulan}-01`;
}

export type BatangHari = { Tanggal: string; Menit: number; Terlambat: boolean };

/** Jam kerja per tanggal untuk grafik Riwayat (D-459), dengan total menit sebulan. */
export function SusunJamKerja(hari: HariKalender[]): { Batang: BatangHari[]; TotalMenit: number } {
    const batang = hari.map((h) => ({
        Tanggal: h.Tanggal,
        Menit: h.Absen.reduce((n, a) => n + (a.DurasiMenit ?? 0), 0),
        Terlambat: h.Status === 'Terlambat',
    }));

    return { Batang: batang, TotalMenit: batang.reduce((n, b) => n + b.Menit, 0) };
}

/** Absen sebulan dari kalender sebagai baris Riwayat, terbaru di atas (D-459). Tanpa foto, jamnya jam outlet. */
export function SusunRiwayatBulan(hari: HariKalender[]): RiwayatAbsenSaya[] {
    return hari
        .flatMap((h) =>
            h.Absen.map((a) => {
                const masuk = `${h.Tanggal}T${a.JamMasuk}:00+07:00`;

                return {
                    MasukPada: masuk,
                    KeluarPada:
                        a.DurasiMenit === null
                            ? null
                            : new Date(Date.parse(masuk) + a.DurasiMenit * 60_000).toISOString(),
                    NamaOutlet: h.Shift[0]?.NamaOutlet ?? null,
                    PerluDicek: false,
                    KeluarOtomatis: a.KeluarOtomatis,
                };
            }),
        )
        .reverse();
}
