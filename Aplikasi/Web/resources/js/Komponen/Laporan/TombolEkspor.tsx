import { ChevronDownIcon, DownloadIcon, FileSpreadsheetIcon, FileTextIcon, PrinterIcon } from 'lucide-react';

import { Button } from '@/Komponen/Ui/button';
import { cn } from '@/Komponen/Ui/utils';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Komponen/Ui/dropdown-menu';

/** Ukuran sama dengan `Tombol` (h-8, 44px di layar sentuh) supaya sejajar dengan tombol aksi di sebelahnya. */
const kelasTombol = 'h-8 pointer-coarse:h-11 px-4 text-label font-semibold';

export type FormatEkspor = 'xlsx' | 'csv' | 'cetak';

type PropsTombolEkspor = {
    /** Alamat ekspor tanpa query, mis. `/kelola/laporan/penjualan/ekspor`. */
    alamat: string;
    /** Query saringan halaman (tanpa `format`). */
    query?: string;
    label?: string;
    nonaktif?: boolean;
    /** Format yang ditawarkan; bawaan ketiganya (D-43). */
    format?: readonly FormatEkspor[];
    className?: string;
};

const DAFTAR_FORMAT: Record<FormatEkspor, { judul: string; ikon: typeof DownloadIcon }> = {
    xlsx: { judul: 'Excel', ikon: FileSpreadsheetIcon },
    csv: { judul: 'CSV', ikon: FileTextIcon },
    cetak: { judul: 'PDF', ikon: PrinterIcon },
};

/** Alamat unduhan satu format: menambahkan `format` ke query saringan halaman. */
export function BuatAlamatEkspor(alamat: string, query: string, format: FormatEkspor): string {
    const parameter = new URLSearchParams(query);
    parameter.set('format', format);

    return `${alamat}?${parameter.toString()}`;
}

/**
 * Tombol ekspor seragam semua laporan (D-43): satu tombol "Ekspor" dengan pilihan Excel, CSV, dan PDF (halaman cetak). Excel dan CSV yang terlalu besar dialihkan server ke Pusat Unduhan (D-430).
 * Semua pilihan memakai saringan halaman yang sedang aktif. Pilihan cetak dibuka di tab baru.
 */
export default function TombolEkspor({
    alamat,
    query = '',
    label = 'Ekspor',
    nonaktif = false,
    format = ['xlsx', 'csv', 'cetak'],
    className,
}: PropsTombolEkspor) {
    if (nonaktif) {
        return (
            <Button type="button" variant="outline" disabled className={cn(kelasTombol, className)}>
                <DownloadIcon aria-hidden="true" />
                {label}
            </Button>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="outline" className={cn(kelasTombol, className)}>
                    <DownloadIcon aria-hidden="true" />
                    {label}
                    <ChevronDownIcon aria-hidden="true" className="size-3.5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {format.map((jenis) => {
                    const { judul, ikon: Ikon } = DAFTAR_FORMAT[jenis];

                    return (
                        <DropdownMenuItem key={jenis} asChild className="cursor-pointer gap-3">
                            <a
                                href={BuatAlamatEkspor(alamat, query, jenis)}
                                {...(jenis === 'cetak' ? { target: '_blank', rel: 'noopener' } : {})}
                            >
                                <Ikon aria-hidden="true" className="size-4 shrink-0 text-teks-sekunder" />
                                <span className="text-label font-semibold text-teks-utama">{judul}</span>
                            </a>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
