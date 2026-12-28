import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { BuatInisial } from '@/Komponen/TokoOnline/KepalaToko';
import { Button } from '@/Komponen/Ui/button';
import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import { FormatPersen, LabelProgramBpjs } from '@/Fitur/Karyawan/LabelBpjs';
import { FormatRupiah } from '@/Pustaka/Format';
import { KurangiDesimal } from '@/Pustaka/HitungDesimal';
import { TerbilangRupiah } from '@/Pustaka/Terbilang';
import type { BarisGajiKaryawan, PropsSlipGaji, RincianTunjanganGaji } from '@/Tipe/Karyawan';

type BarisRincian = { label: string; ket?: string | undefined; nilai?: string; kurang?: boolean };

const tanggalPanjang = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeZone: 'UTC' });

/** Nama program di slip ditulis panjang supaya karyawan paham, daftar lain tetap memakai singkatannya. */
const LabelBpjsSlip = { ...LabelProgramBpjs, Jht: 'BPJS Jaminan Hari Tua', Jp: 'BPJS Jaminan Pensiun' };

/** Nilai bukan nol (`0.00` dilewati supaya slip tidak penuh baris kosong). */
function CekAda(nilai: string): boolean {
    return !/^0+(\.0+)?$/.test(nilai);
}

/** 210 → "3 jam 30 menit". */
function TulisDurasi(menit: number): string {
    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    return [jam > 0 ? `${String(jam)} jam` : '', sisa > 0 ? `${String(sisa)} menit` : ''].filter(Boolean).join(' ');
}

/** D-376: "12 hari × Rp 25.000" untuk tunjangan harian, "Prorata 21 hari" bila diprorata. */
function KetTunjangan(t: RincianTunjanganGaji): string | undefined {
    if (t.Dasar === 'PerHariMasuk') {
        return `${String(t.Hari ?? 0)} hari × ${FormatRupiah(t.Nilai)}`;
    }

    return t.Hari === null ? undefined : `Prorata ${String(t.Hari)} hari`;
}

function SusunPendapatan(b: BarisGajiKaryawan): BarisRincian[] {
    const harian = b.UpahHarian !== null && b.HariMasuk !== null;

    return [
        {
            label: harian ? 'Upah harian' : 'Gaji pokok',
            ket: harian
                ? `${String(b.HariMasuk)} hari × ${FormatRupiah(b.UpahHarian ?? '0')}`
                : b.HariProrata !== null
                  ? `Prorata ${String(b.HariProrata)} hari`
                  : undefined,
            nilai: b.GajiPokok,
        },
        ...b.RincianTunjangan.map((t) => ({ label: t.Nama, ket: KetTunjangan(t), nilai: t.Jumlah })),
        ...[
            { label: 'Komisi', nilai: b.Komisi },
            { label: 'Tambahan', nilai: b.Tambahan },
            { label: 'Lembur', ket: TulisDurasi(b.LemburMenit), nilai: b.Lembur },
        ].filter((r) => CekAda(r.nilai)),
    ];
}

function SusunPotongan(b: BarisGajiKaryawan): BarisRincian[] {
    const potongan: BarisRincian[] = [
        { label: 'Cicilan kasbon', nilai: b.PotonganKasbon },
        { label: 'Terlambat', ket: `${String(b.TerlambatMenit)} menit`, nilai: b.PotonganTerlambat },
        { label: 'Tidak masuk', ket: `${String(b.HariTidakMasuk)} hari`, nilai: b.PotonganTidakMasuk },
        { label: 'Potongan lain', nilai: b.PotonganLain },
    ].filter((r) => CekAda(r.nilai));

    for (const r of b.RincianBpjs) {
        if (r.Program === 'DitanggungUsaha') {
            potongan.push({ label: 'Kekurangan BPJS', ket: 'Ditanggung usaha', nilai: r.PemberiKerja, kurang: true });
        } else if (CekAda(r.Pekerja)) {
            potongan.push({ label: LabelBpjsSlip[r.Program], ket: FormatPersen(r.PersenPekerja), nilai: r.Pekerja });
        }
    }

    return potongan.length > 0 ? potongan : [{ label: 'Tidak ada potongan' }];
}

function KolomRincian({ judul, isi, jumlah }: { judul: string; isi: BarisRincian[]; jumlah: string }) {
    return (
        <section className="flex flex-col">
            <h2 className="flex justify-between gap-3 border-b-2 border-teks-utama pb-2 font-bold">
                <span>{judul}</span>
                <span>Jumlah</span>
            </h2>
            <dl className="flex grow flex-col">
                {isi.map((r, i) => (
                    <div
                        key={`${r.label}-${String(i)}`}
                        className="flex min-h-14 items-center justify-between gap-3 border-b border-garis py-1.5"
                    >
                        <dt className="min-w-0 wrap-anywhere">
                            {r.label}
                            {r.ket ? <span className="block text-label text-teks-sekunder">{r.ket}</span> : null}
                        </dt>
                        <dd className="shrink-0 tabular-nums">
                            {r.kurang ? '− ' : ''}
                            {r.nilai === undefined ? '' : FormatRupiah(r.nilai)}
                        </dd>
                    </div>
                ))}
                <div className="mt-auto flex justify-between gap-3 border-t border-teks-utama pt-2 font-bold">
                    <dt>Jumlah {judul.toLowerCase()}</dt>
                    <dd className="tabular-nums">{FormatRupiah(jumlah)}</dd>
                </div>
            </dl>
        </section>
    );
}

/** Logo outlet karyawan. Belum ada atau gagal dimuat → inisial usaha, supaya kepala slip tidak kosong. */
function LogoSlip({ nama, url }: { nama: string; url: string | null }) {
    const [gagal, AturGagal] = useState(false);

    return url && !gagal ? (
        <img
            src={url}
            alt={`Logo ${nama}`}
            onError={() => AturGagal(true)}
            className="max-h-11 max-w-32 shrink-0 object-contain"
        />
    ) : (
        <span
            aria-hidden="true"
            className="grid size-11 shrink-0 place-items-center rounded-full bg-teks-utama font-bold text-permukaan"
        >
            {BuatInisial(nama)}
        </span>
    );
}

function DaftarData({ isi }: { isi: [string, string | null][] }) {
    return (
        <dl className="flex flex-col gap-1.5">
            {isi.map(([label, nilai]) =>
                nilai ? (
                    <div key={label} className="flex gap-3">
                        <dt className="w-28 shrink-0 text-teks-sekunder">{label}</dt>
                        <dd className="min-w-0 font-bold wrap-anywhere">{nilai}</dd>
                    </div>
                ) : null,
            )}
        </dl>
    );
}

function Slip({ baris, props }: { baris: BarisGajiKaryawan; props: PropsSlipGaji }) {
    const { Rekap, Usaha } = props;
    const kop = props.Kop[baris.UuidKaryawan];
    const lain: [string, string][] = [
        ['Iuran BPJS yang dibayar usaha untuk Anda, di luar gaji', baris.BpjsPemberiKerja],
        ['Sisa kasbon saat slip dicetak', baris.SisaKasbon],
    ];

    return (
        <article
            aria-label={`Slip gaji ${baris.Nama}`}
            className="flex flex-col gap-6 border border-garis p-5 break-after-page sm:p-8 print:border-0 print:p-0"
        >
            {Rekap.Status !== 'Dibayar' ? (
                <p className="border-2 border-teks-utama p-2 text-center font-bold uppercase">
                    {Rekap.Status === 'Disetujui' ? 'Disetujui, belum dibayar' : 'Draf, belum dibayar'}
                </p>
            ) : null}
            <header className="flex flex-wrap items-center justify-between gap-4 border-b-2 border-teks-utama pb-5">
                <div className="flex min-w-0 items-center gap-3.5">
                    <LogoSlip nama={Usaha.Nama ?? ''} url={kop?.Logo ?? null} />
                    <div className="min-w-0">
                        <p className="text-subjudul font-bold">{Usaha.Nama ?? ''}</p>
                        {kop?.Alamat ? <p className="text-label text-teks-sekunder">{kop.Alamat}</p> : null}
                        {Usaha.Npwp ? <p className="text-label text-teks-sekunder">NPWP {Usaha.Npwp}</p> : null}
                    </div>
                </div>
                <div className="sm:text-right">
                    <p className="text-judul-bagian-hp font-bold">Slip gaji</p>
                    <p className="text-teks-sekunder">Periode {baris.LabelPeriode}</p>
                </div>
            </header>

            <div className="grid gap-x-8 gap-y-1.5 sm:grid-cols-2 print:grid-cols-2">
                <DaftarData
                    isi={[
                        ['Nama', baris.Nama],
                        ['Jabatan', baris.Jabatan],
                        [
                            'Tanggal bayar',
                            Rekap.TanggalBayar
                                ? tanggalPanjang.format(new Date(`${Rekap.TanggalBayar.slice(0, 10)}T00:00:00Z`))
                                : null,
                        ],
                    ]}
                />
                <DaftarData
                    isi={[
                        ['Hari masuk', baris.HariMasuk === null ? null : `${String(baris.HariMasuk)} hari`],
                        ['Lembur', TulisDurasi(baris.LemburMenit)],
                        ['Terlambat', TulisDurasi(baris.TerlambatMenit)],
                        ['Tidak masuk', baris.HariTidakMasuk > 0 ? `${String(baris.HariTidakMasuk)} hari` : null],
                    ]}
                />
            </div>

            <div className="grid gap-x-8 gap-y-6 sm:grid-cols-2 print:grid-cols-2">
                <KolomRincian judul="Pendapatan" isi={SusunPendapatan(baris)} jumlah={baris.Kotor} />
                <KolomRincian
                    judul="Potongan"
                    isi={SusunPotongan(baris)}
                    jumlah={KurangiDesimal(baris.Kotor, baris.Bersih)}
                />
            </div>

            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-y-2 border-teks-utama py-4">
                <div className="min-w-0">
                    <p className="font-bold">Gaji bersih diterima</p>
                    <p className="text-label text-teks-sekunder">{TerbilangRupiah(baris.Bersih)}</p>
                </div>
                <p className="text-judul-bagian-hp font-bold tabular-nums">{FormatRupiah(baris.Bersih)}</p>
            </div>

            <dl className="flex flex-col gap-1.5 empty:hidden">
                {lain.map(([label, nilai]) =>
                    CekAda(nilai) ? (
                        <div key={label} className="flex justify-between gap-3">
                            <dt className="text-teks-sekunder">{label}</dt>
                            <dd className="shrink-0 font-bold tabular-nums">{FormatRupiah(nilai)}</dd>
                        </div>
                    ) : null,
                )}
            </dl>
            {baris.Catatan ? <p className="text-teks-sekunder">Catatan: {baris.Catatan}</p> : null}

            <footer className="border-t border-garis pt-3 text-label text-teks-sekunder">
                <p>Slip ini dibuat otomatis oleh sistem dan tidak memerlukan tanda tangan.</p>
                <p>Isi slip ini rahasia. Ada yang tidak sesuai? Hubungi pengelola usaha Anda.</p>
            </footer>
        </article>
    );
}

/**
 * Slip gaji per karyawan (F-18 bagian 3, v3.35) dari rekap gaji: satu slip per halaman, diunduh sebagai PDF
 * dari server (`views/Karyawan/SlipGaji.blade.php`, D-450, bentuk D-460, isinya harus sama dengan lembar ini). Tanpa kerangka aplikasi supaya yang keluar di kertas hanya slipnya. Slip yang belum dibayar diberi tanda
 * karena angkanya masih bisa berubah. D-376: dipakai juga halaman Absen karyawan (slip miliknya sendiri, dengan jalan
 * kembali ke halaman Absen).
 */
export default function LembarSlipGaji(props: PropsSlipGaji) {
    const satu = props.Baris.length === 1 ? props.Baris[0] : undefined;

    return (
        <main className="mx-auto flex max-w-3xl flex-col gap-6 bg-permukaan p-6 text-isi text-teks-utama print:p-0">
            <Head title={satu ? `Slip gaji ${satu.Nama} ${props.Rekap.Periode}` : `Slip gaji ${props.Rekap.Periode}`} />
            {props.AlamatKembali ? (
                <Link href={props.AlamatKembali} className="text-label font-semibold text-brand underline print:hidden">
                    {props.LabelKembali ?? 'Kembali ke halaman Absen'}
                </Link>
            ) : null}
            <div className="flex flex-wrap items-center gap-3 print:hidden">
                <JudulHalaman skala="ringkas">
                    {satu ? `Slip gaji ${satu.Nama}` : `Slip gaji ${String(props.Baris.length)} karyawan`}
                </JudulHalaman>
                <div className="ml-auto">
                    <Button asChild>
                        <a href={props.UnduhPdf} download>
                            Unduh PDF
                        </a>
                    </Button>
                </div>
            </div>
            {props.Baris.map((b) => (
                <Slip key={b.UuidKaryawan} baris={b} props={props} />
            ))}
        </main>
    );
}
