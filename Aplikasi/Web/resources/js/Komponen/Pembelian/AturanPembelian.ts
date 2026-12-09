import {
    BacaDesimal,
    BandingkanDesimal,
    BulatkanDesimal,
    CekDesimalBulat,
    CekDesimalValid,
    JumlahkanDesimal,
    KalikanDesimal,
    KurangiDesimal,
    SkalaJumlah,
    SkalaUang,
    TulisDesimal,
} from '@/Pustaka/HitungDesimal';
import type { BarisIsianBebas, ProdukPembelian } from '@/Tipe/Pembelian';

/**
 * Aturan & perkiraan baris pembelian di peramban (F-04 fase 1). Semua angka string desimal (CLAUDE.md #7); server
 * tetap sumber kebenaran (subtotal, PPN, alokasi ongkir dihitung ulang saat disimpan).
 */

let nomorKunci = 0;

/** Kunci React unik per baris (bukan data; tidak dikirim ke server). */
export function BuatKunciBaris(): string {
    nomorKunci += 1;

    return `baris-${String(nomorKunci)}`;
}

/**
 * Baris isian baru dari produk terpilih; satuan beli bawaan (bila ada) terpilih. Audit kemudahan pakai #21: harga
 * terisi dari penerimaan terakhir bila satuannya (konversi sama) tersedia; tetap bisa diubah.
 */
export function BuatBarisDariProduk(produk: ProdukPembelian): BarisIsianBebas {
    const terakhir = produk.HargaBeliTerakhir ?? null;
    const satuanTerakhir = terakhir ? produk.Satuan.find((s) => SamaDesimal(s.Konversi, terakhir.Konversi)) : undefined;
    const bawaan = satuanTerakhir ?? produk.Satuan.find((s) => s.DefaultBeli);

    return {
        Kunci: BuatKunciBaris(),
        UuidProduk: produk.Uuid,
        NamaProduk: produk.Nama,
        Sku: produk.Sku,
        Pelacakan: produk.Pelacakan,
        SimbolSatuan: produk.SimbolSatuan,
        BolehDesimal: produk.BolehDesimal,
        Satuan: produk.Satuan,
        UuidProdukSatuan: bawaan?.Uuid ?? null,
        Jumlah: '',
        Harga: terakhir && (satuanTerakhir || SamaDesimal(terakhir.Konversi, '1')) ? RapikanHarga(terakhir.Harga) : '',
        Diskon: '',
        NomorBatch: '',
        TanggalKedaluwarsa: '',
        NomorSeri: [],
    };
}

/** Dua desimal string bernilai sama ("12.0000" = "12"). */
function SamaDesimal(a: string, b: string): boolean {
    const Rapi = (x: string) => (x.includes('.') ? x.replace(/0+$/, '').replace(/\.$/, '') : x);
    return Rapi(a) === Rapi(b);
}

/** Harga dari server ("31250.0000") ke isian uang 2 desimal tanpa nol berlebih ("31250"). */
function RapikanHarga(harga: string): string {
    const [bulat = '0', pecahan = ''] = harga.split('.');
    const dua = pecahan.slice(0, 2).replace(/0+$/, '');
    return dua === '' ? bulat : `${bulat}.${dua}`;
}

/** Konversi satuan terpilih ke satuan dasar ("1" bila satuan dasar). */
export function AmbilKonversi(baris: Pick<BarisIsianBebas, 'Satuan' | 'UuidProdukSatuan'>): string {
    return baris.Satuan.find((s) => s.Uuid === baris.UuidProdukSatuan)?.Konversi ?? '1';
}

/** Simbol satuan terpilih. */
export function AmbilSimbol(baris: Pick<BarisIsianBebas, 'Satuan' | 'UuidProdukSatuan' | 'SimbolSatuan'>): string {
    return baris.Satuan.find((s) => s.Uuid === baris.UuidProdukSatuan)?.Simbol ?? baris.SimbolSatuan;
}

/** Jumlah dalam satuan dasar (jumlah × konversi) atau null bila jumlah belum valid. */
export function HitungJumlahDasar(jumlah: string, konversi: string): string | null {
    return CekDesimalValid(jumlah) ? KalikanDesimal(jumlah, konversi, SkalaJumlah) : null;
}

/** Subtotal baris = Jumlah × Harga (HalfUp 2 desimal) − Diskon; null bila isian belum valid. */
export function HitungSubtotal(jumlah: string, harga: string, diskon: string): string | null {
    if (!CekDesimalValid(jumlah) || !CekDesimalValid(harga)) {
        return null;
    }

    const bruto = KalikanDesimal(jumlah, harga, SkalaUang);

    return BulatkanDesimal(KurangiDesimal(bruto, diskon === '' ? '0' : diskon), SkalaUang);
}

/**
 * D-388: harga per satuan dari total di nota. Harga = total ÷ jumlah dibulatkan ke atas ke sen, selisih pembulatannya
 * jadi diskon baris supaya total baris sama persis dengan nota (rumus yang sama dengan belanja uang laci di server,
 * `CatatBelanjaStokDariLaciPos`). Null bila jumlah atau total belum valid.
 */
export function HitungHargaDariTotal(jumlah: string, total: string): { Harga: string; Diskon: string } | null {
    if (!CekDesimalValid(jumlah) || !CekDesimalValid(total)) {
        return null;
    }

    const j = BacaDesimal(jumlah);
    const t = BacaDesimal(total);

    if (j.nilai <= 0n || t.nilai < 0n) {
        return null;
    }

    const pembilang = t.nilai * 10n ** BigInt(j.skala + SkalaUang);
    const penyebut = j.nilai * 10n ** BigInt(t.skala);
    const harga = TulisDesimal((pembilang + penyebut - 1n) / penyebut, SkalaUang);
    const bruto = KalikanDesimal(jumlah, harga, SkalaUang);

    return { Harga: harga, Diskon: BulatkanDesimal(KurangiDesimal(bruto, total), SkalaUang) };
}

/** Σ subtotal baris yang valid. */
export function HitungTotalBaris(baris: readonly Pick<BarisIsianBebas, 'Jumlah' | 'Harga' | 'Diskon'>[]): string {
    return BulatkanDesimal(
        JumlahkanDesimal(
            baris.map((b) => HitungSubtotal(b.Jumlah, b.Harga, b.Diskon)).filter((n): n is string => n !== null),
        ),
        SkalaUang,
    );
}

export type GalatBarisPembelian = Partial<Record<'Jumlah' | 'Harga' | 'Diskon' | 'NomorBatch' | 'NomorSeri', string>>;

/**
 * Pemeriksaan lokal satu baris: jumlah > 0 (bulat dalam satuan dasar bila satuannya tanpa desimal), harga wajib bila
 * `wajibHarga`, diskon ≤ bruto, batch wajib untuk produk batch, nomor seri = jumlah dasar untuk produk seri.
 */
export function PeriksaBaris(
    baris: Pick<
        BarisIsianBebas,
        | 'Jumlah'
        | 'Harga'
        | 'Diskon'
        | 'Pelacakan'
        | 'BolehDesimal'
        | 'SimbolSatuan'
        | 'NomorBatch'
        | 'NomorSeri'
        | 'Satuan'
        | 'UuidProdukSatuan'
    >,
    opsi: { wajibHarga: boolean; pelacakan: boolean },
): GalatBarisPembelian {
    const galat: GalatBarisPembelian = {};
    const konversi = AmbilKonversi(baris);

    if (!CekDesimalValid(baris.Jumlah) || BandingkanDesimal(baris.Jumlah, '0') <= 0) {
        galat.Jumlah = 'Isi jumlah lebih dari 0.';
    } else {
        const dasar = KalikanDesimal(baris.Jumlah, konversi, SkalaJumlah);

        if (!baris.BolehDesimal && !CekDesimalBulat(dasar)) {
            galat.Jumlah = `Jumlah harus bilangan bulat ${baris.SimbolSatuan}.`;
        } else if (
            opsi.pelacakan &&
            baris.Pelacakan === 'Seri' &&
            String(baris.NomorSeri.length) !== BulatkanDesimal(dasar, 0)
        ) {
            galat.NomorSeri = `Isi tepat ${BulatkanDesimal(dasar, 0)} nomor seri (satu per unit).`;
        }
    }

    if (opsi.wajibHarga && (!CekDesimalValid(baris.Harga) || baris.Harga === '')) {
        galat.Harga = 'Isi harga.';
    }

    if (baris.Diskon !== '' && CekDesimalValid(baris.Jumlah) && CekDesimalValid(baris.Harga)) {
        const bruto = KalikanDesimal(baris.Jumlah, baris.Harga, SkalaUang);

        if (BandingkanDesimal(baris.Diskon, bruto) > 0) {
            galat.Diskon = 'Diskon tidak boleh melebihi jumlah × harga.';
        }
    }

    if (opsi.pelacakan && baris.Pelacakan === 'Batch' && baris.NomorBatch.trim() === '') {
        galat.NomorBatch = 'Isi nomor batch.';
    }

    return galat;
}

/** Baris siap kirim ke server (key = nama kolom server). */
export type MasukanBarisPembelian = {
    UuidProduk: string;
    UuidProdukSatuan: string | null;
    Jumlah: string;
    Harga: string;
    Diskon: string;
    NomorBatch?: string | null;
    TanggalKedaluwarsa?: string | null;
    NomorSeri?: string[];
};

/** Baris siap kirim (key = nama kolom server). */
export function SusunMasukanBaris(baris: BarisIsianBebas, pelacakan: boolean): MasukanBarisPembelian {
    return {
        UuidProduk: baris.UuidProduk,
        UuidProdukSatuan: baris.UuidProdukSatuan,
        Jumlah: baris.Jumlah,
        Harga: baris.Harga === '' ? '0' : baris.Harga,
        Diskon: baris.Diskon === '' ? '0' : baris.Diskon,
        ...(pelacakan
            ? {
                  NomorBatch: baris.Pelacakan === 'Batch' ? baris.NomorBatch.trim() : null,
                  TanggalKedaluwarsa:
                      baris.Pelacakan === 'Batch' && baris.TanggalKedaluwarsa !== '' ? baris.TanggalKedaluwarsa : null,
                  NomorSeri: baris.Pelacakan === 'Seri' ? baris.NomorSeri : [],
              }
            : {}),
    };
}

/** Status sisa umur hutang → jenis label. */
export function AmbilJenisUmur(umur: string | null): 'sukses' | 'peringatan' | 'bahaya' | 'netral' {
    if (umur === null || umur === 'BelumJatuhTempo') {
        return 'netral';
    }

    return umur === 'Hari0Sampai30' ? 'peringatan' : 'bahaya';
}

/** URL cari produk pembelian (produk berstok + satuan beli). */
export function BuatUrlCariProdukPembelian(
    kata: string,
    uuidGudang: string | null,
    uuidPemasok?: string | null,
): string {
    const parameter = new URLSearchParams({ kata, batas: '20' });

    if (uuidGudang) {
        parameter.set('gudang', uuidGudang);
    }

    if (uuidPemasok) {
        parameter.set('pemasok', uuidPemasok);
    }

    return `/kelola/pembelian/produk/cari?${parameter.toString()}`;
}
