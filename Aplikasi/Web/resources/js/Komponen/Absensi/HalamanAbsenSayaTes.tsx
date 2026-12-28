import { cleanup, fireEvent, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import HalamanAbsensi from '@/Halaman/Kelola/Absen/Saya';
import HalamanAbsenTautan from '@/Halaman/Publik/Absensi';
import { AturHalamanUji, RenderUji } from '@/Komponen/Katalog/TiruanInertia';
import type { PropsAbsenSaya } from '@/Tipe/Karyawan';

vi.mock('@inertiajs/react', async () => (await import('@/Komponen/Katalog/TiruanInertia')).TiruanInertia);

// Model wajah tidak dimuat di jsdom; status mesin diatur per tes lewat `statusMesin`.
const statusMesin = vi.hoisted(() => ({ nilai: { Tahap: 'memuat', Persen: 40 } as { Tahap: string; Persen: number } }));
vi.mock('@/Fitur/Absensi/MesinWajah', () => ({
    MuatMesinWajah: vi.fn(() => new Promise(() => undefined)),
    PindaiWajah: vi.fn(),
    AmbilSwafoto: vi.fn(() => ''),
    AmbilStatusMesin: () => statusMesin.nilai,
    LanggananStatusMesin: () => () => undefined,
}));

/*
 * F-18 bagian 4 (D-37, D-180): halaman Absen berlogin. Belum ada wajah → daftar wajah (tombol aktif setelah persetujuan
 * PDP); menunggu persetujuan → info tanpa tombol absen; disetujui → satu tombol besar Absen masuk/pulang; offline →
 * banner; absen yang gagal menawarkan "Minta koreksi ke manajer".
 */
const dasar: PropsAbsenSaya = {
    NamaToko: 'Kedai Kopi Senja',
    NamaKaryawan: 'Rina Wulandari',
    AlamatModelWajah: 'https://dashboard.payoung.id/model-wajah',
    AlamatDasar: '/kelola/absen',
    Berlogin: true,
    BisaDashboard: false,
    Wajah: null,
    AbsensiTerbuka: null,
    Riwayat: [],
    JumlahFotoDaftar: 3,
    SimpanFoto: true,
};

beforeEach(() => {
    statusMesin.nilai = { Tahap: 'memuat', Persen: 40 };
    AturHalamanUji({}, '/kelola/absen');
    window.innerWidth = 360;
});

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
});

/** D-370: riwayat, jadwal, dan menu akun ada di tab navigasi bawah. */
function BukaTab(nama: 'Beranda' | 'Jadwal' | 'Riwayat' | 'Akun') {
    fireEvent.click(screen.getByRole('button', { name: nama }));
}

describe('Halaman Absen berlogin', () => {
    it('belum ada wajah: tombol rekam wajah aktif hanya setelah persetujuan pemrosesan data wajah', () => {
        RenderUji(<HalamanAbsensi {...dasar} />);

        const tombol = screen.getByRole('button', { name: /Mulai rekam wajah/ });
        expect((tombol as HTMLButtonElement).disabled).toBe(true);
        fireEvent.click(screen.getByRole('checkbox'));
        expect((tombol as HTMLButtonElement).disabled).toBe(false);
        expect(screen.queryByRole('button', { name: /Absen masuk/ })).toBeNull();
    });

    it('wajah ditolak: alasan pengelola tampil dan bisa daftar ulang', () => {
        RenderUji(
            <HalamanAbsensi {...dasar} Wajah={{ Status: 'Ditolak', Label: 'Ditolak', AlasanTolak: 'Foto gelap' }} />,
        );

        expect(screen.getByText(/Alasan pengelola: Foto gelap/)).not.toBeNull();
        expect(screen.getByRole('button', { name: /Mulai rekam wajah/ })).not.toBeNull();
    });

    it('menunggu persetujuan: tanpa tombol absen', () => {
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={{ Status: 'Menunggu', Label: 'Menunggu persetujuan', AlasanTolak: null }}
            />,
        );

        expect(screen.getByText(/menunggu persetujuan pengelola/)).not.toBeNull();
        expect(screen.queryByRole('button', { name: /Absen/ })).toBeNull();
    });

    it('wajah disetujui: tombol Absen masuk, atau Absen keluar bila masih ada absensi terbuka. Riwayat tampil', () => {
        const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} />);
        expect(screen.getByRole('button', { name: 'Absen masuk' })).not.toBeNull();
        cleanup();

        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={disetujui}
                AbsensiTerbuka={{
                    Uuid: '01K5ABSEN0000000000000000A',
                    MasukPada: '2026-10-05T01:00:00Z',
                    NamaOutlet: 'Outlet Solo',
                }}
                Riwayat={[
                    {
                        MasukPada: '2026-10-05T01:00:00Z',
                        KeluarPada: null,
                        NamaOutlet: 'Outlet Solo',
                        PerluDicek: false,
                        KeluarOtomatis: false,
                    },
                ]}
            />,
        );
        expect(screen.getByRole('button', { name: 'Absen pulang' })).not.toBeNull();
        BukaTab('Riwayat');
        expect(screen.getByText('Belum absen pulang')).not.toBeNull();
    });

    it('D-349 absen ditutup otomatis dan masih dalam jendela: ada tawaran absen pulang susulan, bukan Absen masuk', () => {
        const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={disetujui}
                PulangSusulan={{
                    Uuid: '01K5ABSEN0000000000000000A',
                    MasukPada: '2026-10-05T01:00:00Z',
                    KeluarPada: '2026-10-05T08:00:00Z',
                    SampaiPada: '2026-10-05T13:00:00Z',
                    NamaOutlet: 'Outlet Solo',
                }}
            />,
        );

        expect(screen.getByText('Absen ditutup otomatis')).not.toBeNull();
        expect(screen.getByText(/ditutup otomatis pukul 15\.00/)).not.toBeNull();
        expect(screen.getByText(/bisa sampai pukul 20\.00/)).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Absen pulang' })).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Absen masuk' })).toBeNull();
    });

    it('D-349 tanpa jendela susulan: tampilan biasa (Absen masuk)', () => {
        const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} PulangSusulan={null} />);

        expect(screen.queryByText('Absen ditutup otomatis')).toBeNull();
        expect(screen.getByRole('button', { name: 'Absen masuk' })).not.toBeNull();
    });

    it('tanpa koneksi: banner offline dan tombol absen nonaktif', () => {
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
        RenderUji(<HalamanAbsensi {...dasar} Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }} />);

        expect(screen.getByText(/Tidak ada koneksi internet/)).not.toBeNull();
        expect((screen.getByRole('button', { name: 'Absen masuk' }) as HTMLButtonElement).disabled).toBe(true);
    });

    it('sedang bekerja: status, lama bekerja berjalan, jam masuk WIB, dan riwayat berdurasi', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-10-05T04:00:00Z'));
        const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={disetujui}
                AbsensiTerbuka={{
                    Uuid: '01K5ABSEN0000000000000000A',
                    MasukPada: '2026-10-05T01:00:00Z',
                    NamaOutlet: 'Outlet Solo',
                }}
                Riwayat={[
                    {
                        MasukPada: '2026-10-04T01:00:00Z',
                        KeluarPada: '2026-10-04T09:30:00Z',
                        NamaOutlet: 'Outlet Solo',
                        PerluDicek: false,
                        KeluarOtomatis: false,
                    },
                ]}
            />,
        );

        expect(screen.getByText('Sudah bekerja')).not.toBeNull();
        expect(screen.getByText('Outlet Solo')).not.toBeNull();
        expect(screen.getByText('08.00').parentElement?.textContent).toBe('08.00 masuk');
        expect(screen.getByText('3:00:00')).not.toBeNull();
        expect(screen.getByText(/Selamat siang/)).not.toBeNull();
        BukaTab('Riwayat');
        expect(screen.getByText('8 jam 30 menit')).not.toBeNull();
        expect(screen.getByText('Selesai')).not.toBeNull();
        // Kembali ke Beranda lewat tombol Absen di tengah navigasi. Sedang bekerja: tidak memindai, absen pulang tetap digeser.
        fireEvent.click(screen.getByRole('button', { name: 'Absen' }));
        expect(screen.getByRole('button', { name: 'Absen pulang' })).not.toBeNull();
        expect(screen.queryByRole('dialog')).toBeNull();
        vi.useRealTimers();
    });

    it('belum absen tanpa jadwal: kartu "Tanpa jadwal" dan kemajuan pemindai yang disiapkan sejak halaman terbuka', () => {
        RenderUji(<HalamanAbsensi {...dasar} Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }} />);

        expect(screen.getByText('Tanpa jadwal')).not.toBeNull();
        expect(screen.getByText('Menyiapkan pemindai 40%')).not.toBeNull();
        cleanup();

        statusMesin.nilai = { Tahap: 'siap', Persen: 100 };
        RenderUji(<HalamanAbsensi {...dasar} Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }} />);
        // D-459: sudah siap = tidak perlu diberi tahu, cukup tombolnya.
        expect(screen.queryByText(/Menyiapkan pemindai/)).toBeNull();
        expect((screen.getByRole('button', { name: 'Absen masuk' }) as HTMLButtonElement).disabled).toBe(false);
        cleanup();

        statusMesin.nilai = { Tahap: 'galat', Persen: 0 };
        RenderUji(<HalamanAbsensi {...dasar} Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }} />);
        expect(screen.getByText('Pemindai gagal dimuat')).not.toBeNull();
    });

    it('mesin wajah mulai disiapkan begitu halaman terbuka, bukan saat tombol diketuk. Tidak saat offline', async () => {
        const { MuatMesinWajah } = await import('@/Fitur/Absensi/MesinWajah');
        vi.mocked(MuatMesinWajah).mockClear();

        RenderUji(<HalamanAbsensi {...dasar} Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }} />);
        expect(MuatMesinWajah).toHaveBeenCalledWith('https://dashboard.payoung.id/model-wajah');
        cleanup();

        vi.mocked(MuatMesinWajah).mockClear();
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
        RenderUji(<HalamanAbsensi {...dasar} Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }} />);
        expect(MuatMesinWajah).not.toHaveBeenCalled();
    });

    it('daftar wajah (D-370): sambutan tiga langkah, naskah persetujuan bisa dibuka, tombol menjelaskan kenapa mati', () => {
        RenderUji(<HalamanAbsensi {...dasar} />);

        expect(screen.getByText('Satu langkah lagi sebelum absen')).not.toBeNull();
        const langkah = screen.getByRole('list', { name: 'Langkah sebelum absen' });
        expect(langkah.querySelector('[aria-current="step"]')?.textContent).toContain('Rekam wajah');
        expect(langkah.textContent).toContain('3 foto dengan kamera depan');
        expect(screen.getByText('Centang persetujuan dulu.')).not.toBeNull();
        expect(screen.queryByText(/UU No. 27 Tahun 2022/)).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Baca selengkapnya' }));
        expect(screen.getByText(/UU No. 27 Tahun 2022/)).not.toBeNull();
        fireEvent.click(screen.getByRole('checkbox'));
        expect(screen.queryByText('Centang persetujuan dulu.')).toBeNull();
        // Sebelum wajah terdaftar belum ada navigasi bawah.
        expect(screen.queryByRole('navigation', { name: 'Menu absen' })).toBeNull();
    });

    it('D-250: absen yang lupa pulang tampil dengan tanggal keluarnya dan label ditutup otomatis', () => {
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }}
                Riwayat={[
                    {
                        MasukPada: '2026-10-04T01:00:00Z',
                        KeluarPada: '2026-10-04T10:00:00Z',
                        NamaOutlet: 'Outlet Solo',
                        PerluDicek: true,
                        KeluarOtomatis: true,
                    },
                    {
                        MasukPada: '2026-10-03T15:00:00Z',
                        KeluarPada: '2026-10-04T02:00:00Z',
                        NamaOutlet: 'Outlet Solo',
                        PerluDicek: false,
                        KeluarOtomatis: false,
                    },
                ]}
            />,
        );

        BukaTab('Riwayat');
        expect(screen.getByText('Ditutup otomatis')).not.toBeNull();
        expect(screen.getByText('Lupa absen pulang')).not.toBeNull();
        expect(screen.queryByText('Perlu dicek')).toBeNull();
        // Masuk 03 Okt 22.00 WIB, keluar 04 Okt 09.00 WIB: beda hari kalender, tanggal keluar ikut ditampilkan.
        expect(screen.getByText(/22\.00 – 04 Okt 09\.00/)).not.toBeNull();
        // Masuk dan keluar sama hari: tanpa tanggal.
        expect(screen.getByText(/08\.00 – 17\.00/)).not.toBeNull();
    });

    it('menandai absen yang lokasinya perlu dicek di riwayat', () => {
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }}
                Riwayat={[
                    {
                        MasukPada: '2026-10-04T01:00:00Z',
                        KeluarPada: '2026-10-04T09:30:00Z',
                        NamaOutlet: 'Outlet Solo',
                        PerluDicek: true,
                        KeluarOtomatis: false,
                    },
                ]}
            />,
        );

        BukaTab('Riwayat');
        expect(screen.getByText('Perlu dicek')).not.toBeNull();
    });

    it('akun yang juga punya akses dashboard diberi jalan ke dashboard. Staf biasa hanya punya tombol Keluar', () => {
        RenderUji(<HalamanAbsensi {...dasar} BisaDashboard />);
        expect(screen.getByRole('link', { name: 'Buka dashboard' }).getAttribute('href')).toBe('/kelola');
        cleanup();

        RenderUji(<HalamanAbsensi {...dasar} />);
        expect(screen.queryByRole('link', { name: 'Buka dashboard' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Keluar' })).not.toBeNull();
        cleanup();

        // Setelah wajah terdaftar, keduanya pindah ke tab Akun.
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                BisaDashboard
                Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }}
            />,
        );
        expect(screen.queryByRole('button', { name: 'Keluar' })).toBeNull();
        BukaTab('Akun');
        expect(screen.getByRole('link', { name: 'Buka dashboard' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Keluar' })).not.toBeNull();
    });

    it('D-370 shift hari ini: hitung mundur sebelum mulai, tepat waktu/terlambat saat bekerja dengan sisa waktu', () => {
        vi.useFakeTimers();
        // 07.42 WIB.
        vi.setSystemTime(new Date('2026-12-08T00:42:00Z'));
        const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };
        const shift = {
            HariIni: '2026-12-08',
            ShiftHariIni: [{ JamMulai: '08:00', JamSelesai: '16:00', NamaOutlet: 'Outlet Solo' }],
        };
        RenderUji(<HalamanAbsensi {...dasar} {...shift} Wajah={disetujui} />);
        expect(screen.getByText('08:00–16:00')).not.toBeNull();
        expect(screen.getByText('Mulai 18 menit lagi')).not.toBeNull();
        cleanup();

        // Masuk 08.05 WIB, sekarang 11.05 WIB: terlambat 5 menit, 3 jam dari 8 jam.
        vi.setSystemTime(new Date('2026-12-08T04:05:00Z'));
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                {...shift}
                Wajah={disetujui}
                AbsensiTerbuka={{
                    Uuid: '01K5ABSEN0000000000000000A',
                    MasukPada: '2026-12-08T01:05:00Z',
                    NamaOutlet: 'Outlet Solo',
                }}
            />,
        );
        expect(screen.getByText('Terlambat 5 menit')).not.toBeNull();
        expect(screen.getByText('4 jam 55 menit lagi')).not.toBeNull();
        vi.useRealTimers();
    });

    it('D-370 kerja hari ini selesai: penutup dengan jam hari ini dan shift berikutnya, minggu ini sekilas', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-08T09:10:00Z'));
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={{ Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null }}
                HariIni="2026-12-08"
                ShiftHariIni={[{ JamMulai: '08:00', JamSelesai: '16:00', NamaOutlet: 'Outlet Solo' }]}
                ShiftBerikutnya={{
                    Tanggal: '2026-12-09',
                    JamMulai: '08:00',
                    JamSelesai: '16:00',
                    NamaOutlet: 'Outlet Solo',
                }}
                MingguIni={{
                    Senin: '2026-12-07',
                    Menit: 966,
                    Hadir: ['2026-12-07', '2026-12-08'],
                    Terjadwal: ['2026-12-09'],
                    Libur: [7],
                }}
                Riwayat={[
                    {
                        MasukPada: '2026-12-08T00:58:00Z',
                        KeluarPada: '2026-12-08T09:04:00Z',
                        NamaOutlet: 'Outlet Solo',
                        PerluDicek: false,
                        KeluarOtomatis: false,
                    },
                ]}
            />,
        );
        expect(screen.getByText('Kerja hari ini selesai')).not.toBeNull();
        expect(screen.getByText('8j 6m hari ini')).not.toBeNull();
        expect(screen.getByText(/Berikutnya .*08:00–16:00/)).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Absen masuk lagi' })).not.toBeNull();
        expect(screen.getByText('16j 6m | hadir 2 hari')).not.toBeNull();
        expect(screen.getByLabelText('Min 13, libur tetap')).not.toBeNull();
        expect(screen.getByLabelText('Sen 7, hadir')).not.toBeNull();
        vi.useRealTimers();
    });
});

describe('Halaman Absen lewat tautan pribadi (D-198)', () => {
    const tautan: PropsAbsenSaya = {
        ...dasar,
        AlamatDasar: 'https://payoung.id/kedai-senja/absen/aBcDeFgHiJkLmNoPqRsTuVwXyZ0123456789AbCd',
        Berlogin: false,
    };

    it('tampilannya sama dengan halaman berlogin, tetapi tanpa tombol Keluar dan tanpa jalan ke dashboard', () => {
        RenderUji(<HalamanAbsenTautan {...tautan} />);

        expect(screen.getByText('Rina Wulandari')).not.toBeNull();
        expect(screen.getByRole('button', { name: /Mulai rekam wajah/ })).not.toBeNull();
        expect(screen.queryByRole('button', { name: 'Keluar' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Buka dashboard' })).toBeNull();
    });
});

describe('D-371 tab Jadwal: kalender bulan dan daftar', () => {
    const uuidShift = '01JDEPAN00000000000000012';
    const props: PropsAbsenSaya = {
        ...dasar,
        Wajah: { Status: 'Disetujui', Label: 'Disetujui', AlasanTolak: null },
        JadwalSaya: {
            Shift: [
                {
                    Uuid: uuidShift,
                    Tanggal: '2026-12-12',
                    JamMulai: '14:00',
                    JamSelesai: '22:00',
                    NamaOutlet: 'Outlet Solo',
                    Konfirmasi: null,
                    AlasanTolak: null,
                },
            ],
            ShiftTerbuka: [],
            TidakBisa: [],
            Rekan: [{ Uuid: '01JREKAN000000000000000001', Nama: 'Dimas', Shift: [] }],
            Diajukan: [],
            Masuk: [
                {
                    Uuid: '01JMASUK000000000000000001',
                    Pemohon: 'Sari',
                    Tanggal: '2026-12-10',
                    JamMulai: '08:00',
                    JamSelesai: '16:00',
                    TukarDengan: null,
                    Alasan: '',
                },
            ],
        },
        KalenderJadwal: {
            Bulan: '2026-12',
            BulanMin: '2025-12',
            BulanMaks: '2027-03',
            HariIni: '2026-12-08',
            Hari: Array.from({ length: 31 }, (_, i) => ({
                Tanggal: `2026-12-${String(i + 1).padStart(2, '0')}`,
                LiburTetap: false,
                Cuti: null,
                Status: null,
                Shift:
                    i === 11
                        ? [
                              {
                                  Uuid: uuidShift,
                                  Nama: 'Siang',
                                  JamMulai: '14:00',
                                  JamSelesai: '22:00',
                                  NamaOutlet: 'Outlet Solo',
                                  Konfirmasi: null,
                                  AlasanTolak: null,
                                  Rekan: [],
                              },
                          ]
                        : [],
                Absen: [],
                ShiftKosong: [],
            })),
        },
        HariIni: '2026-12-08',
    };

    it('tab Jadwal dibuka sebagai Daftar 14 hari (D-459), Bulan = kalender yang memberi tahu permintaan tukar menunggu', () => {
        RenderUji(<HalamanAbsensi {...props} />);
        BukaTab('Jadwal');

        expect(screen.getByRole('button', { name: 'Daftar' }).getAttribute('aria-pressed')).toBe('true');
        expect(screen.getByRole('heading', { name: 'Sabtu, 12 Desember | 4 hari lagi' })).toBeTruthy();
        expect(screen.getByText('Siang | Outlet Solo')).toBeTruthy();
        const Hari = (nama: string) => screen.getByRole('button', { name: nama }) as HTMLButtonElement;
        expect(Hari('Sabtu 12, ada shift').disabled).toBe(false);
        expect(Hari('Selasa 8, tidak ada shift').disabled).toBe(true);

        fireEvent.click(screen.getByRole('button', { name: 'Bulan' }));
        expect(screen.getByRole('heading', { name: 'Desember 2026' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Bulan' }).getAttribute('aria-pressed')).toBe('true');
        fireEvent.click(screen.getByRole('button', { name: /1 permintaan tukar shift menunggu/ }));
        expect(screen.getByRole('heading', { name: 'Jadwal saya' })).toBeTruthy();
        expect(screen.getByText(/Sari/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Bulan' }));
        expect(screen.getByRole('heading', { name: 'Desember 2026' })).toBeTruthy();
    });

    it('D-372: tautan pribadi punya tab Jadwal dan kalender yang sama', () => {
        RenderUji(
            <HalamanAbsenTautan {...props} Berlogin={false} AlamatDasar="https://payoung.id/kedai-senja/absen/token" />,
        );
        BukaTab('Jadwal');
        fireEvent.click(screen.getByRole('button', { name: 'Bulan' }));

        expect(screen.getByRole('heading', { name: 'Desember 2026' })).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: /^Sabtu 12 Desember/ }));
        expect(screen.getByRole('button', { name: 'Bisa' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Tukar' })).toBeTruthy();
    });

    it('Tukar dari kalender membuka Daftar dengan form tukar shift itu', () => {
        RenderUji(<HalamanAbsensi {...props} />);
        BukaTab('Jadwal');
        fireEvent.click(screen.getByRole('button', { name: 'Bulan' }));

        fireEvent.click(screen.getByRole('button', { name: /^Sabtu 12 Desember/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Tukar' }));
        expect(screen.getByRole('button', { name: 'Daftar' }).getAttribute('aria-pressed')).toBe('true');
        expect(screen.getByText('Tukar dengan')).toBeTruthy();
    });
});

describe('D-376 slip gaji di tab Akun', () => {
    const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };

    it('slip yang sudah dibayar tampil dengan nominal dan membuka slip lewat alamat halaman ini (login & tautan pribadi)', () => {
        const slip = [
            { UuidRekap: 'R1', LabelPeriode: 'September 2026', TanggalBayar: '2026-09-30', Bersih: '3250000.00' },
        ];
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} SlipGaji={slip} />);
        BukaTab('Akun');
        const tautan = screen.getByRole('link', { name: /September 2026/ });
        expect(tautan.getAttribute('href')).toBe('/kelola/absen/slip/R1');
        // D-459: nominal tertutup sampai ikon mata diketuk.
        expect(screen.queryByText('Rp 3.250.000')).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Tampilkan nominal gaji' }));
        expect(screen.getByText('Rp 3.250.000')).toBeTruthy();
        cleanup();

        RenderUji(
            <HalamanAbsenTautan
                {...dasar}
                Berlogin={false}
                AlamatDasar="https://dashboard.payoung.id/kedai/absen/TOKEN"
                Wajah={disetujui}
                SlipGaji={slip}
            />,
        );
        BukaTab('Akun');
        expect(screen.getByRole('link', { name: /September 2026/ }).getAttribute('href')).toBe(
            'https://dashboard.payoung.id/kedai/absen/TOKEN/slip/R1',
        );
    });

    it('belum ada slip: kalimat kapan slip muncul', () => {
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} SlipGaji={[]} />);
        BukaTab('Akun');
        expect(screen.getByText('Belum ada slip. Slip muncul di sini setelah gaji dibayar.')).toBeTruthy();
    });
});

describe('D-459 Beranda: peta toko, menu, shift kosong, dan foto riwayat', () => {
    const disetujui = { Status: 'Disetujui' as const, Label: 'Disetujui', AlasanTolak: null };
    const jadwal: NonNullable<PropsAbsenSaya['JadwalSaya']> = {
        Shift: [],
        ShiftTerbuka: [
            {
                Uuid: '01JKOSONG0000000000000001',
                Tanggal: '2026-12-12',
                JamMulai: '07:00',
                JamSelesai: '15:00',
                Catatan: null,
                NamaOutlet: 'Outlet Solo',
                Status: 'Terbuka',
                Label: 'Belum diambil',
            },
        ],
        TidakBisa: [],
        Rekan: [],
        Diajukan: [],
        Masuk: [],
    };

    it('peta tampil bila titik toko sudah diatur, tanpa meminta izin lokasi sebelum tombolnya diketuk', () => {
        const PantauPosisi = vi.fn((berhasil: PositionCallback) => {
            berhasil({ coords: { latitude: -7.5666, longitude: 110.8166 } } as GeolocationPosition);

            return 1;
        });
        vi.stubGlobal(
            'navigator',
            Object.assign(navigator, { geolocation: { watchPosition: PantauPosisi, clearWatch: vi.fn() } }),
        );
        const toko = { Nama: 'Outlet Solo', Lintang: '-7.5666000', Bujur: '110.8166000', RadiusMeter: 100 };
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} LokasiToko={[toko]} />);

        expect(screen.getByRole('img', { name: 'Peta Outlet Solo' })).toBeTruthy();
        expect(screen.getByRole('link', { name: '© OpenStreetMap' })).toBeTruthy();
        expect(PantauPosisi).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Posisi saya' }));
        expect(screen.getByText('Di toko, 0 m')).toBeTruthy();
        cleanup();

        // Titik toko belum diatur: gambar toko, tanpa peta.
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} LokasiToko={[]} />);
        expect(screen.queryByRole('img', { name: /^Peta/ })).toBeNull();
        vi.unstubAllGlobals();
    });

    it('menu dan kartu shift kosong membuka bagian yang dituju', () => {
        RenderUji(<HalamanAbsensi {...dasar} Wajah={disetujui} JadwalSaya={jadwal} />);

        fireEvent.click(screen.getByRole('button', { name: /12 Des07:00–15:00/ }));
        expect(screen.getByRole('button', { name: 'Ambil shift' })).toBeTruthy();
        BukaTab('Beranda');
        fireEvent.click(screen.getByRole('button', { name: 'Minta koreksi' }));
        expect(screen.getByRole('dialog', { name: 'Minta koreksi absen' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Pulang' })).toBeTruthy();
    });

    it('riwayat menampilkan foto absen sendiri hanya bila fotonya tersimpan', () => {
        const baris = {
            MasukPada: '2026-10-04T01:00:00Z',
            KeluarPada: '2026-10-04T09:30:00Z',
            NamaOutlet: 'Outlet Solo',
            PerluDicek: false,
            KeluarOtomatis: false,
            Uuid: '01K5ABSEN0000000000000000A',
        };
        RenderUji(
            <HalamanAbsensi
                {...dasar}
                Wajah={disetujui}
                Riwayat={[{ ...baris, FotoMasuk: true, FotoKeluar: false }]}
            />,
        );
        BukaTab('Riwayat');
        expect(screen.getByRole('link', { name: 'Foto absen masuk' }).getAttribute('href')).toBe(
            '/kelola/absen/foto/01K5ABSEN0000000000000000A/masuk',
        );
        expect(screen.queryByRole('link', { name: 'Foto absen pulang' })).toBeNull();
    });
});
