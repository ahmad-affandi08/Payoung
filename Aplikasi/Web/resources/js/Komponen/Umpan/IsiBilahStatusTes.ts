import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

/*
 * D-378: `Pemberitahuan` adalah bilah status gelap (D-193) untuk satu kalimat ringkas. Isi yang membawa warna teks gelap
 * atau tata letak rincian (daftar label-nilai, tabel, kartu) jadi gelap di atas gelap dan tak terbaca, seperti rincian
 * void di detail penjualan. Rincian taruh di `Panel` terang di bawah bilahnya. Tautan (`<a>`/`<Link>`) boleh berkelas
 * apa pun karena bilah memberinya warna aksen.
 */
const AKAR = join(__dirname, '../..');

function BerkasSumber(folder: string): string[] {
    return readdirSync(folder, { withFileTypes: true }).flatMap((isi) => {
        const jalur = join(folder, isi.name);

        if (isi.isDirectory()) {
            return BerkasSumber(jalur);
        }

        return isi.name.endsWith('.tsx') && !isi.name.endsWith('Tes.tsx') ? [jalur] : [];
    });
}

const POLA_BLOK = /<Pemberitahuan\b[^>]*>([\s\S]*?)<\/Pemberitahuan>/g;
const POLA_RINCIAN = /<(dl|table|Table|Card|Panel|TabelData|Nilai)\b/g;
const POLA_WARNA_GELAP =
    /<(\w+)\b[^>]*className=(?:"[^"]*|\{[^}]*)\b(text-teks-utama|text-teks-sekunder|text-brand(?:-gelap)?|text-peringatan|text-bahaya|text-sukses|text-info)\b/g;

describe('Isi bilah status gelap (D-378)', () => {
    it('Pemberitahuan tidak memuat rincian terstruktur atau teks berwarna gelap (kecuali tautan)', () => {
        const pelanggaran: string[] = [];

        for (const berkas of BerkasSumber(AKAR)) {
            const sumber = readFileSync(berkas, 'utf8');

            for (const blok of sumber.matchAll(POLA_BLOK)) {
                const isi = blok[1] ?? '';
                const baris = sumber.slice(0, blok.index).split('\n').length;
                const tempat = `${relative(AKAR, berkas)}:${String(baris)}`;

                for (const r of isi.matchAll(POLA_RINCIAN)) {
                    pelanggaran.push(`${tempat} <${r[1] ?? ''}>`);
                }

                for (const w of isi.matchAll(POLA_WARNA_GELAP)) {
                    if (w[1] !== 'a' && w[1] !== 'Link') {
                        pelanggaran.push(`${tempat} <${w[1] ?? ''}> ${w[2] ?? ''}`);
                    }
                }
            }
        }

        expect(pelanggaran).toEqual([]);
    });
});
