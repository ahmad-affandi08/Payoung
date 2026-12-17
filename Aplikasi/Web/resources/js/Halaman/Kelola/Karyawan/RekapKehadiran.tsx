import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import Tombol from '@/Komponen/Formulir/Tombol';
import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import TombolEkspor from '@/Komponen/Laporan/TombolEkspor';
import TabelData from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import PemilihRentangTanggal from '@/Komponen/Tanggal/PemilihRentangTanggal';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import { DialogFooter } from '@/Komponen/Ui/dialog';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import { FormatTanggal } from '@/Pustaka/FormatWaktu';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { BarisRekapKehadiran, PropsRekapKehadiran, RincianRekapKehadiran } from '@/Tipe/Karyawan';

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

type JenisRincian = 'Terlambat' | 'TidakMasuk' | 'Lembur' | 'PerluDicek';

/** Jenis kejadian yang dibuka tiap kolom, beserta judul panelnya. */
const rincianKolom: Record<JenisRincian, { judul: string; jenis: RincianRekapKehadiran['Jenis'][] }> = {
    Terlambat: { judul: 'Hari terlambat', jenis: ['Terlambat'] },
    TidakMasuk: { judul: 'Hari tidak masuk', jenis: ['TidakMasuk'] },
    Lembur: { judul: 'Hari lembur', jenis: ['Lembur'] },
    PerluDicek: { judul: 'Absen perlu dicek', jenis: ['PerluDicek', 'DiluarJadwal'] },
};

const hariTanggal = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

/** `2026-12-09` → `Rabu, 9 Des 2026` (tanggal kalender, tidak bergeser oleh zona waktu peramban). */
export function FormatHariTanggal(tanggal: string): string {
    return hariTanggal.format(new Date(`${tanggal}T00:00:00Z`));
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

type BukaRincian = (karyawan: BarisRekapKehadiran, jenis: JenisRincian) => void;

/** Angka yang bisa diklik: membuka daftar tanggalnya, jadi pengelola tidak perlu mencocokkan jadwal dan absensi sendiri. */
function AngkaBisaDiklik({
    karyawan,
    jenis,
    buka,
    children,
}: {
    karyawan: BarisRekapKehadiran;
    jenis: JenisRincian;
    buka: BukaRincian;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            className="inline-flex flex-col items-end gap-1 rounded-sm underline decoration-dotted underline-offset-4"
            aria-label={`Lihat tanggal: ${rincianKolom[jenis].judul.toLowerCase()}, ${karyawan.Nama}`}
            onClick={() => buka(karyawan, jenis)}
        >
            {children}
        </button>
    );
}

function BuatKolom(buka: BukaRincian): KolomTabel<BarisRekapKehadiran>[] {
    const Klik = (b: BarisRekapKehadiran, jenis: JenisRincian, isi: React.ReactNode) => (
        <AngkaBisaDiklik karyawan={b} jenis={jenis} buka={buka}>
            {isi}
        </AngkaBisaDiklik>
    );

    return [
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
            b.KaliTerlambat === 0
                ? '—'
                : Klik(b, 'Terlambat', `${String(b.KaliTerlambat)}x | ${FormatJamMenit(b.TerlambatMenit)}`),
        ),
        KolomAngka('HariTidakMasuk', 'Tidak masuk', (b) =>
            b.HariTidakMasuk === 0
                ? '—'
                : Klik(b, 'TidakMasuk', <LabelStatus jenis="bahaya" teks={`${String(b.HariTidakMasuk)} hari`} />),
        ),
        KolomAngka('HariCuti', 'Cuti & izin', (b) => (b.HariCuti === 0 ? '—' : `${String(b.HariCuti)} hari`)),
        KolomAngka('JamKerjaMenit', 'Jam kerja', (b) => FormatJamMenit(b.JamKerjaMenit)),
        KolomAngka('LemburMenit', 'Lembur', (b) =>
            b.LemburMenit === 0 ? '—' : Klik(b, 'Lembur', FormatJamMenit(b.LemburMenit)),
        ),
        KolomAngka('PerluDicek', 'Perlu dicek', (b) =>
            b.PerluDicek + b.DiluarJadwal === 0
                ? '—'
                : Klik(
                      b,
                      'PerluDicek',
                      <>
                          {b.PerluDicek > 0 ? (
                              <LabelStatus jenis="peringatan" teks={`${String(b.PerluDicek)} perlu dicek`} />
                          ) : null}
                          {b.DiluarJadwal > 0 ? (
                              <span className="text-keterangan text-teks-sekunder">
                                  {String(b.DiluarJadwal)} di luar jadwal
                              </span>
                          ) : null}
                      </>,
                  ),
        ),
    ];
}

function PanelRincian({
    karyawan,
    jenis,
    dari,
    sampai,
    saatTutup,
}: {
    karyawan: BarisRekapKehadiran;
    jenis: JenisRincian;
    dari: string;
    sampai: string;
    saatTutup: () => void;
}) {
    const { judul, jenis: jenisIsi } = rincianKolom[jenis];
    const isi = karyawan.Rincian.filter((r) => jenisIsi.includes(r.Jenis));

    return (
        <DialogFormulir
            judul={`${judul}: ${karyawan.Nama}`}
            keterangan={`${FormatTanggal(dari)} sampai ${FormatTanggal(sampai)}`}
            saatTutup={saatTutup}
        >
            {isi.length === 0 ? (
                <p className="text-isi text-teks-sekunder">Tidak ada tanggal yang tercatat pada periode ini.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-garis" aria-label={judul}>
                    {isi.map((r, i) => (
                        <li key={`${r.Tanggal}-${r.Jenis}-${String(i)}`} className="flex flex-col gap-1 py-3">
                            <span className="font-semibold text-teks-utama">{FormatHariTanggal(r.Tanggal)}</span>
                            <span className="text-isi text-teks-sekunder">
                                {[r.Menit > 0 ? FormatJamMenit(r.Menit) : null, r.Keterangan]
                                    .filter(Boolean)
                                    .join(' | ')}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <DialogFooter className="sm:justify-start">
                <Tombol varian="sekunder" onClick={saatTutup}>
                    Tutup
                </Tombol>
            </DialogFooter>
        </DialogFormulir>
    );
}

/** F-18 EMP-03: rekap per karyawan terhadap jadwal. Rincian tiap absen ada di halaman Absensi. */
export default function HalamanRekapKehadiran({ Dari, Sampai, UuidOutlet, Baris, OpsiOutlet }: PropsRekapKehadiran) {
    const [rincian, AturRincian] = useState<{ uuid: string; jenis: JenisRincian } | null>(null);
    const kolom = useMemo(() => BuatKolom((k, jenis) => AturRincian({ uuid: k.Uuid, jenis })), []);
    const karyawanTerpilih = rincian === null ? undefined : Baris.find((b) => b.Uuid === rincian.uuid);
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
                Berapa kali tiap karyawan masuk dibandingkan jadwalnya. Klik angka Terlambat, Tidak masuk, Lembur, atau
                Perlu dicek untuk melihat tanggalnya. Hari ini belum dihitung tidak masuk karena shiftnya belum selesai.
            </p>
            <AksiHalaman>
                <TombolEkspor alamat={`${alamat}/ekspor`} query={queryEkspor} format={['xlsx', 'csv', 'cetak']} />
            </AksiHalaman>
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
            {rincian !== null && karyawanTerpilih !== undefined ? (
                <PanelRincian
                    karyawan={karyawanTerpilih}
                    jenis={rincian.jenis}
                    dari={Dari}
                    sampai={Sampai}
                    saatTutup={() => AturRincian(null)}
                />
            ) : null}
        </TataLetakAplikasi>
    );
}
