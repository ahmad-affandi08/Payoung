import type { LokasiTokoAbsen } from '@/Tipe/Karyawan';

/**
 * Logika murni peta toko di halaman Absen (D-459): jarak, toko mana yang ditampilkan, dan susunan ubin peta. Hanya
 * tampilan. Jarak yang menentukan absen tetap dihitung server.
 */

export type Titik = { Lintang: number; Bujur: number };

const JARI_BUMI_METER = 6_371_000;
const PIKSEL_UBIN = 256;
/** Meter per piksel di khatulistiwa pada zoom 0. */
const METER_PER_PIKSEL_NOL = 156_543.03392;
const ZOOM_TERDEKAT = 19;
const ZOOM_TERJAUH = 12;
/** Lebih jauh dari ini karyawan tidak digambar di peta, cukup jaraknya yang ditulis. */
export const JARAK_TAMPIL_METER = 1500;

/**
 * shortcut: ubin publik OpenStreetMap cukup untuk pemakaian ringan. Pindah ke penyedia peta berbayar bila karyawan yang
 * membuka halaman ini sudah ribuan per hari.
 */
export function AlamatUbin(z: number, x: number, y: number): string {
    return `https://tile.openstreetmap.org/${String(z)}/${String(x)}/${String(y)}.png`;
}

const Radian = (derajat: number): number => (derajat * Math.PI) / 180;

/** Jarak dua titik dalam meter (haversine). */
export function HitungJarakMeter(a: Titik, b: Titik): number {
    const dLintang = Radian(b.Lintang - a.Lintang);
    const dBujur = Radian(b.Bujur - a.Bujur);
    const h =
        Math.sin(dLintang / 2) ** 2 +
        Math.cos(Radian(a.Lintang)) * Math.cos(Radian(b.Lintang)) * Math.sin(dBujur / 2) ** 2;

    return Math.round(2 * JARI_BUMI_METER * Math.asin(Math.min(1, Math.sqrt(h))));
}

/** `4` → `4 m`, `1240` → `1,2 km`. */
export function FormatJarak(meter: number): string {
    return meter < 1000
        ? `${String(meter)} m`
        : `${(meter / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} km`;
}

export type TokoTerpilih = { Toko: LokasiTokoAbsen; Titik: Titik; JarakMeter: number | null; DiToko: boolean };

/**
 * Toko yang ditampilkan: yang radiusnya memuat posisi karyawan (terdekat dulu), selain itu yang pertama dari server
 * (jadwal hari ini lalu outlet utama). Null bila tidak ada toko yang titik lokasinya sudah diatur.
 */
export function PilihToko(daftar: LokasiTokoAbsen[], posisi: Titik | null): TokoTerpilih | null {
    const semua = daftar.map((Toko): TokoTerpilih => {
        const titik = { Lintang: Number(Toko.Lintang), Bujur: Number(Toko.Bujur) };
        const jarak = posisi === null ? null : HitungJarakMeter(titik, posisi);

        return { Toko, Titik: titik, JarakMeter: jarak, DiToko: jarak !== null && jarak <= Toko.RadiusMeter };
    });
    const memuat = semua.filter((t) => t.DiToko).sort((a, b) => (a.JarakMeter ?? 0) - (b.JarakMeter ?? 0));

    return memuat[0] ?? semua[0] ?? null;
}

export type SusunanPeta = {
    Ubin: { Kunci: string; Alamat: string; Kiri: number; Atas: number }[];
    UkuranUbin: number;
    RadiusPiksel: number;
    /** Geseran penanda karyawan dari pusat (piksel). Null = posisi belum diketahui atau terlalu jauh. */
    Karyawan: { X: number; Y: number } | null;
};

/** Koordinat ubin pecahan (Web Mercator) pada zoom bulat. */
function KoordinatUbin(t: Titik, z: number): { X: number; Y: number } {
    const jumlah = 2 ** z;

    return {
        X: ((t.Bujur + 180) / 360) * jumlah,
        Y: ((1 - Math.asinh(Math.tan(Radian(t.Lintang))) / Math.PI) / 2) * jumlah,
    };
}

/**
 * Ubin yang menutupi kotak `lebar` x `tinggi` dengan **toko** sebagai pusatnya, bukan karyawan, jadi penyedia peta hanya
 * tahu daerah toko. Skala dipilih supaya lingkaran radius dan karyawan (bila dekat) muat.
 */
export function SusunPeta(
    pusat: Titik,
    radiusMeter: number,
    posisi: Titik | null,
    lebar: number,
    tinggi: number,
): SusunanPeta {
    const jarak = posisi === null ? null : HitungJarakMeter(pusat, posisi);
    const tampil = jarak !== null && jarak <= JARAK_TAMPIL_METER;
    const muat = Math.max(radiusMeter, tampil ? jarak * 1.15 : 0, 20);
    const ruang = Math.min(lebar, tinggi) / 2 - 26;
    const zoom = Math.min(
        ZOOM_TERDEKAT,
        Math.max(
            ZOOM_TERJAUH,
            // Kelipatan 0,25 supaya peta tidak bergoyang setiap GPS bergeser beberapa meter.
            Math.floor(Math.log2((METER_PER_PIKSEL_NOL * Math.cos(Radian(pusat.Lintang)) * ruang) / muat) * 4) / 4,
        ),
    );
    const z = Math.ceil(zoom);
    const ukuran = PIKSEL_UBIN * 2 ** (zoom - z);
    const tengah = KoordinatUbin(pusat, z);
    const meterPerPiksel = (METER_PER_PIKSEL_NOL * Math.cos(Radian(pusat.Lintang))) / 2 ** zoom;
    const ubin: SusunanPeta['Ubin'] = [];

    for (let x = Math.floor(tengah.X - lebar / 2 / ukuran); x <= Math.floor(tengah.X + lebar / 2 / ukuran); x += 1) {
        for (
            let y = Math.floor(tengah.Y - tinggi / 2 / ukuran);
            y <= Math.floor(tengah.Y + tinggi / 2 / ukuran);
            y += 1
        ) {
            ubin.push({
                Kunci: `${String(z)}/${String(x)}/${String(y)}`,
                Alamat: AlamatUbin(z, x, y),
                Kiri: lebar / 2 + (x - tengah.X) * ukuran,
                Atas: tinggi / 2 + (y - tengah.Y) * ukuran,
            });
        }
    }

    const karyawan = posisi !== null && tampil ? KoordinatUbin(posisi, z) : null;

    return {
        Ubin: ubin,
        UkuranUbin: ukuran,
        RadiusPiksel: radiusMeter / meterPerPiksel,
        Karyawan:
            karyawan === null ? null : { X: (karyawan.X - tengah.X) * ukuran, Y: (karyawan.Y - tengah.Y) * ukuran },
    };
}
