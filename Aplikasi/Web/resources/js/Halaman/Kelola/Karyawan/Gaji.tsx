import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import GrupCentang from '@/Komponen/Formulir/GrupCentang';
import Tombol from '@/Komponen/Formulir/Tombol';
import PemilihTanggal from '@/Komponen/Tanggal/PemilihTanggal';
import TabelData from '@/Komponen/TabelData/TabelData';
import { JenisStatusRekap } from '@/Fitur/Karyawan/StatusRekapGaji';
import type { DefinisiSaring, KolomTabel } from '@/Komponen/TabelData/Tipe';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { FormatRupiah } from '@/Pustaka/Format';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { BarisRekapGaji, PropsDaftarRekapGaji, SiklusGaji } from '@/Tipe/Karyawan';

const alamat = '/kelola/karyawan/gaji';

const kolom: KolomTabel<BarisRekapGaji>[] = [
    {
        id: 'TanggalMulai',
        accessorKey: 'TanggalMulai',
        header: 'Periode',
        meta: { label: 'Periode', prioritas: 'utama', wajib: true, kelasSel: 'text-teks-utama' },
        cell: ({ row }) => row.original.LabelPeriode,
    },
    {
        id: 'LabelKaryawan',
        accessorKey: 'LabelKaryawan',
        header: 'Karyawan',
        enableSorting: false,
        meta: { label: 'Karyawan', prioritas: 'penting' },
        cell: ({ row }) => row.original.LabelKaryawan ?? '—',
    },
    {
        id: 'Siklus',
        accessorKey: 'Siklus',
        header: 'Siklus',
        enableSorting: false,
        meta: { label: 'Siklus', prioritas: 'penting' },
        cell: ({ row }) => row.original.LabelSiklus,
    },
    {
        id: 'Status',
        accessorKey: 'Status',
        header: 'Status',
        enableSorting: false,
        meta: { label: 'Status', prioritas: 'penting' },
        cell: ({ row }) => (
            <LabelStatus jenis={JenisStatusRekap(row.original.Status)} teks={row.original.LabelStatus} />
        ),
    },
    {
        id: 'TotalKotor',
        accessorKey: 'TotalKotor',
        header: 'Gaji kotor',
        enableSorting: false,
        meta: { label: 'Gaji kotor', prioritas: 'rendah', angka: true },
        cell: ({ row }) => FormatRupiah(row.original.TotalKotor),
    },
    {
        id: 'TotalPotongan',
        accessorKey: 'TotalPotongan',
        header: 'Potongan',
        enableSorting: false,
        meta: { label: 'Potongan', prioritas: 'rendah', angka: true },
        cell: ({ row }) => FormatRupiah(row.original.TotalPotongan),
    },
    {
        id: 'TotalBersih',
        accessorKey: 'TotalBersih',
        header: 'Gaji bersih',
        meta: { label: 'Gaji bersih', prioritas: 'penting', angka: true },
        cell: ({ row }) => FormatRupiah(row.original.TotalBersih),
    },
    {
        id: 'TanggalBayar',
        accessorKey: 'TanggalBayar',
        header: 'Tanggal bayar',
        enableSorting: false,
        meta: { label: 'Tanggal bayar', prioritas: 'rendah' },
        cell: ({ row }) => (row.original.TanggalBayar === null ? '—' : FormatTanggal(row.original.TanggalBayar)),
    },
];

/**
 * Rekap gaji (F-18 bagian 3, D-219, D-439): periode bebas sampai sebulan (karyawan bergaji bulanan) atau sampai tujuh hari
 * (karyawan bergaji mingguan), untuk semua karyawan atau yang dipilih saja (D-454), berisi gaji pokok atau upah harian, komisi bersih, tambahan, dan potongan kasbon per karyawan.
 * Draf bisa diubah; setelah dibayar dijurnal dan tidak bisa diubah lagi.
 */
export default function HalamanRekapGaji({
    Rekap,
    UsulanBulanan,
    OpsiStatus,
    OpsiSiklus,
    OpsiKaryawan,
    UsulanMingguan,
}: PropsDaftarRekapGaji) {
    const [buat, AturBuat] = useState(false);
    const saring: DefinisiSaring[] = [
        {
            id: 'Status',
            label: 'Status',
            jenis: 'pilihanBanyak',
            opsi: OpsiStatus.map((s) => ({ nilai: s.Nilai, label: s.Label })),
        },
        {
            id: 'Siklus',
            label: 'Siklus',
            jenis: 'pilihanBanyak',
            opsi: OpsiSiklus.map((s) => ({ nilai: s.Nilai, label: s.Label })),
        },
    ];

    return (
        <TataLetakAplikasi judul="Rekap gaji">
            <p className="text-keterangan text-teks-sekunder">
                Gaji pokok dari data karyawan, komisi dari laporan komisi. Sisa kasbon dipotong otomatis dan bisa diubah
                sebelum dibayar.
            </p>
            <AksiHalaman>
                <Tombol onClick={() => AturBuat(true)}>Buat rekap gaji</Tombol>
            </AksiHalaman>
            {UsulanMingguan.JumlahKaryawan > 0 && UsulanMingguan.SudahLewat ? (
                <Pemberitahuan jenis="info">
                    Rekap gaji mingguan {UsulanMingguan.LabelUsulan} untuk {UsulanMingguan.JumlahKaryawan} karyawan
                    sudah bisa dibuat.
                </Pemberitahuan>
            ) : null}
            <TabelData
                id="karyawan-rekap-gaji"
                label="Daftar rekap gaji"
                kolom={kolom}
                sumber={{ mode: 'server', alamat, awal: Rekap }}
                ambilIdBaris={(r) => r.Uuid}
                labelBaris={(r) => `rekap gaji ${r.LabelPeriode}`}
                alamatDetail={(r) => `${alamat}/${r.Uuid}`}
                urutBawaan="-TanggalMulai"
                cari="Cari periode, misal 2026-09"
                ekspor={{ alamat: `${alamat}/ekspor`, label: 'Ekspor', laporan: true }}
                saring={saring}
                kosong={{ judul: 'Belum ada rekap gaji.', ilustrasi: true }}
            />
            {buat ? (
                <FormBuat
                    bulanan={UsulanBulanan}
                    opsiSiklus={OpsiSiklus}
                    opsiKaryawan={OpsiKaryawan}
                    usulan={UsulanMingguan}
                    saatSelesai={() => AturBuat(false)}
                />
            ) : null}
        </TataLetakAplikasi>
    );
}

type IsianBuat = { Siklus: SiklusGaji; Dari: string; Sampai: string; Karyawan: string[] };

/** Buat draf rekap (D-454): periode bebas sampai satu siklus, untuk semua karyawan atau yang dipilih saja. */
function FormBuat({
    bulanan,
    opsiSiklus,
    opsiKaryawan,
    usulan,
    saatSelesai,
}: {
    bulanan: PropsDaftarRekapGaji['UsulanBulanan'];
    opsiSiklus: PropsDaftarRekapGaji['OpsiSiklus'];
    opsiKaryawan: PropsDaftarRekapGaji['OpsiKaryawan'];
    usulan: PropsDaftarRekapGaji['UsulanMingguan'];
    saatSelesai: () => void;
}) {
    const [cakupan, AturCakupan] = useState<'Semua' | 'Pilih'>('Semua');
    const [belumPilih, AturBelumPilih] = useState(false);
    const formulir = useForm<IsianBuat>({ Siklus: 'Bulanan', ...bulanan, Karyawan: [] });
    const { data } = formulir;
    const galat: Partial<Record<string, string>> = formulir.errors;
    const mingguan = data.Siklus === 'Mingguan';
    const pilihan = opsiKaryawan.filter(
        (k) => k.Siklus === data.Siklus && (k.TanggalBerhenti === null || k.TanggalBerhenti >= data.Dari),
    );
    // Yang tercentang lalu hilang dari daftar (tanggal mulai diganti) tidak ikut dikirim.
    const terpilih = data.Karyawan.filter((uuid) => pilihan.some((k) => k.Uuid === uuid));

    const GantiSiklus = (nilai: string) =>
        formulir.setData(
            nilai === 'Mingguan'
                ? { Siklus: 'Mingguan', Dari: usulan.Usulan, Sampai: usulan.UsulanSelesai, Karyawan: [] }
                : { Siklus: 'Bulanan', ...bulanan, Karyawan: [] },
        );

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();

        if (cakupan === 'Pilih' && terpilih.length === 0) {
            AturBelumPilih(true);

            return;
        }

        formulir.transform((isi) => ({ ...isi, Karyawan: cakupan === 'Pilih' ? terpilih : [] }));
        formulir.post(alamat, { preserveScroll: true, onSuccess: saatSelesai });
    };

    return (
        <DialogFormulir
            judul="Buat rekap gaji"
            keterangan="Tanggal yang sudah masuk rekap lain otomatis dilewati, jadi tidak ada yang digaji dua kali."
            saatTutup={saatSelesai}
        >
            <form onSubmit={Kirim} className="flex flex-col gap-4" noValidate>
                <BidangPilihan
                    label="Siklus gaji"
                    nilai={data.Siklus}
                    opsi={opsiSiklus}
                    saatBerubah={GantiSiklus}
                    galat={galat.Siklus}
                    required
                />
                <div className="flex flex-col gap-1">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <PemilihTanggal
                            label="Dari tanggal"
                            nilai={data.Dari}
                            saatBerubah={(nilai) => formulir.setData('Dari', nilai)}
                            galat={galat.Dari ?? galat.Periode}
                            required
                        />
                        <PemilihTanggal
                            label="Sampai tanggal"
                            nilai={data.Sampai}
                            saatBerubah={(nilai) => formulir.setData('Sampai', nilai)}
                            galat={galat.Sampai}
                            required
                        />
                    </div>
                    <p className="text-keterangan text-teks-sekunder">
                        {mingguan
                            ? 'Paling lama 7 hari. Kurang dari seminggu dihitung per hari.'
                            : 'Paling lama 31 hari. Kurang dari sebulan dihitung per hari.'}
                    </p>
                </div>
                <BidangPilihan
                    label="Karyawan"
                    nilai={cakupan}
                    opsi={[
                        { Nilai: 'Semua', Label: 'Semua karyawan' },
                        { Nilai: 'Pilih', Label: 'Pilih karyawan tertentu' },
                    ]}
                    saatBerubah={(nilai) => AturCakupan(nilai === 'Pilih' ? 'Pilih' : 'Semua')}
                    galat={cakupan === 'Semua' ? galat.Karyawan : undefined}
                    required
                />
                {cakupan === 'Pilih' ? (
                    pilihan.length === 0 ? (
                        <p className="text-keterangan text-teks-sekunder">
                            Tidak ada karyawan bergaji {mingguan ? 'mingguan' : 'bulanan'} di tanggal ini.
                        </p>
                    ) : (
                        <div className="max-h-72 overflow-y-auto">
                            <GrupCentang
                                legenda="Yang dibuatkan gaji"
                                opsi={pilihan.map((k) => ({
                                    nilai: k.Uuid,
                                    label:
                                        k.TanggalBerhenti === null
                                            ? k.Nama
                                            : `${k.Nama} (berhenti ${FormatTanggal(k.TanggalBerhenti)})`,
                                }))}
                                terpilih={terpilih}
                                saatBerubah={(nilai) => {
                                    AturBelumPilih(false);
                                    formulir.setData('Karyawan', nilai);
                                }}
                                galat={
                                    belumPilih
                                        ? 'Pilih minimal satu karyawan.'
                                        : (galat.Karyawan ?? galat['Karyawan.0'])
                                }
                                required
                            />
                        </div>
                    )
                ) : null}
                <DialogFooter className="sm:justify-start">
                    <Tombol type="submit" memproses={formulir.processing}>
                        Buat draf
                    </Tombol>
                    <Tombol varian="sekunder" onClick={saatSelesai}>
                        Batal
                    </Tombol>
                </DialogFooter>
            </form>
        </DialogFormulir>
    );
}
