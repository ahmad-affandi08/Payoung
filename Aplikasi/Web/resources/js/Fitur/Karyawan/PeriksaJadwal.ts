import {
    BarisTerisi,
    CekJam,
    FormatTanggalPendek,
    NamaHariDariTanggal,
    type Isian,
} from '@/Fitur/Karyawan/LogikaJadwal';
import {
    BacaDesimal,
    BandingkanDesimal,
    BulatkanDesimal,
    JumlahkanDesimal,
    TulisDesimal,
} from '@/Pustaka/HitungDesimal';
import type { BarisJadwal, DataJadwalMingguan, PenjualanJadwal, TidakBisaKerja } from '@/Tipe/Karyawan';

/**
 * Pemeriksaan jadwal mingguan di layar (F-18, D-361): jam kerja seminggu, jeda istirahat antar shift, bentrok cuti dan
 * waktu "tidak bisa" karyawan, hari libur tetap dan libur minimal per minggu (D-369), perkiraan biaya staf, serta jam yang staf terjadwalnya di bawah saran dari penjualan.
 * Semuanya peringatan (jadwal tetap boleh disimpan), dihitung dari isian yang sedang diketik supaya langsung terlihat.
 * Uang memakai desimal berbasis BigInt, tidak pernah number (CLAUDE.md #7). Server tetap sumber kebenaran.
 */

export type JamShift = { JamMulai: string; JamSelesai: string };

export type JenisPeringatan = 'BatasJam' | 'Jeda' | 'Cuti' | 'TidakBisa' | 'Libur' | 'KurangLibur';

export type PeringatanJadwal = { Jenis: JenisPeringatan; Teks: string };

function Menit(jam: string): number {
    return Number(jam.slice(0, 2)) * 60 + Number(jam.slice(3, 5));
}

/** Menit mulai dan selesai dari tengah malam. Selesai ≤ mulai = lewat tengah malam (+1440). */
export function RentangShift(s: JamShift): [number, number] {
    const mulai = Menit(s.JamMulai);
    const selesai = Menit(s.JamSelesai);

    return [mulai, selesai <= mulai ? selesai + 1440 : selesai];
}

export function DurasiShift(s: JamShift): number {
    const [mulai, selesai] = RentangShift(s);

    return selesai - mulai;
}

/** `450` → `7,5 jam`, `480` → `8 jam`, `20` → `20 menit`. */
export function FormatDurasi(menit: number): string {
    if (menit < 60 && menit > 0) {
        return `${menit} menit`;
    }

    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    if (sisa === 0) {
        return `${jam} jam`;
    }

    return sisa === 30 ? `${jam},5 jam` : `${jam} jam ${sisa} menit`;
}

/**
 * Shift satu karyawan pada satu tanggal: shift outlet ini dari isian (hanya yang jamnya sah) ditambah shift di outlet
 * lain dari server (tidak bisa diubah dari sini).
 */
export function AmbilShiftHari(baris: BarisJadwal, isian: Isian, tanggal: string): JamShift[] {
    const milik = BarisTerisi(isian[baris.Uuid]?.[tanggal] ?? []).filter(
        (s) => CekJam(s.JamMulai) && CekJam(s.JamSelesai),
    );
    const lain = (baris.Jadwal[tanggal] ?? []).filter((s) => s.OutletLain);

    return [...milik, ...lain];
}

/** Menit kerja seminggu satu karyawan (semua outlet). */
export function HitungMenitMinggu(baris: BarisJadwal, isian: Isian, hari: string[]): number {
    return hari.reduce(
        (total, tanggal) => total + AmbilShiftHari(baris, isian, tanggal).reduce((m, s) => m + DurasiShift(s), 0),
        0,
    );
}

/** Hari ke (1 = Senin … 7 = Minggu) dari tanggal `TTTT-BB-HH`. */
export function HariKeDariTanggal(tanggal: string): number {
    return ((new Date(`${tanggal}T00:00:00Z`).getUTCDay() + 6) % 7) + 1;
}

function LabelTidakBisa(t: TidakBisaKerja): string {
    const jam = t.JamMulai && t.JamSelesai ? `${t.JamMulai}–${t.JamSelesai}` : 'seharian';

    return t.Catatan ? `${jam} (${t.Catatan})` : jam;
}

/**
 * Peringatan satu sel (karyawan + tanggal): cuti, waktu tidak bisa, dan jeda dari shift hari sebelumnya. Jeda hanya
 * diperiksa ke belakang supaya satu jeda pendek tidak dilaporkan dua kali.
 */
export function PeriksaSel(
    baris: BarisJadwal,
    isian: Isian,
    hari: string[],
    tanggal: string,
    jedaMinimalJam: number | null,
): PeringatanJadwal[] {
    const shift = AmbilShiftHari(baris, isian, tanggal);

    if (shift.length === 0) {
        return [];
    }

    const hasil: PeringatanJadwal[] = [];
    const cuti = baris.Cuti[tanggal];

    if (cuti) {
        hasil.push({ Jenis: 'Cuti', Teks: `Sedang ${cuti.Jenis.toLowerCase()} tetapi dijadwalkan` });
    }

    const hariKe = HariKeDariTanggal(tanggal);

    if (baris.HariLibur.includes(hariKe)) {
        hasil.push({ Jenis: 'Libur', Teks: 'Hari libur tetapnya' });
    }

    for (const t of baris.TidakBisa.filter((x) => x.HariKe === hariKe)) {
        const seharian = t.JamMulai === null || t.JamSelesai === null;
        const bentrok =
            seharian ||
            shift.some((s) => {
                const [mulai, selesai] = RentangShift(s);

                return Menit(t.JamMulai ?? '00:00') < selesai && Menit(t.JamSelesai ?? '00:00') > mulai;
            });

        if (bentrok) {
            hasil.push({ Jenis: 'TidakBisa', Teks: `Biasanya tidak bisa ${LabelTidakBisa(t)}` });
        }
    }

    const indeks = hari.indexOf(tanggal);

    if (jedaMinimalJam !== null && jedaMinimalJam > 0 && indeks > 0) {
        const kemarin = AmbilShiftHari(baris, isian, hari[indeks - 1] ?? '');
        const mulaiPaling = Math.min(...shift.map((s) => RentangShift(s)[0]));
        const selesaiKemarin = kemarin.length === 0 ? null : Math.max(...kemarin.map((s) => RentangShift(s)[1]));
        const jeda = selesaiKemarin === null ? null : mulaiPaling + 1440 - selesaiKemarin;

        if (jeda !== null && jeda >= 0 && jeda < jedaMinimalJam * 60) {
            hasil.push({ Jenis: 'Jeda', Teks: `Jeda dari shift kemarin hanya ${FormatDurasi(jeda)}` });
        }
    }

    return hasil;
}

/** Peringatan jam kerja seminggu satu karyawan, atau null bila masih dalam batas. */
export function PeriksaBatasJam(menit: number, batasJam: number | null): PeringatanJadwal | null {
    if (batasJam === null || menit <= batasJam * 60) {
        return null;
    }

    return { Jenis: 'BatasJam', Teks: `${FormatDurasi(menit)} seminggu, melewati batas ${batasJam} jam` };
}

/** Banyaknya hari minggu ini yang berisi shift (semua outlet). */
export function HitungHariKerja(baris: BarisJadwal, isian: Isian, hari: string[]): number {
    return hari.filter((tanggal) => AmbilShiftHari(baris, isian, tanggal).length > 0).length;
}

/** D-369: peringatan libur seminggu kurang dari minimal, atau null bila masih cukup (atau aturan mati). */
export function PeriksaLiburMinimal(hariKerja: number, liburMinimal: number | null): PeringatanJadwal | null {
    if (liburMinimal === null || hariKerja <= 7 - liburMinimal) {
        return null;
    }

    return { Jenis: 'KurangLibur', Teks: `Masuk ${hariKerja} hari, libur kurang dari ${liburMinimal} hari` };
}

/** Upah sejam × menit ÷ 60, dibulatkan ke sen setengah ke atas. */
export function HitungBiayaMenit(upahSejam: string, menit: number): string {
    const upah = BacaDesimal(BulatkanDesimal(upahSejam, 2));
    const pembilang = upah.nilai * BigInt(menit);

    return TulisDesimal((pembilang * 2n + 60n) / 120n, 2);
}

/** Biaya staf (perkiraan) satu tanggal di outlet ini, hanya karyawan yang upahnya diketahui. */
export function HitungBiayaHari(baris: BarisJadwal[], isian: Isian, tanggal: string): string {
    return JumlahkanDesimal(
        baris
            .filter((b) => b.UpahSejam !== null)
            .map((b) => {
                const menit = BarisTerisi(isian[b.Uuid]?.[tanggal] ?? [])
                    .filter((s) => CekJam(s.JamMulai) && CekJam(s.JamSelesai))
                    .reduce((m, s) => m + DurasiShift(s), 0);

                return HitungBiayaMenit(b.UpahSejam ?? '0', menit);
            }),
    );
}

/** Biaya ÷ penjualan × 100, satu desimal. Null bila penjualan nol. */
export function HitungPersenBiaya(biaya: string, penjualan: string): string | null {
    const b = BacaDesimal(BulatkanDesimal(biaya, 2)).nilai;
    const p = BacaDesimal(BulatkanDesimal(penjualan, 2)).nilai;

    if (p <= 0n) {
        return null;
    }

    return TulisDesimal((b * 2000n + p) / (2n * p), 1);
}

export type RingkasanHari = {
    Tanggal: string;
    Staf: number;
    Menit: number;
    Biaya: string | null;
    Penjualan: string | null;
    Persen: string | null;
    /** Persen biaya melewati target. */
    LewatTarget: boolean;
};

/** Ringkasan tiap hari di outlet ini: jumlah staf, jam kerja, biaya, penjualan, persen biaya terhadap penjualan. */
export function SusunRingkasanHari(
    jadwal: DataJadwalMingguan,
    isian: Isian,
    penjualan: PenjualanJadwal | null,
    denganBiaya: boolean,
): RingkasanHari[] {
    return jadwal.Hari.map((tanggal) => {
        const shift = jadwal.Baris.map((b) =>
            BarisTerisi(isian[b.Uuid]?.[tanggal] ?? []).filter((s) => CekJam(s.JamMulai) && CekJam(s.JamSelesai)),
        );
        const biaya = denganBiaya ? HitungBiayaHari(jadwal.Baris, isian, tanggal) : null;
        const jual = penjualan ? (penjualan.PerkiraanHarian[String(HariKeDariTanggal(tanggal))] ?? '0.00') : null;
        const persen = biaya !== null && jual !== null ? HitungPersenBiaya(biaya, jual) : null;
        const target = jadwal.Aturan.TargetPersenBiayaStaf;

        return {
            Tanggal: tanggal,
            Staf: shift.filter((s) => s.length > 0).length,
            Menit: shift.flat().reduce((m, s) => m + DurasiShift(s), 0),
            Biaya: biaya,
            Penjualan: jual,
            Persen: persen,
            LewatTarget: persen !== null && target !== null && BandingkanDesimal(persen, target) > 0,
        };
    });
}

export type JamKurangStaf = { Tanggal: string; JamMulai: string; JamSelesai: string; Saran: number; Terjadwal: number };

/**
 * Jam yang staf terjadwal di outlet ini (tanpa yang cuti) lebih sedikit dari saran penjualan. Jam berurutan dengan
 * saran dan jumlah terjadwal yang sama digabung.
 */
export function CariJamKurangStaf(
    jadwal: DataJadwalMingguan,
    isian: Isian,
    penjualan: PenjualanJadwal | null,
): JamKurangStaf[] {
    if (!penjualan || penjualan.SaranPerJam.length === 0) {
        return [];
    }

    const hasil: JamKurangStaf[] = [];

    for (const tanggal of jadwal.Hari) {
        const hariKe = HariKeDariTanggal(tanggal);
        const rentang = jadwal.Baris.filter((b) => !b.Cuti[tanggal]).map((b) =>
            BarisTerisi(isian[b.Uuid]?.[tanggal] ?? [])
                .filter((s) => CekJam(s.JamMulai) && CekJam(s.JamSelesai))
                .map(RentangShift),
        );

        for (const s of penjualan.SaranPerJam.filter((x) => x.HariKe === hariKe)) {
            const awal = s.Jam * 60;
            const terjadwal = rentang.filter((r) => r.some(([m, sl]) => m <= awal && sl >= awal + 60)).length;

            if (terjadwal >= s.Saran) {
                continue;
            }

            const jamMulai = `${String(s.Jam).padStart(2, '0')}:00`;
            const jamSelesai = s.Jam >= 23 ? '24:00' : `${String(s.Jam + 1).padStart(2, '0')}:00`;
            const akhir = hasil[hasil.length - 1];

            if (
                akhir &&
                akhir.Tanggal === tanggal &&
                akhir.JamSelesai === jamMulai &&
                akhir.Saran === s.Saran &&
                akhir.Terjadwal === terjadwal
            ) {
                akhir.JamSelesai = jamSelesai;
            } else {
                hasil.push({
                    Tanggal: tanggal,
                    JamMulai: jamMulai,
                    JamSelesai: jamSelesai,
                    Saran: s.Saran,
                    Terjadwal: terjadwal,
                });
            }
        }
    }

    return hasil;
}

/** `Senin 21 Sep 11:00–14:00: saran 3 orang, terjadwal 2`. */
export function KalimatJamKurang(k: JamKurangStaf): string {
    return `${NamaHariDariTanggal(k.Tanggal)} ${FormatTanggalPendek(k.Tanggal)} ${k.JamMulai}–${k.JamSelesai}: saran ${k.Saran} orang, terjadwal ${k.Terjadwal}`;
}

/** Satu blok shift di sel kisi jadwal. `Diubah` = belum disimpan. */
export type BlokSel = {
    JamMulai: string;
    JamSelesai: string;
    UuidShift: string | null;
    Status: 'Tersimpan' | 'Draf' | 'Diubah';
    Konfirmasi: 'Diterima' | 'Ditolak' | null;
    AlasanTolak: string | null;
    OutletLain: boolean;
};

/**
 * Blok shift sel (karyawan + tanggal) untuk ditampilkan: shift outlet lain dari server, lalu isian outlet ini. Isian yang
 * jamnya sama persis dengan baris server membawa status draf dan konfirmasi baris itu, selainnya `Diubah`.
 */
export function SusunBlokSel(baris: BarisJadwal, isian: Isian, tanggal: string): BlokSel[] {
    const server = baris.Jadwal[tanggal] ?? [];
    const lain = server
        .filter((s) => s.OutletLain)
        .map((s): BlokSel => ({
            JamMulai: s.JamMulai,
            JamSelesai: s.JamSelesai,
            UuidShift: s.UuidShift,
            Status: s.Draf ? 'Draf' : 'Tersimpan',
            Konfirmasi: s.Konfirmasi,
            AlasanTolak: s.AlasanTolak,
            OutletLain: true,
        }));
    const milik = BarisTerisi(isian[baris.Uuid]?.[tanggal] ?? []).map((s): BlokSel => {
        const asal = server.find((x) => !x.OutletLain && x.JamMulai === s.JamMulai && x.JamSelesai === s.JamSelesai);

        return {
            JamMulai: s.JamMulai,
            JamSelesai: s.JamSelesai,
            UuidShift: s.UuidShift,
            Status: asal ? (asal.Draf ? 'Draf' : 'Tersimpan') : 'Diubah',
            Konfirmasi: asal?.Konfirmasi ?? null,
            AlasanTolak: asal?.AlasanTolak ?? null,
            OutletLain: false,
        };
    });

    return [...lain, ...milik].sort((a, b) => a.JamMulai.localeCompare(b.JamMulai));
}

/** `21–27 Sep 2026`, atau `28 Sep – 4 Okt 2026` bila melewati bulan, atau dengan tahun keduanya bila melewati tahun. */
export function LabelMinggu(senin: string, minggu: string): string {
    const tahunAwal = senin.slice(0, 4);
    const tahunAkhir = minggu.slice(0, 4);

    if (tahunAwal !== tahunAkhir) {
        return `${FormatTanggalPendek(senin)} ${tahunAwal} – ${FormatTanggalPendek(minggu)} ${tahunAkhir}`;
    }

    if (senin.slice(5, 7) === minggu.slice(5, 7)) {
        return `${Number(senin.slice(8, 10))}–${FormatTanggalPendek(minggu)} ${tahunAkhir}`;
    }

    return `${FormatTanggalPendek(senin)} – ${FormatTanggalPendek(minggu)} ${tahunAkhir}`;
}
