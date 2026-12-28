import type { MingguIniAbsen, ShiftAbsenSaya } from '@/Tipe/Karyawan';

/**
 * Logika murni halaman Absen (D-370): shift yang sedang berlaku, status tepat waktu/terlambat, progres jam kerja, dan
 * strip Minggu ini. Jam shift `JJ:MM` waktu outlet (WIB), sama dengan zona format absensi lain di halaman ini.
 */

const formatJamMenit = new Intl.DateTimeFormat('en-GB', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
    timeZone: 'Asia/Jakarta',
});

/** Menit sejak tengah malam WIB. */
export function MenitWib(waktu: Date): number {
    const [jam = '0', menit = '0'] = formatJamMenit.format(waktu).split(':');

    return Number(jam) * 60 + Number(menit);
}

function Menit(jam: string): number {
    return Number(jam.slice(0, 2)) * 60 + Number(jam.slice(3, 5));
}

/** Mulai dan selesai (menit), selesai ≤ mulai = lewat tengah malam. */
function Rentang(s: ShiftAbsenSaya): [number, number] {
    const mulai = Menit(s.JamMulai);
    const selesai = Menit(s.JamSelesai);

    return [mulai, selesai <= mulai ? selesai + 1440 : selesai];
}

export function DurasiShiftMenit(s: ShiftAbsenSaya): number {
    const [mulai, selesai] = Rentang(s);

    return selesai - mulai;
}

/**
 * Shift hari ini yang paling relevan pada `menit`: yang sedang berjalan, lalu yang terdekat berikutnya, lalu yang
 * terakhir (sudah lewat). Null bila hari ini tanpa shift.
 */
export function PilihShift(shift: ShiftAbsenSaya[], menit: number): ShiftAbsenSaya | null {
    const urut = [...shift].sort((a, b) => Menit(a.JamMulai) - Menit(b.JamMulai));

    return (
        urut.find((s) => {
            const [mulai, selesai] = Rentang(s);

            return menit >= mulai && menit < selesai;
        }) ??
        urut.find((s) => Menit(s.JamMulai) > menit) ??
        urut.at(-1) ??
        null
    );
}

export type StatusShift = { Teks: string; Nada: 'netral' | 'sukses' | 'peringatan' };

/** `75` → `1 jam 15 menit`, `30` → `30 menit`. */
export function TulisSelisih(menit: number): string {
    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    return [jam > 0 ? `${jam} jam` : null, sisa > 0 || jam === 0 ? `${sisa} menit` : null].filter(Boolean).join(' ');
}

/**
 * Lencana di kartu shift. Sudah masuk: tepat waktu atau terlambat menurut jam masuk. Belum masuk: hitung mundur ke jam
 * mulai, atau terlambat bila jam mulai sudah lewat. Selesai: hari ini sudah absen pulang.
 */
export function TentukanStatusShift(
    shift: ShiftAbsenSaya,
    menitSekarang: number,
    menitMasuk: number | null,
    selesai: boolean,
): StatusShift {
    const mulai = Menit(shift.JamMulai);

    if (selesai) {
        return { Teks: 'Selesai', Nada: 'sukses' };
    }

    if (menitMasuk !== null) {
        return menitMasuk > mulai
            ? { Teks: `Terlambat ${TulisSelisih(menitMasuk - mulai)}`, Nada: 'peringatan' }
            : { Teks: 'Tepat waktu', Nada: 'sukses' };
    }

    if (menitSekarang < mulai) {
        return { Teks: `Mulai ${TulisSelisih(mulai - menitSekarang)} lagi`, Nada: 'netral' };
    }

    return menitSekarang < Rentang(shift)[1]
        ? { Teks: `Terlambat ${TulisSelisih(menitSekarang - mulai)}`, Nada: 'peringatan' }
        : { Teks: 'Shift sudah lewat', Nada: 'netral' };
}

/** Bagian shift yang sudah dikerjakan (0–1): lama bekerja ÷ durasi shift. */
export function HitungProgres(detikBekerja: number, durasiMenit: number): number {
    if (durasiMenit <= 0) {
        return 0;
    }

    return Math.min(1, Math.max(0, detikBekerja / (durasiMenit * 60)));
}

/**
 * Sisa waktu sampai jam pulang shift dan bagian yang sudah dijalani sejak absen masuk (D-459), dihitung dari jam masuk
 * supaya shift yang melewati tengah malam tetap benar.
 */
export function HitungSisaShift(
    shift: ShiftAbsenSaya,
    menitMasuk: number,
    detikBekerja: number,
): { SisaMenit: number; Progres: number } {
    const [mulai, selesai] = Rentang(shift);
    // Masuk dini hari untuk shift yang dimulai malam sebelumnya.
    const masuk = selesai > 1440 && menitMasuk < mulai - 720 ? menitMasuk + 1440 : menitMasuk;
    const rencana = selesai - masuk;

    return {
        SisaMenit: Math.max(0, rencana - Math.floor(detikBekerja / 60)),
        Progres: rencana <= 0 ? 1 : HitungProgres(detikBekerja, rencana),
    };
}

/** `13392` → `3:43:12`. */
export function FormatJamBerjalan(detik: number): string {
    const Dua = (n: number) => String(n).padStart(2, '0');

    return `${String(Math.floor(detik / 3600))}:${Dua(Math.floor((detik % 3600) / 60))}:${Dua(detik % 60)}`;
}

/** `678` → `11j 18m`, `60` → `1j`, `5` → `5m`. */
export function FormatMenitRingkas(menit: number): string {
    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    if (jam === 0) {
        return `${sisa}m`;
    }

    return sisa === 0 ? `${jam}j` : `${jam}j ${sisa}m`;
}

export type KeadaanHari = 'hadir' | 'hari-ini' | 'libur' | 'terjadwal' | 'kosong';

export type HariMinggu = { Tanggal: string; Label: string; Angka: number; Keadaan: KeadaanHari };

const namaHari = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

/** Tujuh hari minggu ini dengan keadaannya: hadir, hari ini, libur tetap, berjadwal, atau kosong. */
export function SusunHariMinggu(minggu: MingguIniAbsen, hariIni: string): HariMinggu[] {
    return namaHari.map((label, i) => {
        const t = new Date(`${minggu.Senin}T00:00:00Z`);
        t.setUTCDate(t.getUTCDate() + i);
        const tanggal = t.toISOString().slice(0, 10);
        const keadaan: KeadaanHari =
            tanggal === hariIni
                ? 'hari-ini'
                : minggu.Hadir.includes(tanggal)
                  ? 'hadir'
                  : minggu.Libur.includes(i + 1) && !minggu.Terjadwal.includes(tanggal)
                    ? 'libur'
                    : minggu.Terjadwal.includes(tanggal)
                      ? 'terjadwal'
                      : 'kosong';

        return { Tanggal: tanggal, Label: label, Angka: t.getUTCDate(), Keadaan: keadaan };
    });
}

const formatTanggalWib = new Intl.DateTimeFormat('en-CA', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    timeZone: 'Asia/Jakarta',
});

/** Tanggal `TTTT-BB-HH` menurut WIB. */
export function TanggalWib(waktu: Date): string {
    return formatTanggalWib.format(waktu);
}

/** Masih ada shift hari ini yang belum dimulai pada `menit`. */
export function AdaShiftNanti(shift: ShiftAbsenSaya[], menit: number): boolean {
    return shift.some((s) => Menit(s.JamMulai) > menit);
}

/** Inisial nama untuk avatar: dua huruf pertama dari dua kata pertama. */
export function AmbilInisial(nama: string): string {
    return nama
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((kata) => kata.charAt(0).toUpperCase())
        .join('');
}
