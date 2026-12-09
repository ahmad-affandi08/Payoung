import { cleanup, fireEvent, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import { BuatBarisDariProduk } from '@/Komponen/Pembelian/AturanPembelian';
import IsianBarisPembelian from '@/Komponen/Pembelian/IsianBarisPembelian';
import type { BarisIsianBebas } from '@/Tipe/Pembelian';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

/*
 * D-388: belanja banyak (1.450 g selada) cukup diisi jumlah dan total di nota. Harga per satuan dihitung sendiri,
 * dan sebaliknya mengubah harga per satuan menghitung ulang total.
 */
const Selada = BuatBarisDariProduk({
    Uuid: '01J9PRD0000000000000000126',
    Nama: 'Selada Romaine',
    Sku: 'PRD-000126',
    Pelacakan: 'Tidak',
    SimbolSatuan: 'g',
    BolehDesimal: true,
    Satuan: [],
    HargaBeliTerakhir: null,
});

function Pembungkus() {
    const [baris, AturBaris] = useState<BarisIsianBebas[]>([Selada]);

    return (
        <IsianBarisPembelian
            judul="Barang belanja"
            baris={baris}
            saatBerubah={AturBaris}
            uuidGudang="01J9GDG0000000000000000001"
            pelacakan={false}
            periksa={false}
            galatServer={{}}
            maksimal={500}
        />
    );
}

const Isian = (nama: string) => screen.getByRole('textbox', { name: nama }) as HTMLInputElement;

describe('Isian baris pembelian: total di nota (D-388)', () => {
    afterEach(cleanup);

    it('jumlah + total → harga per satuan terisi, total tidak berubah, dan ikut jumlah baru', () => {
        RenderUji(<Pembungkus />);

        fireEvent.change(Isian('Jumlah Selada Romaine'), { target: { value: '1450' } });
        fireEvent.change(Isian('Total Selada Romaine'), { target: { value: '21750' } });
        expect(Isian('Harga Selada Romaine').value).toBe('15');
        expect(Isian('Total Selada Romaine').value).toBe('21.750');

        // Total tidak habis dibagi: harga dibulatkan ke atas, selisih masuk diskon, total tetap angka nota.
        fireEvent.change(Isian('Total Selada Romaine'), { target: { value: '20000' } });
        expect(Isian('Harga Selada Romaine').value).toBe('13,80');
        expect(Isian('Diskon Selada Romaine').value).toBe('10');
        expect(Isian('Total Selada Romaine').value).toBe('20.000');

        fireEvent.change(Isian('Jumlah Selada Romaine'), { target: { value: '1000' } });
        expect(Isian('Harga Selada Romaine').value).toBe('20');
        expect(Isian('Total Selada Romaine').value).toBe('20.000');
        expect(screen.getByText('Isi harga per satuan atau total di nota. Yang lain dihitung otomatis.')).toBeTruthy();
    });

    it('mengisi harga per satuan menghitung total seperti biasa', () => {
        RenderUji(<Pembungkus />);

        fireEvent.change(Isian('Jumlah Selada Romaine'), { target: { value: '40' } });
        fireEvent.change(Isian('Harga Selada Romaine'), { target: { value: '1000' } });
        expect(Isian('Total Selada Romaine').value).toBe('40.000');
    });
});
