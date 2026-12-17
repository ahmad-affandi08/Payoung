import { Link, router, usePage } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';

import BilahAksiForm from '@/Komponen/Formulir/BilahAksiForm';
import BidangOutlet from '@/Komponen/Formulir/BidangOutlet';
import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeksPanjang from '@/Komponen/Formulir/BidangTeksPanjang';
import Tombol from '@/Komponen/Formulir/Tombol';
import TawaranDraf from '@/Komponen/Formulir/TawaranDraf';
import { useDrafLokal } from '@/Komponen/Formulir/useDrafLokal';
import DaftarGalatServer from '@/Komponen/Katalog/DaftarGalatServer';
import Panel from '@/Komponen/Kelola/Panel';
import { BuatKunciBaris, PeriksaBaris, SusunMasukanBaris } from '@/Komponen/Pembelian/AturanPembelian';
import { AlamatPembelian } from '@/Komponen/Pembelian/BagianDokumenPembelian';
import IsianBarisPembelian from '@/Komponen/Pembelian/IsianBarisPembelian';
import IsianKebutuhanLain, { PeriksaKebutuhanLain } from '@/Komponen/Pembelian/IsianKebutuhanLain';
import PemilihTanggal from '@/Komponen/Tanggal/PemilihTanggal';
import { Button } from '@/Komponen/Ui/button';
import { FormatLabelGudang } from '@/Pustaka/FormatPersediaan';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { PropsBersamaAplikasi } from '@/Tipe/Aplikasi';
import type { BarisIsianBebas, BarisKebutuhanLain, PropsFormPermintaan } from '@/Tipe/Pembelian';

const alamat = `${AlamatPembelian}/permintaan`;

/**
 * F-04 PR: form draf permintaan pembelian (buat/ubah). Memuat barang stok dan kebutuhan lain (D-436, bukan produk).
 * Harga di baris hanya perkiraan, dan tidak tampil bagi pemohon tanpa izin pembelian.
 */
export default function HalamanFormPermintaan({
    Mode,
    Permintaan,
    OpsiPemasok,
    OpsiGudang,
    OpsiKategori,
    TampilHarga,
    HariIni,
    MaksimalBaris,
}: PropsFormPermintaan) {
    const { props } = usePage<PropsBersamaAplikasi>();
    const galat = props.errors;
    const [pemasok, AturPemasok] = useState(Permintaan?.UuidPemasok ?? '');
    const [gudang, AturGudang] = useState(Permintaan?.UuidGudang ?? '');
    const [tanggal, AturTanggal] = useState(Permintaan?.Tanggal ?? HariIni);
    const [dibutuhkan, AturDibutuhkan] = useState(Permintaan?.DibutuhkanPada ?? '');
    const [catatan, AturCatatan] = useState(Permintaan?.Catatan ?? '');
    const [baris, AturBaris] = useState<BarisIsianBebas[]>(() =>
        (Permintaan?.Baris ?? []).map((b) => ({
            ...b,
            Kunci: BuatKunciBaris(),
            NomorBatch: '',
            TanggalKedaluwarsa: '',
            NomorSeri: [],
        })),
    );
    const [bebas, AturBebas] = useState<BarisKebutuhanLain[]>(() =>
        (Permintaan?.BarisBebas ?? []).map((b) => ({ ...b, Kunci: BuatKunciBaris() })),
    );
    const [periksa, AturPeriksa] = useState(false);
    const draf = useDrafLokal({
        nama: 'permintaan-pembelian',
        aktif: Permintaan === null,
        nilai: { pemasok, gudang, dibutuhkan, catatan, baris, bebas },
        kosong: (n) => n.baris.length === 0 && n.bebas.length === 0 && n.catatan.trim() === '',
    });
    const PulihkanDraf = () => {
        const isi = draf.Pulihkan();

        if (isi === null) {
            return;
        }

        AturPemasok(isi.pemasok);
        AturGudang(isi.gudang);
        AturDibutuhkan(isi.dibutuhkan);
        AturCatatan(isi.catatan);
        AturBaris(isi.baris.map((b) => ({ ...b, Kunci: BuatKunciBaris() })));
        AturBebas((isi.bebas ?? []).map((b) => ({ ...b, Kunci: BuatKunciBaris() })));
    };
    const [memproses, AturMemproses] = useState(false);
    const lanjutkan = useRef(false);
    const judul = Mode === 'Buat' ? 'Buat permintaan pembelian' : `Ubah draf ${Permintaan?.Nomor ?? ''}`;

    const Simpan = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        AturPeriksa(true);
        const adaGalat =
            gudang === '' ||
            baris.length + bebas.length === 0 ||
            baris.some((b) => Object.keys(PeriksaBaris(b, { wajibHarga: false, pelacakan: false })).length > 0) ||
            bebas.some((b) => Object.keys(PeriksaKebutuhanLain(b)).length > 0);

        if (adaGalat) {
            return;
        }

        const data = {
            UuidGudang: gudang,
            UuidPemasok: pemasok === '' ? null : pemasok,
            Tanggal: tanggal,
            DibutuhkanPada: dibutuhkan === '' ? null : dibutuhkan,
            Catatan: catatan === '' ? null : catatan,
            Baris: baris.map((b) => SusunMasukanBaris(b, false)),
            BarisBebas: bebas.map((b) => ({
                Nama: b.Nama.trim(),
                Satuan: b.Satuan.trim() === '' ? null : b.Satuan.trim(),
                Jumlah: b.Jumlah,
                Harga: b.Harga === '' ? null : b.Harga,
                UuidKategori: b.UuidKategori,
            })),
        };
        const opsi = {
            preserveScroll: true,
            onStart: () => AturMemproses(true),
            onFinish: () => AturMemproses(false),
            onSuccess: () => draf.Hapus(),
        };

        if (Mode === 'Buat' || Permintaan === null) {
            router.post(alamat, { ...data, Lanjutkan: lanjutkan.current }, opsi);
        } else {
            router.put(`${alamat}/${Permintaan.Uuid}`, { ...data, Lanjutkan: lanjutkan.current }, opsi);
        }
    };

    return (
        <TataLetakAplikasi judul={judul} jejak={[{ label: 'Permintaan pembelian', href: alamat }]}>
            <DaftarGalatServer
                galat={galat}
                kecuali={['UuidGudang', 'UuidPemasok', 'Tanggal', 'DibutuhkanPada', 'Catatan']}
            />
            {draf.tawaran ? (
                <TawaranDraf disimpan={draf.tawaran.Disimpan} saatLanjutkan={PulihkanDraf} saatBuang={draf.Buang} />
            ) : null}
            <form onSubmit={Simpan} noValidate aria-label={judul} className="flex flex-col gap-4">
                <Panel
                    judul="Permintaan"
                    idJudul="judul-dokumen-permintaan"
                    keterangan="Permintaan tidak mengubah stok. Harga hanya perkiraan. Pemasok dan harga final ditentukan saat dijadikan pesanan pembelian."
                >
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <BidangOutlet
                            label="Lokasi tujuan"
                            nilai={gudang}
                            kosong="Pilih lokasi stok"
                            opsi={OpsiGudang.filter((g) => g.Aktif || g.Uuid === gudang).map((g) => ({
                                Nilai: g.Uuid,
                                Label: FormatLabelGudang(g),
                            }))}
                            saatBerubah={AturGudang}
                            galat={galat.UuidGudang ?? (periksa && gudang === '' ? 'Pilih lokasi tujuan.' : undefined)}
                        />
                        <BidangPilihan
                            label="Pemasok usulan (opsional)"
                            nilai={pemasok}
                            kosong="Belum ditentukan"
                            opsi={[
                                { Nilai: '', Label: 'Belum ditentukan' },
                                ...OpsiPemasok.filter((p) => p.Aktif || p.Uuid === pemasok).map((p) => ({
                                    Nilai: p.Uuid,
                                    Label: p.Nama,
                                    Keterangan: p.Kode,
                                })),
                            ]}
                            saatBerubah={AturPemasok}
                            galat={galat.UuidPemasok}
                        />
                        <PemilihTanggal
                            id="tanggal-permintaan"
                            label="Tanggal permintaan"
                            nilai={tanggal}
                            required
                            saatBerubah={AturTanggal}
                            galat={galat.Tanggal}
                        />
                        <PemilihTanggal
                            id="dibutuhkan-permintaan"
                            label="Dibutuhkan pada (opsional)"
                            nilai={dibutuhkan}
                            min={tanggal}
                            saatBerubah={AturDibutuhkan}
                            galat={galat.DibutuhkanPada}
                        />
                    </div>
                    <BidangTeksPanjang
                        label="Catatan (opsional)"
                        nilai={catatan}
                        saatBerubah={AturCatatan}
                        galat={galat.Catatan}
                        baris={2}
                        maksimal={500}
                    />
                </Panel>

                <Panel
                    judul="Barang"
                    idJudul="judul-barang-permintaan"
                    keterangan={`${(baris.length + bebas.length).toLocaleString('id-ID')} dari ${MaksimalBaris.toLocaleString('id-ID')} baris`}
                >
                    <IsianBarisPembelian
                        judul="Barang yang diminta"
                        baris={baris}
                        saatBerubah={AturBaris}
                        uuidGudang={gudang === '' ? null : gudang}
                        uuidPemasok={pemasok === '' ? null : pemasok}
                        pelacakan={false}
                        periksa={periksa}
                        galatServer={galat}
                        maksimal={MaksimalBaris}
                        tanpaHarga={!TampilHarga}
                    />
                    {periksa && baris.length + bebas.length === 0 ? (
                        <p className="text-keterangan font-semibold text-bahaya">
                            Tambahkan minimal satu barang atau kebutuhan lain.
                        </p>
                    ) : null}
                </Panel>

                <Panel
                    judul="Kebutuhan lain"
                    idJudul="judul-kebutuhan-lain-permintaan"
                    keterangan="Untuk yang tidak dipantau stoknya, seperti sabun cuci piring, tisu, atau gas. Dicatat sebagai pengeluaran setelah dibeli."
                >
                    <IsianKebutuhanLain
                        baris={bebas}
                        saatBerubah={AturBebas}
                        opsiKategori={OpsiKategori}
                        tanpaHarga={!TampilHarga}
                        periksa={periksa}
                        galatServer={galat}
                        maksimal={MaksimalBaris - baris.length}
                    />
                </Panel>

                <BilahAksiForm>
                    <Tombol type="submit" memproses={memproses} onClick={() => (lanjutkan.current = true)}>
                        Simpan & ajukan
                    </Tombol>
                    <Tombol
                        type="submit"
                        varian="sekunder"
                        disabled={memproses}
                        onClick={() => (lanjutkan.current = false)}
                    >
                        Simpan draf
                    </Tombol>
                    <Button asChild variant="outline">
                        <Link href={Permintaan ? `${alamat}/${Permintaan.Uuid}` : alamat}>Batal</Link>
                    </Button>
                </BilahAksiForm>
            </form>
        </TataLetakAplikasi>
    );
}
