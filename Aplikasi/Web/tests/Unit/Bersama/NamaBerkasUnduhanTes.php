<?php

declare(strict_types=1);

use App\Domain\Bersama\Laporan\NamaBerkasUnduhan;

/*
 * D-414: nama berkas unduhan "Judul - Usaha - Periode". Satu pembuat untuk semua jalur unduhan.
 */
describe('NamaBerkasUnduhan', function (): void {
    it('meringkas periode: bulan disingkat, tahun yang sama ditulis sekali, satu tanggal tetap utuh', function (): void {
        expect(NamaBerkasUnduhan::Ringkas('01 Oktober 2026 - 31 Oktober 2026'))->toBe('01 Okt s.d. 31 Okt 2026')
            ->and(NamaBerkasUnduhan::Ringkas('15 Desember 2026 - 03 Januari 2027'))->toBe('15 Des 2026 s.d. 03 Jan 2027')
            ->and(NamaBerkasUnduhan::Ringkas('20/10/2026'))->toBe('20 Okt 2026')
            ->and(NamaBerkasUnduhan::Ringkas('2026-09-01 - 2026-09-30'))->toBe('01 Sep s.d. 30 Sep 2026');
    });

    it('menyusun nama: bagian kosong dilewati, karakter terlarang dan huruf bukan ASCII dibersihkan', function (): void {
        expect(NamaBerkasUnduhan::Susun('Laporan | Detail', 'Kopi & Roti "Ibu" / Cabang', ''))->toBe('Laporan - Detail - Kopi dan Roti Ibu Cabang')
            ->and(NamaBerkasUnduhan::Susun('Rekap', 'Café Ñandú', '01 Okt 2026'))->toBe('Rekap - Cafe Nandu - 01 Okt 2026')
            ->and(NamaBerkasUnduhan::Susun('', '', ''))->toBe('Laporan')
            ->and(mb_strlen(NamaBerkasUnduhan::Susun(str_repeat('Panjang ', 40))))->toBeLessThanOrEqual(140);
    });

    it('header unduhan memakai nama aman dan ekstensi bersih', function (): void {
        expect(NamaBerkasUnduhan::Disposisi("Rekap; \"rahasia\"\r\nX: y", 'xlsx'))->toBe('attachment; filename="Rekap rahasia X y.xlsx"')
            ->and(NamaBerkasUnduhan::Disposisi('Data', '.zip'))->toBe('attachment; filename="Data.zip"');
    });

    it('merapikan nama lama berbentuk slug menjadi kalimat dan memuat tanggal hari ini', function (): void {
        $hari = NamaBerkasUnduhan::Tanggal(now('Asia/Jakarta'));

        expect(NamaBerkasUnduhan::Rapikan('templat-impor-produk'))->toBe("Templat Impor Produk - {$hari}")
            ->and(NamaBerkasUnduhan::Rapikan('TemplatImporPelanggan'))->toBe("Templat Impor Pelanggan - {$hari}")
            ->and(NamaBerkasUnduhan::Rapikan('Faktur Pajak Keluaran', '01 Sep s.d. 30 Sep 2026'))->toBe('Faktur Pajak Keluaran - 01 Sep s.d. 30 Sep 2026');
    });
});
