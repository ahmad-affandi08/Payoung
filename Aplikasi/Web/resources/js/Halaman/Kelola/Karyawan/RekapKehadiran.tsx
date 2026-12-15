import { router } from '@inertiajs/react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import TombolEkspor from '@/Komponen/Laporan/TombolEkspor';
import TabelData from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import PemilihRentangTanggal from '@/Komponen/Tanggal/PemilihRentangTanggal';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { BarisRekapKehadiran, PropsRekapKehadiran } from '@/Tipe/Karyawan';

const alamat = '/kelola/karyawan/rekap-kehadiran';

/** Menit → `7 j 45 m`, atau tanda hubung bila nol. */
export function FormatJamMenit(menit: number): string {
    if (menit <= 0) {
        return '—';
    }

    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    return jam === 0 ? `${sisa} m` : `${jam} j ${sisa} m`;
}

function KolomAngka(
    id: keyof BarisRekapKehadiran,
    label: string,
    sel: (b: BarisRekapKehadiran) => React.ReactNode,
): KolomTabel<BarisRekapKehadiran> {
    return {
        id,
        accessorKey: id,
        header: label,
        meta: { label, angka: true, prioritas: 'penting' },
        cell: ({ row }) => sel(row.original),
    };
}

const kolom: KolomTabel<BarisRekapKehadiran>[] = [
    {
        id: 'Nama',
        accessorKey: 'Nama',
        header: 'Karyawan',
        meta: { label: 'Karyawan', prioritas: 'utama', wajib: true },
        cell: ({ row: { original: k } }) => (
            <span className="flex flex-col">
                <span className="font-semibold break-words">{k.Nama}</span>
                <span className="text-keterangan text-teks-sekunder">
                    {[k.Jabatan, k.NamaOutlet].filter(Boolean).join(' | ')}
                </span>
            </span>
        ),
    },
    KolomAngka('HariBerjadwal', 'Hari berjadwal', (b) => b.HariBerjadwal),
    KolomAngka('HariHadir', 'Hari hadir', (b) => b.HariHadir),
    KolomAngka('KaliTerlambat', 'Terlambat', (b) =>
        b.KaliTerlambat === 0 ? '—' : `${String(b.KaliTerlambat)}x | ${FormatJamMenit(b.TerlambatMenit)}`,
    ),
    KolomAngka('HariTidakMasuk', 'Tidak masuk', (b) =>
        b.HariTidakMasuk === 0 ? '—' : <LabelStatus jenis="bahaya" teks={`${String(b.HariTidakMasuk)} hari`} />,
    ),
    KolomAngka('HariCuti', 'Cuti & izin', (b) => (b.HariCuti === 0 ? '—' : `${String(b.HariCuti)} hari`)),
    KolomAngka('JamKerjaMenit', 'Jam kerja', (b) => FormatJamMenit(b.JamKerjaMenit)),
    KolomAngka('LemburMenit', 'Lembur', (b) => FormatJamMenit(b.LemburMenit)),
    KolomAngka('PerluDicek', 'Perlu dicek', (b) =>
        b.PerluDicek + b.DiluarJadwal === 0 ? (
            '—'
        ) : (
            <span className="flex flex-col items-end gap-1">
                {b.PerluDicek > 0 ? (
                    <LabelStatus jenis="peringatan" teks={`${String(b.PerluDicek)} perlu dicek`} />
                ) : null}
                {b.DiluarJadwal > 0 ? (
                    <span className="text-keterangan text-teks-sekunder">{String(b.DiluarJadwal)} di luar jadwal</span>
                ) : null}
            </span>
        ),
    ),
];

/** F-18 EMP-03: rekap per karyawan terhadap jadwal. Rincian tiap absen ada di halaman Absensi. */
export default function HalamanRekapKehadiran({ Dari, Sampai, UuidOutlet, Baris, OpsiOutlet }: PropsRekapKehadiran) {
    const Terapkan = (dari: string, sampai: string, outlet: string) => {
        const query = new URLSearchParams({ dari, sampai });

        if (outlet !== '') {
            query.set('outlet', outlet);
        }

        router.get(`${alamat}?${query.toString()}`, {}, { preserveScroll: true, preserveState: true });
    };
    const queryEkspor = new URLSearchParams({
        dari: Dari,
        sampai: Sampai,
        ...(UuidOutlet ? { outlet: UuidOutlet } : {}),
    }).toString();

    return (
        <TataLetakAplikasi judul="Rekap kehadiran">
            <p className="max-w-3xl text-isi text-teks-sekunder">
                Berapa kali tiap karyawan masuk dibandingkan jadwalnya. Hari ini belum dihitung tidak masuk karena
                shiftnya belum selesai. Rincian jam tiap absen ada di halaman Absensi.
            </p>
            <section className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Periode dan outlet">
                <PemilihRentangTanggal
                    label="Periode"
                    nilai={`${Dari}..${Sampai}`}
                    saatBerubah={(nilai) => {
                        const [dari, sampai] = nilai.split('..');
                        Terapkan(dari ?? Dari, sampai ?? Sampai, UuidOutlet ?? '');
                    }}
                />
                {OpsiOutlet.length > 1 ? (
                    <BidangPilihan
                        label="Outlet"
                        nilai={UuidOutlet ?? ''}
                        opsi={OpsiOutlet.map((o) => ({ Nilai: o.Uuid, Label: o.Nama }))}
                        kosong="Semua outlet"
                        saatBerubah={(nilai) => Terapkan(Dari, Sampai, nilai)}
                    />
                ) : null}
                <AksiHalaman>
                    <TombolEkspor alamat={`${alamat}/ekspor`} query={queryEkspor} format={['xlsx', 'csv', 'cetak']} />
                </AksiHalaman>
            </section>
            <TabelData
                id="rekap-kehadiran"
                label="Rekap kehadiran per karyawan"
                kolom={kolom}
                sumber={{ mode: 'lokal', data: Baris }}
                ambilIdBaris={(b) => b.Uuid}
                urutBawaan="Nama"
                cari="Cari nama karyawan"
                kosong={{ ilustrasi: true, judul: 'Belum ada jadwal atau absensi pada periode ini.' }}
            />
        </TataLetakAplikasi>
    );
}
