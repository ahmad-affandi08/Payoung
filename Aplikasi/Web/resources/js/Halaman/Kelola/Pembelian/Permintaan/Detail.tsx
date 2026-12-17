import { Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import Tombol from '@/Komponen/Formulir/Tombol';
import Panel from '@/Komponen/Kelola/Panel';
import {
    AlamatPembelian,
    DaftarRiwayatDokumen,
    DialogAlasan,
    KartuKeterangan,
    Keterangan,
    LabelStatusPembelian,
} from '@/Komponen/Pembelian/BagianDokumenPembelian';
import DialogCatatPengeluaran from '@/Komponen/Pembelian/DialogCatatPengeluaran';
import TabelData from '@/Komponen/TabelData/TabelData';
import type { KolomTabel } from '@/Komponen/TabelData/Tipe';
import DialogKonfirmasi from '@/Komponen/Tindakan/DialogKonfirmasi';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { FormatRupiah } from '@/Pustaka/Format';
import { FormatJumlahStok } from '@/Pustaka/FormatPersediaan';
import { FormatTanggal, FormatTanggalWaktu } from '@/Pustaka/FormatWaktu';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { BarisDetailPermintaan, PropsDetailPermintaan } from '@/Tipe/Pembelian';

const alamat = `${AlamatPembelian}/permintaan`;

function SusunKolom(
    tampilHarga: boolean,
    bolehCatat: boolean,
    saatCatat: (b: BarisDetailPermintaan) => void,
): KolomTabel<BarisDetailPermintaan>[] {
    return [
        {
            id: 'NamaProduk',
            accessorFn: (b) => `${b.NamaProduk} ${b.Sku ?? ''}`,
            header: 'Barang',
            meta: { label: 'Barang', prioritas: 'utama', wajib: true },
            cell: ({ row: { original: b } }) => (
                <span className="flex flex-col">
                    <span className="font-semibold break-words">{b.NamaProduk}</span>
                    <span className="text-keterangan text-teks-sekunder">
                        {b.Bebas ? `Kebutuhan lain | ${b.Kategori ?? 'Tanpa kategori'}` : (b.Sku ?? 'Tanpa SKU')}
                    </span>
                </span>
            ),
        },
        {
            id: 'Jumlah',
            header: 'Diminta',
            enableSorting: false,
            meta: { label: 'Jumlah diminta', angka: true, prioritas: 'penting' },
            cell: ({ row: { original: b } }) => FormatJumlahStok(b.Jumlah, b.SimbolSatuan),
        },
        ...(tampilHarga
            ? [
                  {
                      id: 'HargaPerkiraan',
                      header: 'Perkiraan harga',
                      enableSorting: false,
                      meta: { label: 'Perkiraan harga per satuan', angka: true, prioritas: 'rendah' },
                      cell: ({ row }) =>
                          row.original.HargaPerkiraan === null ? '—' : FormatRupiah(row.original.HargaPerkiraan),
                  } satisfies KolomTabel<BarisDetailPermintaan>,
              ]
            : []),
        {
            id: 'Pembelian',
            header: 'Pembelian',
            enableSorting: false,
            meta: { label: 'Pembelian', prioritas: 'penting' },
            cell: ({ row: { original: b } }) => {
                if (!b.Bebas) {
                    return '—';
                }

                if (b.SudahDibeli) {
                    return (
                        <span className="flex flex-col">
                            <span className="font-semibold">
                                {b.Realisasi === null ? 'Sudah dibeli' : FormatRupiah(b.Realisasi)}
                            </span>
                            <span className="text-keterangan text-teks-sekunder">
                                {b.DibeliOleh ?? '—'}
                                {b.DibeliPada ? ` | ${FormatTanggalWaktu(b.DibeliPada)}` : ''}
                            </span>
                        </span>
                    );
                }

                return bolehCatat ? (
                    <Tombol type="button" varian="sekunder" onClick={() => saatCatat(b)}>
                        Catat pembelian
                    </Tombol>
                ) : (
                    <span className="text-teks-sekunder">Belum dibeli</span>
                );
            },
        },
    ];
}

type Dialog = 'Tolak' | 'Batalkan' | 'JadikanPo' | null;

/**
 * F-04 PR: detail permintaan pembelian (ajukan, setujui/tolak, jadikan PO, batalkan). Kebutuhan lain (D-436) dibeli lalu
 * dicatat sebagai pengeluaran per baris, dan ringkasan membandingkan perkiraan dengan nota.
 */
export default function HalamanDetailPermintaan({
    Permintaan,
    Baris,
    Riwayat,
    Ringkasan,
    TampilHarga,
    OpsiPemasok,
    OpsiAkunSumber,
    Lampiran,
    HariIni,
    Tindakan,
}: PropsDetailPermintaan) {
    const [dialog, AturDialog] = useState<Dialog>(null);
    const [memproses, AturMemproses] = useState(false);
    const [pemasok, AturPemasok] = useState(Permintaan.Pemasok?.Uuid ?? '');
    const [dicatat, AturDicatat] = useState<BarisDetailPermintaan | null>(null);
    const kolomBaris = useMemo(
        // Selama Belanja langsung tersedia, kebutuhan lain diisi di form itu (D-437), tombol per baris hanya untuk sisanya.
        () => SusunKolom(TampilHarga, Tindakan.CatatPengeluaran && !Tindakan.BelanjaLangsung, AturDicatat),
        [TampilHarga, Tindakan.CatatPengeluaran, Tindakan.BelanjaLangsung],
    );
    const Kirim = (aksi: string, data: Record<string, string | null> = {}) =>
        router.post(`${alamat}/${Permintaan.Uuid}/${aksi}`, data, {
            preserveScroll: true,
            onStart: () => AturMemproses(true),
            onFinish: () => {
                AturMemproses(false);
                AturDialog(null);
            },
        });

    return (
        <TataLetakAplikasi
            judul={`Permintaan ${Permintaan.Nomor}`}
            jejak={[{ label: 'Permintaan pembelian', href: alamat }]}
        >
            <div className="flex flex-wrap items-center gap-2">
                <LabelStatusPembelian status={Permintaan.Status} label={Permintaan.LabelStatus} />
                <span className="text-isi text-teks-sekunder">
                    {Permintaan.NamaGudang}
                    {Permintaan.NamaOutlet ? ` | ${Permintaan.NamaOutlet}` : ''}
                </span>
            </div>

            {Permintaan.AlasanDitolak && Permintaan.Status === 'Draf' ? (
                <Pemberitahuan jenis="peringatan" judul="Permintaan ditolak">
                    {Permintaan.AlasanDitolak}. Perbaiki lalu ajukan lagi.
                </Pemberitahuan>
            ) : null}
            {Permintaan.AlasanBatal ? (
                <Pemberitahuan jenis="bahaya" judul="Permintaan dibatalkan">
                    {Permintaan.AlasanBatal}
                </Pemberitahuan>
            ) : null}
            {Permintaan.Status === 'Diajukan' && !Tindakan.Putuskan ? (
                <Pemberitahuan jenis="info" judul="Menunggu persetujuan">
                    Permintaan ini disetujui oleh pengguna lain yang berizin menyetujui pesanan pembelian (bukan pembuat
                    atau pengajunya).
                </Pemberitahuan>
            ) : null}
            {Permintaan.Pesanan ? (
                <Pemberitahuan jenis="sukses" judul="Sudah dijadikan pesanan pembelian">
                    <Link
                        href={`${AlamatPembelian}/pesanan/${Permintaan.Pesanan.Uuid}`}
                        className="font-mono underline"
                    >
                        {Permintaan.Pesanan.Nomor}
                    </Link>
                </Pemberitahuan>
            ) : null}

            <AksiHalaman
                langkah={[
                    ...(Tindakan.Ajukan
                        ? [{ label: 'Ajukan permintaan', saatKlik: () => Kirim('ajukan'), nonaktif: memproses }]
                        : []),
                    ...(Tindakan.Putuskan
                        ? [{ label: 'Setujui permintaan', saatKlik: () => Kirim('setujui'), nonaktif: memproses }]
                        : []),
                    ...(Tindakan.BelanjaLangsung
                        ? [
                              {
                                  label: 'Belanja langsung',
                                  saatKlik: () =>
                                      router.visit(`${AlamatPembelian}/belanja-stok?permintaan=${Permintaan.Uuid}`),
                              },
                          ]
                        : []),
                ]}
                lainnya={[
                    ...(Tindakan.JadikanPo
                        ? [{ label: 'Jadikan pesanan pembelian (pemasok)', saatKlik: () => AturDialog('JadikanPo') }]
                        : []),
                    ...(Tindakan.Ubah ? [{ label: 'Ubah draf', href: `${alamat}/${Permintaan.Uuid}/ubah` }] : []),
                    ...(Tindakan.Putuskan ? [{ label: 'Tolak', saatKlik: () => AturDialog('Tolak') }] : []),
                    ...(Tindakan.Batalkan
                        ? [{ label: 'Batalkan permintaan', saatKlik: () => AturDialog('Batalkan'), bahaya: true }]
                        : []),
                ]}
            />

            <KartuKeterangan>
                <Keterangan label="Nomor">
                    <span className="font-mono">{Permintaan.Nomor}</span>
                </Keterangan>
                <Keterangan label="Tanggal">{FormatTanggal(Permintaan.Tanggal)}</Keterangan>
                <Keterangan label="Dibutuhkan pada">
                    {Permintaan.DibutuhkanPada ? FormatTanggal(Permintaan.DibutuhkanPada) : '—'}
                </Keterangan>
                <Keterangan label="Pemasok usulan">
                    {Permintaan.Pemasok
                        ? `${Permintaan.Pemasok.Nama} (${Permintaan.Pemasok.Kode})`
                        : 'Belum ditentukan'}
                </Keterangan>
                <Keterangan label="Dibuat oleh">{Permintaan.DibuatOleh ?? '—'}</Keterangan>
                {Permintaan.DiputuskanOleh ? (
                    <Keterangan label="Disetujui">
                        {Permintaan.DiputuskanOleh}
                        {Permintaan.DiputuskanPada ? ` | ${FormatTanggalWaktu(Permintaan.DiputuskanPada)}` : ''}
                    </Keterangan>
                ) : null}
                {Permintaan.Catatan ? <Keterangan label="Catatan">{Permintaan.Catatan}</Keterangan> : null}
            </KartuKeterangan>

            {Ringkasan !== null && Ringkasan.JumlahDibeli > 0 ? (
                <Panel judul="Perkiraan dan nota" idJudul="judul-ringkasan-permintaan">
                    <KartuKeterangan>
                        <Keterangan label="Kebutuhan lain sudah dibeli">
                            {Ringkasan.JumlahDibeli.toLocaleString('id-ID')} dari{' '}
                            {Ringkasan.JumlahBebas.toLocaleString('id-ID')}
                        </Keterangan>
                        <Keterangan label="Perkiraan yang sudah dibeli">
                            {FormatRupiah(Ringkasan.PerkiraanDibeli)}
                        </Keterangan>
                        <Keterangan label="Sesuai nota">{FormatRupiah(Ringkasan.Realisasi)}</Keterangan>
                        <Keterangan label="Selisih">
                            {Number(Ringkasan.Selisih) > 0
                                ? `Lebih mahal ${FormatRupiah(Ringkasan.Selisih)}`
                                : Number(Ringkasan.Selisih) < 0
                                  ? `Lebih murah ${FormatRupiah(String(Math.abs(Number(Ringkasan.Selisih))))}`
                                  : 'Sesuai perkiraan'}
                        </Keterangan>
                    </KartuKeterangan>
                </Panel>
            ) : null}

            <Panel judul="Barang" idJudul="judul-barang-permintaan">
                <TabelData
                    id="pembelian-permintaan-baris"
                    label={`Barang diminta, ${String(Baris.length)} baris`}
                    kolom={kolomBaris}
                    sumber={{ mode: 'lokal', data: Baris }}
                    ambilIdBaris={(b) => String(b.Id)}
                    cari="Cari nama produk atau SKU"
                    kosong={{ judul: 'Permintaan ini belum berisi barang.' }}
                />
            </Panel>

            <DaftarRiwayatDokumen riwayat={Riwayat} />

            {dicatat !== null ? (
                <DialogCatatPengeluaran
                    alamat={`${alamat}/${Permintaan.Uuid}/catat-pengeluaran/${String(dicatat.Id)}`}
                    baris={dicatat}
                    opsiAkun={OpsiAkunSumber}
                    hariIni={HariIni}
                    lampiran={Lampiran}
                    saatTutup={() => AturDicatat(null)}
                />
            ) : null}

            {dialog === 'Tolak' ? (
                <DialogAlasan
                    judul={`Tolak permintaan ${Permintaan.Nomor}?`}
                    keterangan="Permintaan kembali ke draf agar pembuat bisa memperbaikinya."
                    labelAksi="Tolak permintaan"
                    alamat={`${alamat}/${Permintaan.Uuid}/tolak`}
                    saatTutup={() => AturDialog(null)}
                />
            ) : null}
            {dialog === 'Batalkan' ? (
                <DialogAlasan
                    judul={`Batalkan permintaan ${Permintaan.Nomor}?`}
                    keterangan="Permintaan yang dibatalkan tidak bisa dijadikan pesanan pembelian."
                    labelAksi="Batalkan permintaan"
                    alamat={`${alamat}/${Permintaan.Uuid}/batalkan`}
                    saatTutup={() => AturDialog(null)}
                />
            ) : null}
            {dialog === 'JadikanPo' ? (
                <DialogKonfirmasi
                    judul={`Jadikan ${Permintaan.Nomor} pesanan pembelian?`}
                    labelAksi="Buat draf pesanan"
                    varian="utama"
                    memproses={memproses}
                    nonaktif={pemasok === ''}
                    saatBatal={() => AturDialog(null)}
                    saatKonfirmasi={() => Kirim('jadikan-po', { UuidPemasok: pemasok === '' ? null : pemasok })}
                >
                    <div className="flex flex-col gap-3">
                        <p>
                            Semua barang disalin ke draf pesanan dengan perkiraan harga. Periksa dan ajukan setelahnya.
                        </p>
                        <BidangPilihan
                            label="Pemasok"
                            nilai={pemasok}
                            kosong="Pilih pemasok"
                            opsi={OpsiPemasok.filter((p) => p.Aktif || p.Uuid === pemasok).map((p) => ({
                                Nilai: p.Uuid,
                                Label: p.Nama,
                                Keterangan: p.Kode,
                            }))}
                            saatBerubah={AturPemasok}
                            required
                        />
                    </div>
                </DialogKonfirmasi>
            ) : null}
        </TataLetakAplikasi>
    );
}
