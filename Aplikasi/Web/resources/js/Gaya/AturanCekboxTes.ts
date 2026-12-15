/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

/*
 * Penjaga gaya cekbox seragam (D-410). Komponen/Ui/checkbox.tsx hasil CLI shadcn tidak disentuh, gayanya dipasang
 * terpusat di Gaya/Aplikasi.css lewat [data-slot='checkbox'].
 */
const css = readFileSync(join(process.cwd(), 'resources', 'js', 'Gaya', 'Aplikasi.css'), 'utf8');
const mulai = css.indexOf("[data-slot='checkbox'] {");
const blok = mulai === -1 ? '' : css.slice(mulai, css.indexOf('/*\n * Tabel dokumen bertumpuk', mulai));

describe('Cekbox seragam', () => {
    it('berukuran 20px, bersudut 6px, bergaris input, tanpa bayangan masuk', () => {
        expect(blok).toContain('width: 1.25rem');
        expect(blok).toContain('border-radius: 6px');
        expect(blok).toContain('var(--color-garis-input)');
        expect(blok).toContain('box-shadow: none');
    });

    it('tercentang berisi brand, sebagian memakai garis datar, dan kepala tabel gelap membaliknya', () => {
        expect(blok).toMatch(/\[data-state='checked'\][\s\S]*background: var\(--color-brand\)/);
        expect(blok).toContain("&[data-state='indeterminate']::after");
        expect(blok).toMatch(/\.kepala-tabel \[data-slot='checkbox'\]/);
    });
});
