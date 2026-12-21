import Panel from '@/Komponen/Kelola/Panel';
import TabRilis from '@/Komponen/Pengelola/TabRilis';
import TabelData from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import TataLetakPengelola from '@/TataLetak/TataLetakPengelola';
import type { SebaranVersiPlatform, StatusVersiPerangkat } from '@/Tipe/Pengelola';

type BarisVersi = SebaranVersiPlatform['Baris'][number];
type BarisTenantLama = SebaranVersiPlatform['TenantLama'][number];

const labelPlatform: Record<SebaranVersiPlatform['Platform'], string> = {
    Android: 'Android',
    Ios: 'iOS / iPadOS',
    Windows: 'Windows',
};

const statusVersi: Record<
    StatusVersiPerangkat,
    { teks: string; jenis: 'sukses' | 'peringatan' | 'bahaya' | 'netral' }
> = {
    Terbaru: { teks: 'Terbaru', jenis: 'sukses' },
    Lama: { teks: 'Belum diperbarui', jenis: 'peringatan' },
    DiBawahMinimum: { teks: 'Di bawah minimum', jenis: 'bahaya' },
    BelumMelapor: { teks: 'Belum melapor', jenis: 'netral' },
};

const kolomVersi: KolomTabel<BarisVersi>[] = [
    {
        id: 'Versi',
        accessorKey: 'Versi',
        header: 'Versi',
        meta: { label: 'Versi', prioritas: 'utama', wajib: true, kelasSel: 'text-teks-utama' },
        cell: ({ row: { original: b } }) => b.Versi ?? 'Belum melapor',
    },
    {
        id: 'Status',
        accessorKey: 'Status',
        header: 'Status',
        meta: { label: 'Status', prioritas: 'penting' },
        cell: ({ row: { original: b } }) => (
            <LabelStatus jenis={statusVersi[b.Status].jenis} teks={statusVersi[b.Status].teks} />
        ),
    },
    {
        id: 'Jumlah',
        accessorKey: 'Jumlah',
        header: 'Perangkat',
        meta: { label: 'Perangkat', prioritas: 'penting', angka: true },
        cell: ({ row: { original: b } }) => `${String(b.Jumlah)} (${String(b.Persen)}%)`,
    },
    {
        id: 'JumlahTenant',
        accessorKey: 'JumlahTenant',
        header: 'Usaha',
        meta: { label: 'Usaha', prioritas: 'rendah', angka: true },
    },
    {
        id: 'JumlahAktif',
        accessorKey: 'JumlahAktif',
        header: 'Aktif 7 hari',
        meta: { label: 'Aktif 7 hari', prioritas: 'rendah', angka: true },
    },
];

const kolomTenant: KolomTabel<BarisTenantLama>[] = [
    {
        id: 'NamaTenant',
        accessorKey: 'NamaTenant',
        header: 'Usaha',
        meta: { label: 'Usaha', prioritas: 'utama', wajib: true, kelasSel: 'text-teks-utama' },
    },
    {
        id: 'PerangkatLama',
        accessorKey: 'PerangkatLama',
        header: 'Perangkat belum diperbarui',
        meta: { label: 'Perangkat belum diperbarui', prioritas: 'penting', angka: true },
        cell: ({ row: { original: b } }) => `${String(b.PerangkatLama)} dari ${String(b.PerangkatTotal)}`,
    },
    {
        id: 'VersiTerendah',
        accessorKey: 'VersiTerendah',
        header: 'Versi terendah',
        meta: { label: 'Versi terendah', prioritas: 'rendah' },
        cell: ({ row: { original: b } }) => b.VersiTerendah ?? '-',
    },
];

/**
 * D-431 (P-10): setelah rilis, berapa perangkat kasir yang sudah memperbarui dan usaha mana yang masih di versi lama.
 * Aplikasi Owner tidak punya baris perangkat, jadi tidak ikut.
 */
export default function HalamanSebaranVersi({ Sebaran }: { Sebaran: SebaranVersiPlatform[] }) {
    return (
        <TataLetakPengelola judul="Rilis aplikasi">
            <TabRilis />
            <p className="max-w-3xl text-isi text-teks-sekunder">
                Versi aplikasi kasir di perangkat yang aktif. Perangkat yang sudah dicabut tidak dihitung. Angka build
                dibuang, jadi 1.0.47+61 dan 1.0.47 dihitung satu versi.
            </p>
            {Sebaran.length === 0 ? (
                <Panel>
                    <p className="text-isi text-teks-sekunder">Belum ada perangkat kasir aktif.</p>
                </Panel>
            ) : (
                Sebaran.map((p) => (
                    <Panel
                        key={p.Platform}
                        judul={labelPlatform[p.Platform]}
                        keterangan={`${String(p.TotalPerangkat)} perangkat | terbaru ${p.VersiTerbaru ?? 'belum ada rilis aktif'} | minimal ${p.VersiMinimal ?? 'tidak diatur'} | ${String(p.PerangkatLama)} belum diperbarui`}
                    >
                        <div className="grid gap-6">
                            <TabelData
                                id={`pengelola-sebaran-versi-${p.Platform}`}
                                label={`Sebaran versi ${labelPlatform[p.Platform]}`}
                                kolom={kolomVersi}
                                sumber={{ mode: 'lokal', data: p.Baris }}
                                ambilIdBaris={(b) => b.Versi ?? 'belum-melapor'}
                                labelBaris={(b) => b.Versi ?? 'Belum melapor'}
                                kosong={{ ilustrasi: true, judul: 'Belum ada perangkat di platform ini.' }}
                            />
                            {p.TenantLama.length > 0 ? (
                                <div className="grid gap-2">
                                    <h3 className="text-subjudul font-semibold text-teks-utama">
                                        Usaha dengan perangkat terbanyak di versi lama
                                    </h3>
                                    <TabelData
                                        id={`pengelola-sebaran-tenant-${p.Platform}`}
                                        label={`Usaha di versi lama ${labelPlatform[p.Platform]}`}
                                        kolom={kolomTenant}
                                        sumber={{ mode: 'lokal', data: p.TenantLama }}
                                        ambilIdBaris={(b) => b.NamaTenant}
                                        labelBaris={(b) => b.NamaTenant}
                                        kosong={{ ilustrasi: true, judul: 'Semua perangkat sudah di versi terbaru.' }}
                                    />
                                </div>
                            ) : null}
                        </div>
                    </Panel>
                ))
            )}
        </TataLetakPengelola>
    );
}
