import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanJadwalKerja from '@/Halaman/Kelola/Karyawan/Jadwal';
import { KalimatKekurangan } from '@/Komponen/Karyawan/Jadwal/PanelPerhatianJadwal';
import { CekBarisKebutuhan } from '@/Komponen/Karyawan/Jadwal/DialogKebutuhanStaf';
import { OpsiBulanIsiMassal } from '@/Komponen/Karyawan/Jadwal/DialogIsiMassal';
import { AturHalamanUji, RenderUji, TambahPropsHalamanUji, tiruanRouter } from '@/Komponen/Katalog/TiruanInertia';
import {
    AdaGalatJam,
    BuatIsian,
    CekJam,
    FormatTanggalPendek,
    GeserTanggal,
    NamaHariDariTanggal,
    RapikanJam,
    SusunSelBerubah,
} from '@/Fitur/Karyawan/LogikaJadwal';
import type { BarisJadwal, DataJadwalMingguan, PropsJadwalKerja } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

const Outlet = { Uuid: '01J9OTL0000000000000000001', Nama: 'Kopi Senja Solo Baru' };
const Hari = ['2026-09-21', '2026-09-22', '2026-09-23', '2026-09-24', '2026-09-25', '2026-09-26', '2026-09-27'];
const Pagi = {
    Uuid: '01J9SHF0000000000000000001',
    Nama: 'Pagi',
    JamMulai: '08:00',
    JamSelesai: '16:00',
    Aktif: true,
    Urutan: 0,
};

function BarisJadwalUji(): BarisJadwal {
    return {
        Uuid: '01J9KRY0000000000000000001',
        Nama: 'Dimas Pratama Wicaksono Adiwijaya',
        Jabatan: 'Barista',
        Aktif: true,
        Cuti: { '2026-09-23': { Jenis: 'Sakit', Berbayar: true } },
        TidakBisa: [],
        HariLibur: [],
        UpahSejam: null,
        Jadwal: {
            ...Object.fromEntries(Hari.map((t) => [t, []])),
            '2026-09-21': [
                {
                    Uuid: '01J9JDW0000000000000000001',
                    JamMulai: '08:00',
                    JamSelesai: '16:00',
                    OutletLain: false,
                    UuidShift: Pagi.Uuid,
                    Draf: false,
                    Konfirmasi: null,
                    AlasanTolak: null,
                },
            ],
            '2026-09-22': [
                {
                    Uuid: '01J9JDW0000000000000000002',
                    JamMulai: '09:00',
                    JamSelesai: '17:00',
                    OutletLain: true,
                    UuidShift: null,
                    Draf: false,
                    Konfirmasi: null,
                    AlasanTolak: null,
                },
            ],
        },
    };
}

function PropsUji(sambungan: Partial<DataJadwalMingguan> = {}, lain: Partial<PropsJadwalKerja> = {}): PropsJadwalKerja {
    return {
        OpsiOutlet: [Outlet],
        UuidOutlet: Outlet.Uuid,
        Senin: '2026-09-21',
        HariIni: '2026-09-21',
        Jadwal: {
            Hari,
            Baris: [BarisJadwalUji()],
            ShiftKerja: [Pagi],
            Kebutuhan: [],
            Kekurangan: [],
            TukarShift: [],
            ShiftTerbuka: [],
            JumlahDraf: 0,
            Aturan: {
                BatasJamMingguan: 40,
                JedaIstirahatMinimalJam: 8,
                JadwalPerluTerbit: false,
                LiburMinimalPerMinggu: null,
                TargetPersenBiayaStaf: null,
            },
            ...sambungan,
        },
        Penjualan: null,
        Izin: { Kelola: true, Gaji: false, Penjualan: false },
        ...lain,
    };
}

const SelRabu = 'Ubah jadwal Dimas Pratama Wicaksono Adiwijaya, Rabu 23 Sep: libur';

describe('Jadwal kerja (F-18, D-251)', () => {
    beforeEach(() => {
        AturHalamanUji({}, '/kelola/karyawan/jadwal');
        TambahPropsHalamanUji({ WhatsappTersedia: true });
        window.history.replaceState({}, '', '/kelola/karyawan/jadwal');
        vi.clearAllMocks();
    });
    afterEach(() => cleanup());

    it('bantuan: geser tanggal, cek dan rapikan jam, nama hari, tanggal pendek', () => {
        expect(GeserTanggal('2026-09-28', -7)).toBe('2026-09-21');
        expect(GeserTanggal('2026-12-28', 7)).toBe('2027-01-04');
        expect([CekJam('08:00'), CekJam('24:00'), CekJam('8:00')]).toEqual([true, false, false]);
        expect([RapikanJam('800'), RapikanJam('0830'), RapikanJam('08:30')]).toEqual(['08:00', '08:30', '08:30']);
        expect([NamaHariDariTanggal('2026-09-21'), NamaHariDariTanggal('2026-09-27')]).toEqual(['Senin', 'Minggu']);
        expect(FormatTanggalPendek('2026-09-07')).toBe('7 Sep');
    });

    it('sel berubah: banyak shift per hari, hapus, outlet lain dilewati, urutan jam tidak memengaruhi', () => {
        const b = BarisJadwalUji();
        const isian = BuatIsian([b]);
        // Libur diberi satu baris kosong supaya jam bisa langsung diketik. Shift outlet lain tidak masuk isian.
        expect(isian[b.Uuid]?.['2026-09-23']).toEqual([{ JamMulai: '', JamSelesai: '', UuidShift: null }]);
        expect(isian[b.Uuid]?.['2026-09-22']).toEqual([{ JamMulai: '', JamSelesai: '', UuidShift: null }]);
        expect(SusunSelBerubah([b], isian)).toEqual([]);

        isian[b.Uuid] = {
            ...isian[b.Uuid],
            '2026-09-21': [{ JamMulai: '', JamSelesai: '', UuidShift: null }],
            '2026-09-23': [
                { JamMulai: '08:00', JamSelesai: '12:00', UuidShift: null },
                { JamMulai: '17:00', JamSelesai: '21:00', UuidShift: null },
            ],
            '2026-09-22': [{ JamMulai: '10:00', JamSelesai: '18:00', UuidShift: null }],
        };
        expect(SusunSelBerubah([b], isian)).toEqual([
            { UuidKaryawan: b.Uuid, Tanggal: '2026-09-21', Shift: [] },
            {
                UuidKaryawan: b.Uuid,
                Tanggal: '2026-09-23',
                Shift: [
                    { JamMulai: '08:00', JamSelesai: '12:00', UuidShift: null },
                    { JamMulai: '17:00', JamSelesai: '21:00', UuidShift: null },
                ],
            },
        ]);
        expect(
            AdaGalatJam([
                {
                    UuidKaryawan: b.Uuid,
                    Tanggal: '2026-09-23',
                    Shift: [{ JamMulai: '08:00', JamSelesai: '', UuidShift: null }],
                },
            ]),
        ).toBe(true);
    });

    it('D-361: klik sel membuka pengubah, simpan mengirim daftar shift sel yang berubah. Sel outlet lain terkunci', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        expect(screen.getByText('Outlet lain')).toBeTruthy();
        expect(screen.getByText('09:00–17:00')).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Selasa 22 Sep/ })).toBeNull();
        const simpan = screen.getByRole('button', { name: 'Simpan jadwal' });
        expect((simpan as HTMLButtonElement).disabled).toBe(true);
        fireEvent.click(screen.getByRole('button', { name: SelRabu }));
        // Rabu Dimas sakit: peringatan tampil, tetapi jadwal tetap boleh disimpan.
        expect(screen.getByText(/Sedang sakit hari ini/)).toBeTruthy();
        fireEvent.change(screen.getByLabelText('Dimas Pratama Wicaksono Adiwijaya Rabu mulai'), {
            target: { value: '07:30' },
        });
        expect((simpan as HTMLButtonElement).disabled).toBe(true);
        expect(screen.getByText(/isi keduanya atau kosongkan keduanya/)).toBeTruthy();
        fireEvent.change(screen.getByLabelText('Dimas Pratama Wicaksono Adiwijaya Rabu selesai'), {
            target: { value: '15:30' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Selesai' }));
        expect(screen.getByText('Belum disimpan')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Simpan jadwal' }));
        expect(tiruanRouter.put).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal',
            {
                UuidOutlet: Outlet.Uuid,
                Senin: '2026-09-21',
                Sel: [
                    {
                        UuidKaryawan: '01J9KRY0000000000000000001',
                        Tanggal: '2026-09-23',
                        Shift: [{ JamMulai: '07:30', JamSelesai: '15:30', UuidShift: null }],
                    },
                ],
            },
            expect.anything(),
        );
    });

    it('isian dimuat ulang saat jadwal dari server berubah, tetapi ketikan dipertahankan bila jadwalnya sama', () => {
        const klien = new QueryClient();
        // Struktur pohon sama dengan RenderUji (penyedia lalu halaman), supaya halaman tidak dipasang ulang.
        const Bungkus = (props: PropsJadwalKerja) => (
            <QueryClientProvider client={klien}>
                <HalamanJadwalKerja {...props} />
            </QueryClientProvider>
        );
        const { rerender: Ulangi } = RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        fireEvent.click(screen.getByRole('button', { name: SelRabu }));
        const label = 'Dimas Pratama Wicaksono Adiwijaya Rabu mulai';
        fireEvent.change(screen.getByLabelText(label), { target: { value: '07:30' } });

        // Jadwal server sama (misal simpan gagal): ketikan tetap.
        Ulangi(Bungkus(PropsUji()));
        expect((screen.getByLabelText(label) as HTMLInputElement).value).toBe('07:30');

        // Server mengisi Rabu (misal isi massal): isian ikut server dan tidak ada perubahan tertunda.
        const baris = BarisJadwalUji();
        baris.Jadwal['2026-09-23'] = [
            {
                Uuid: '01J9JDW0000000000000000003',
                JamMulai: '13:00',
                JamSelesai: '21:00',
                OutletLain: false,
                UuidShift: null,
                Draf: false,
                Konfirmasi: null,
                AlasanTolak: null,
            },
        ];
        Ulangi(Bungkus(PropsUji({ Baris: [baris] })));
        expect((screen.getByLabelText(label) as HTMLInputElement).value).toBe('13:00');
        fireEvent.click(screen.getByRole('button', { name: 'Selesai' }));
        expect((screen.getByRole('button', { name: 'Simpan jadwal' }) as HTMLButtonElement).disabled).toBe(true);
    });

    it('D-369: sel kosong di hari libur tetap bertuliskan "Libur tetap", kurang libur diperingatkan di nama karyawan', () => {
        const baris = BarisJadwalUji();
        const isiSemua = Object.fromEntries(
            Hari.map((t, i) => [
                t,
                [
                    {
                        ...(baris.Jadwal['2026-09-21']?.[0] ?? ({} as never)),
                        Uuid: `01J9JDW00000000000000000${i}A`,
                        OutletLain: false,
                    },
                ],
            ]),
        );
        RenderUji(
            <HalamanJadwalKerja
                {...PropsUji({
                    Baris: [{ ...baris, Cuti: {}, HariLibur: [7], Jadwal: { ...isiSemua, '2026-09-27': [] } }],
                    Aturan: {
                        BatasJamMingguan: null,
                        JedaIstirahatMinimalJam: null,
                        JadwalPerluTerbit: false,
                        TargetPersenBiayaStaf: null,
                        LiburMinimalPerMinggu: 2,
                    },
                })}
            />,
        );
        expect(screen.getAllByText('Libur tetap').length).toBeGreaterThan(0);
        expect(screen.getAllByText('Masuk 6 hari, libur kurang dari 2 hari').length).toBeGreaterThan(0);
    });

    it('menampilkan nama shift pada jam yang berasal dari shift bernama', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        expect(screen.getAllByText('Pagi').length).toBeGreaterThan(0);
    });

    it('Salin minggu lalu ada di menu Atur dan tidak ada lagi tombol pola', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        expect(screen.queryByRole('button', { name: 'Terapkan pola' })).toBeNull();
        fireEvent.pointerDown(screen.getByRole('button', { name: 'Atur' }), { button: 0, ctrlKey: false });
        expect(screen.queryByRole('menuitem', { name: 'Pola berulang' })).toBeNull();
        fireEvent.click(screen.getByRole('menuitem', { name: 'Salin minggu lalu' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/salin',
            { UuidOutlet: Outlet.Uuid, Senin: '2026-09-21' },
            expect.anything(),
        );
    });

    it('tombol Kirim ke karyawan memanggil rute yang tepat', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        fireEvent.click(screen.getByRole('button', { name: 'Kirim ke karyawan' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/umumkan',
            { UuidOutlet: Outlet.Uuid, Senin: '2026-09-21' },
            expect.anything(),
        );
    });

    it('D-299: Kirim ke karyawan (WhatsApp) hilang bila layanan WhatsApp tidak tersedia', () => {
        TambahPropsHalamanUji({ WhatsappTersedia: false });
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);

        expect(screen.queryByRole('button', { name: 'Kirim ke karyawan' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Isi massal' })).toBeTruthy();
    });

    it('menampilkan kekurangan staf dan menyetujui tukar shift', () => {
        const kurang = {
            Tanggal: '2026-09-21',
            JamMulai: '10:00',
            JamSelesai: '14:00',
            Minimal: 2,
            Terjadwal: 1,
            Kurang: 1,
        };
        RenderUji(
            <HalamanJadwalKerja
                {...PropsUji({
                    Kekurangan: [kurang],
                    TukarShift: [
                        {
                            Uuid: '01J9TKR0000000000000000001',
                            Pemohon: 'Rina',
                            Rekan: 'Dimas',
                            Tanggal: '2026-09-24',
                            JamMulai: '08:00',
                            JamSelesai: '16:00',
                            TukarDengan: null,
                            Alasan: 'Ada acara keluarga',
                        },
                    ],
                })}
            />,
        );
        expect(KalimatKekurangan(kurang)).toBe('Senin 21 Sep 10:00–14:00: kurang 1 orang (terjadwal 1 dari minimal 2)');
        expect(screen.getByText(/kurang 1 orang/)).toBeTruthy();
        expect(screen.getByText(/Ada acara keluarga/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/tukar-shift/01J9TKR0000000000000000001/putuskan',
            { Setuju: true },
            expect.anything(),
        );
    });

    it('bantuan dialog: validasi baris kebutuhan staf', () => {
        const sah = { HariKe: '1', JamMulai: '10:00', JamSelesai: '14:00', Minimal: '2' };
        expect([
            CekBarisKebutuhan(sah),
            CekBarisKebutuhan({ ...sah, JamSelesai: '09:00' }),
            CekBarisKebutuhan({ ...sah, Minimal: '0' }),
            CekBarisKebutuhan({ ...sah, JamMulai: '' }),
        ]).toEqual([true, false, false, false]);
    });

    it('menu Atur membuka dialog kebutuhan staf dan isi massal mengirim shift, karyawan, dan hari', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        fireEvent.click(screen.getByRole('button', { name: 'Isi massal' }));
        fireEvent.click(screen.getByRole('button', { name: 'Pilih semua karyawan' }));
        fireEvent.click(screen.getByRole('button', { name: 'Senin sampai Sabtu' }));
        fireEvent.click(screen.getByRole('button', { name: 'Isi jadwal' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/isi-massal',
            {
                UuidOutlet: Outlet.Uuid,
                Senin: '2026-09-21',
                UuidShift: Pagi.Uuid,
                UuidKaryawan: ['01J9KRY0000000000000000001'],
                Tanggal: Hari.slice(0, 6),
            },
            expect.anything(),
        );
    });

    it('D-343: isi massal sebulan mengirim bulan dan hari pekan, pilihan bulan melewati pergantian tahun', () => {
        expect(OpsiBulanIsiMassal('2026-11-30').map((o) => o.Label)).toEqual([
            'November 2026',
            'Desember 2026',
            'Januari 2027',
        ]);
        expect(OpsiBulanIsiMassal('2026-11-30').map((o) => o.Nilai)).toEqual(['2026-11', '2026-12', '2027-01']);

        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        fireEvent.click(screen.getByRole('button', { name: 'Isi massal' }));
        fireEvent.click(screen.getByRole('combobox', { name: /Untuk/ }));
        fireEvent.click(screen.getByRole('option', { name: 'Sebulan penuh' }));
        fireEvent.click(screen.getByRole('button', { name: 'Pilih semua karyawan' }));
        fireEvent.click(screen.getByRole('button', { name: 'Senin sampai Sabtu' }));
        fireEvent.click(screen.getByRole('button', { name: 'Isi jadwal' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/isi-massal',
            {
                UuidOutlet: Outlet.Uuid,
                Bulan: '2026-09',
                UuidShift: Pagi.Uuid,
                UuidKaryawan: ['01J9KRY0000000000000000001'],
                HariPekan: [1, 2, 3, 4, 5, 6],
            },
            expect.anything(),
        );
    });

    it('D-361: draf diterbitkan dari tombol utama, opsional sekalian dikirim WhatsApp', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji({ JumlahDraf: 3 })} />);
        expect(screen.getByText('3 shift masih draf')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Terbitkan 3 shift' }));
        fireEvent.click(screen.getByRole('checkbox', { name: 'Kirim juga jadwalnya lewat WhatsApp' }));
        fireEvent.click(screen.getByRole('button', { name: 'Terbitkan jadwal' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/terbitkan',
            { UuidOutlet: Outlet.Uuid, Senin: '2026-09-21', Kirim: true },
            expect.anything(),
        );
    });

    it('D-361: susun otomatis meminta konfirmasi lalu memanggil rute susun', () => {
        RenderUji(<HalamanJadwalKerja {...PropsUji()} />);
        fireEvent.click(screen.getByRole('button', { name: 'Susun otomatis' }));
        fireEvent.click(screen.getByRole('button', { name: 'Susun jadwal' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/susun-otomatis',
            { UuidOutlet: Outlet.Uuid, Senin: '2026-09-21' },
            expect.anything(),
        );
    });

    it('D-361: shift kosong dibuat dari kisi, yang diambil karyawan bisa diberikan', () => {
        RenderUji(
            <HalamanJadwalKerja
                {...PropsUji({
                    ShiftTerbuka: [
                        {
                            Uuid: '01J9SKS0000000000000000001',
                            Tanggal: '2026-09-26',
                            JamMulai: '17:00',
                            JamSelesai: '22:00',
                            Catatan: null,
                            Status: 'Diajukan',
                            Label: 'Menunggu persetujuan',
                            Pengaju: 'Rina Kartika',
                        },
                    ],
                })}
            />,
        );
        expect(screen.getByText(/mengambil/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Berikan shift' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/shift-kosong/01J9SKS0000000000000000001/putuskan',
            { Setuju: true },
            expect.anything(),
        );

        fireEvent.click(screen.getByRole('button', { name: 'Buat shift kosong 27 Sep' }));
        fireEvent.change(screen.getByLabelText(/Berapa orang/), { target: { value: '2' } });
        fireEvent.click(screen.getByRole('button', { name: 'Buat shift kosong' }));
        expect(tiruanRouter.post).toHaveBeenCalledWith(
            '/kelola/karyawan/jadwal/shift-kosong',
            {
                UuidOutlet: Outlet.Uuid,
                Tanggal: '2026-09-27',
                JamMulai: '08:00',
                JamSelesai: '16:00',
                UuidShift: Pagi.Uuid,
                Jumlah: 2,
                Catatan: '',
            },
            expect.anything(),
        );
    });

    it('D-361: biaya staf dan persen penjualan hanya tampil bagi yang berhak', () => {
        const baris = { ...BarisJadwalUji(), UpahSejam: '20000.00' };
        RenderUji(
            <HalamanJadwalKerja
                {...PropsUji(
                    {
                        Baris: [baris],
                        Aturan: {
                            BatasJamMingguan: 40,
                            JedaIstirahatMinimalJam: 8,
                            JadwalPerluTerbit: false,
                            LiburMinimalPerMinggu: null,
                            TargetPersenBiayaStaf: '25.00',
                        },
                    },
                    {
                        Izin: { Kelola: true, Gaji: true, Penjualan: true },
                        Penjualan: {
                            PerkiraanHarian: { '1': '640000.00' },
                            SaranPerJam: [],
                            TransaksiPerStafPerJam: null,
                        },
                    },
                )}
            />,
        );
        expect(screen.getByText('Perkiraan biaya staf')).toBeTruthy();
        expect(screen.getByText('Rp 160.000')).toBeTruthy();
        expect(screen.getByText('Gaji 25% dari jual')).toBeTruthy();
        // Hari tanpa jadwal: satu baris redup, tanpa deretan angka nol.
        expect(screen.getAllByText('Belum ada jadwal').length).toBeGreaterThan(0);
        expect(screen.queryByText('Gaji ± Rp 0')).toBeNull();
    });
});
