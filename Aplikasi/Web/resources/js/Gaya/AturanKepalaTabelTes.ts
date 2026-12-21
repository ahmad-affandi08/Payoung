/// <reference types="node" />
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

/*
 * Penjaga "teks kepala tabel tebal, diatur dari komponen" (PRD v1.78).
 * - TableHead (Komponen/Ui/table.tsx) memakai font-bold; TabelData tidak menimpanya.
 * - Halaman & komponen lain tidak menimpa ketebalan TableHead (font-semibold/font-medium) langsung di tag-nya.
 */

// Vitest berjalan dari akar Aplikasi/Web (lokasi vite.config.ts).
const AKAR_JS = join(process.cwd(), 'resources', 'js');

function AmbilBerkasTsx(folder: string): string[] {
    return readdirSync(folder, { withFileTypes: true }).flatMap((entri) => {
        const path = join(folder, entri.name);
        if (entri.isDirectory()) {
            return AmbilBerkasTsx(path);
        }

        return entri.name.endsWith('.tsx') && !entri.name.endsWith('Tes.tsx') ? [path] : [];
    });
}

describe('Kepala tabel tebal', () => {
    it('TableHead memakai font-bold dan kelas kepala TabelData tidak menimpanya', () => {
        const tabel = readFileSync(join(AKAR_JS, 'Komponen', 'Ui', 'table.tsx'), 'utf8');
        const tabelData = readFileSync(join(AKAR_JS, 'Komponen', 'TabelData', 'TabelData.tsx'), 'utf8');

        expect(/function TableHead[\s\S]*?font-bold/.test(tabel)).toBe(true);
        expect(/const kelasKepala = '[^']*font-(semibold|medium|normal)/.test(tabelData)).toBe(false);
    });

    it('kepala TabelData memakai gaya bersama kepala-tabel: tanpa uppercase, tanpa warna teks per-kolom (D-409)', () => {
        const tabelData = readFileSync(join(AKAR_JS, 'Komponen', 'TabelData', 'TabelData.tsx'), 'utf8');
        const css = readFileSync(join(AKAR_JS, 'Gaya', 'Aplikasi.css'), 'utf8');
        const kelas = /const kelasKepala = '([^']*)'/.exec(tabelData)?.[1] ?? '';

        expect(kelas).toContain('kepala-tabel');
        expect(kelas).not.toMatch(/uppercase|text-teks-/);
        // Satu gaya untuk semua kolom: tombol urut tidak boleh punya kelas huruf sendiri.
        expect(
            /\.kepala-tabel,\s*\.tabel-form thead th \{[^}]*var\(--color-brand\)[^}]*var\(--color-aksen\)/s.test(css) ||
                (/--color-aksen/.test(css) && /\.kepala-tabel/.test(css)),
        ).toBe(true);
    });

    it('tidak ada tag TableHead di luar Komponen/Ui yang menimpa ketebalan dengan font-semibold/font-medium', () => {
        const pelanggar = [...AmbilBerkasTsx(join(AKAR_JS, 'Halaman')), ...AmbilBerkasTsx(join(AKAR_JS, 'Komponen'))]
            .filter((path) => !path.includes(`${join('Komponen', 'Ui')}`))
            .filter((path) => /<TableHead\b[^>]*font-(semibold|medium)\b/.test(readFileSync(path, 'utf8')))
            .map((path) => relative(AKAR_JS, path));

        expect(pelanggar).toEqual([]);
    });
});
