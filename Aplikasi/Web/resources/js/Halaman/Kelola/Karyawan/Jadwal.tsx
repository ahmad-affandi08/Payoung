import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { useState } from 'react';

import DialogIsiMassal from '@/Komponen/Karyawan/Jadwal/DialogIsiMassal';
import DialogKebutuhanStaf from '@/Komponen/Karyawan/Jadwal/DialogKebutuhanStaf';
import DialogShiftKerja from '@/Komponen/Karyawan/Jadwal/DialogShiftKerja';
import DialogShiftKosong from '@/Komponen/Karyawan/Jadwal/DialogShiftKosong';
import DialogUbahSel from '@/Komponen/Karyawan/Jadwal/DialogUbahSel';
import KisiJadwal from '@/Komponen/Karyawan/Jadwal/KisiJadwal';
import PanelPerhatianJadwal, { type ShiftDitolak } from '@/Komponen/Karyawan/Jadwal/PanelPerhatianJadwal';
import BidangOutlet from '@/Komponen/Formulir/BidangOutlet';
import KotakCentang from '@/Komponen/Formulir/KotakCentang';
import Tombol from '@/Komponen/Formulir/Tombol';
import AksiHalaman from '@/Komponen/Kelola/AksiHalaman';
import DaftarGalatServer from '@/Komponen/Katalog/DaftarGalatServer';
import PesanHanyaLihat from '@/Komponen/Katalog/PesanHanyaLihat';
import DialogKonfirmasi from '@/Komponen/Tindakan/DialogKonfirmasi';
import { Button } from '@/Komponen/Ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Komponen/Ui/dropdown-menu';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import {
    AdaGalatJam,
    BarisKosong,
    BuatIsian,
    GeserTanggal,
    SusunPilihanJam,
    SusunSelBerubah,
    type BarisIsian,
    type Isian,
} from '@/Fitur/Karyawan/LogikaJadwal';
import {
    CariJamKurangStaf,
    FormatDurasi,
    HitungPersenBiaya,
    LabelMinggu,
    PeriksaSel,
    SusunBlokSel,
    SusunRingkasanHari,
} from '@/Fitur/Karyawan/PeriksaJadwal';
import { FormatPersen, FormatRupiah } from '@/Pustaka/Format';
import { JumlahkanDesimal } from '@/Pustaka/HitungDesimal';
import { useWhatsappTersedia } from '@/Pustaka/Whatsapp';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { PropsBersamaAplikasi } from '@/Tipe/Aplikasi';
import type { DataJadwalMingguan, PropsJadwalKerja } from '@/Tipe/Karyawan';

const alamat = '/kelola/karyawan/jadwal';

type Dialog =
    | { jenis: 'shift' | 'massal' | 'kebutuhan' | 'terbitkan' | 'susun' }
    | { jenis: 'sel'; uuid: string; tanggal: string }
    | { jenis: 'kosong'; tanggal: string }
    | null;

const jadwalKosong: DataJadwalMingguan = {
    Hari: [],
    Baris: [],
    ShiftKerja: [],
    Kebutuhan: [],
    Kekurangan: [],
    TukarShift: [],
    ShiftTerbuka: [],
    JumlahDraf: 0,
    Aturan: {
        BatasJamMingguan: null,
        JedaIstirahatMinimalJam: null,
        JadwalPerluTerbit: false,
        TargetPersenBiayaStaf: null,
        LiburMinimalPerMinggu: null,
    },
};

/**
 * F-18 EMP-02, D-251, D-361: jadwal kerja mingguan per outlet dalam kisi karyawan × Senin–Minggu. Klik sel untuk mengubah
 * shift, lalu Simpan jadwal. Peringatan jam seminggu, jeda istirahat, cuti, dan waktu tidak bisa tampil langsung.
 * Draf diterbitkan sekaligus (opsional dikirim WhatsApp), jadwal bisa disusun otomatis dari kebutuhan staf atau
 * penjualan, dan shift kosong bisa diambil karyawan. Ringkasan per hari memuat biaya staf dan perkiraan penjualan
 * bagi yang berhak melihatnya.
 */
export default function HalamanJadwalKerja({
    OpsiOutlet,
    UuidOutlet,
    Senin,
    HariIni,
    Jadwal: data,
    Penjualan,
    Izin,
}: PropsJadwalKerja) {
    const { props } = usePage<PropsBersamaAplikasi>();
    const whatsappTersedia = useWhatsappTersedia();
    const Jadwal = data ?? jadwalKosong;
    const [isian, AturIsian] = useState<Isian>(() => BuatIsian(Jadwal.Baris));
    // Jadwal dari server berubah (isi massal, salin, tukar shift, atau simpan berhasil): isian dimuat ulang dari server.
    // Dibandingkan menurut isinya, jadi simpan yang gagal (jadwal sama) tidak membuang ketikan pengguna.
    const jejakServer = JSON.stringify(Jadwal.Baris);
    const [jejakTerakhir, AturJejakTerakhir] = useState(jejakServer);

    if (jejakTerakhir !== jejakServer) {
        AturJejakTerakhir(jejakServer);
        AturIsian(BuatIsian(Jadwal.Baris));
    }

    const [dialog, AturDialog] = useState<Dialog>(null);
    const [memproses, AturMemproses] = useState(false);
    const [kirimWa, AturKirimWa] = useState(false);
    const berubah = SusunSelBerubah(Jadwal.Baris, isian);
    const galatLokal = AdaGalatJam(berubah);
    const ringkasan = SusunRingkasanHari(Jadwal, isian, Penjualan, Izin.Gaji);
    const jamKurang = CariJamKurangStaf(Jadwal, isian, Penjualan);
    const shiftDitolak: ShiftDitolak[] = Jadwal.Baris.flatMap((b) =>
        Object.entries(b.Jadwal).flatMap(([tanggal, daftar]) =>
            daftar
                .filter((s) => !s.OutletLain && s.Konfirmasi === 'Ditolak' && tanggal >= HariIni)
                .map((s) => ({
                    Nama: b.Nama,
                    Tanggal: tanggal,
                    JamMulai: s.JamMulai,
                    JamSelesai: s.JamSelesai,
                    Alasan: s.AlasanTolak,
                })),
        ),
    );
    const totalBiaya = Izin.Gaji ? JumlahkanDesimal(ringkasan.map((r) => r.Biaya ?? '0')) : null;
    const totalJual = Penjualan ? JumlahkanDesimal(ringkasan.map((r) => r.Penjualan ?? '0')) : null;
    const persenMinggu = totalBiaya !== null && totalJual !== null ? HitungPersenBiaya(totalBiaya, totalJual) : null;
    const totalMenit = ringkasan.reduce((m, r) => m + r.Menit, 0);
    const bolehUbah = Izin.Kelola && UuidOutlet !== null && data !== null;
    const tanggalKosong = Jadwal.Hari.filter((t) => t >= HariIni);
    const Buka = (uuidOutlet: string | null, senin: string) =>
        router.get(alamat, { ...(uuidOutlet ? { outlet: uuidOutlet } : {}), minggu: senin }, { preserveState: false });
    const KirimAksi = (jalur: string, tambahan: Record<string, unknown> = {}, selesai?: () => void) =>
        router.post(
            `${alamat}/${jalur}`,
            { UuidOutlet, Senin, ...tambahan },
            {
                preserveScroll: true,
                onStart: () => AturMemproses(true),
                onFinish: () => AturMemproses(false),
                ...(selesai ? { onSuccess: selesai } : {}),
            },
        );
    const UbahSel = (uuid: string, tanggal: string, baris: BarisIsian[]) =>
        AturIsian((lama) => ({
            ...lama,
            [uuid]: { ...lama[uuid], [tanggal]: baris.length === 0 ? [BarisKosong()] : baris },
        }));
    const Simpan = () =>
        router.put(
            alamat,
            { UuidOutlet, Senin, Sel: berubah },
            { preserveScroll: true, onStart: () => AturMemproses(true), onFinish: () => AturMemproses(false) },
        );
    const Tutup = () => AturDialog(null);
    const terbitkan =
        bolehUbah && Jadwal.JumlahDraf > 0 ? (
            <Tombol onClick={() => AturDialog({ jenis: 'terbitkan' })} disabled={berubah.length > 0}>
                Terbitkan {Jadwal.JumlahDraf} shift
            </Tombol>
        ) : undefined;
    const selTerbuka = dialog?.jenis === 'sel' ? Jadwal.Baris.find((b) => b.Uuid === dialog.uuid) : undefined;

    return (
        <TataLetakAplikasi judul="Jadwal kerja">
            <p className="max-w-3xl text-isi text-teks-sekunder">
                Klik sel untuk mengatur shift, lalu simpan. Tanda segitiga menandai jadwal yang perlu dicek.
            </p>
            {!Izin.Kelola ? <PesanHanyaLihat izin="karyawan.kelola" objek="jadwal kerja" /> : null}
            <DaftarGalatServer galat={props.errors} />

            <AksiHalaman
                utama={
                    terbitkan ??
                    (bolehUbah ? (
                        <Tombol onClick={() => AturDialog({ jenis: 'massal' })}>Isi massal</Tombol>
                    ) : undefined)
                }
                lainnya={[
                    ...(bolehUbah ? [{ label: 'Susun otomatis', saatKlik: () => AturDialog({ jenis: 'susun' }) }] : []),
                    ...(bolehUbah && terbitkan
                        ? [{ label: 'Isi massal', saatKlik: () => AturDialog({ jenis: 'massal' }) }]
                        : []),
                    ...(whatsappTersedia && bolehUbah
                        ? [{ label: 'Kirim ke karyawan', saatKlik: () => KirimAksi('umumkan') }]
                        : []),
                    ...(bolehUbah ? [] : [{ label: 'Cuti & izin', href: '/kelola/karyawan/cuti' }]),
                ]}
            >
                {bolehUbah ? (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline">
                                Atur
                                <ChevronDownIcon aria-hidden="true" className="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem onSelect={() => KirimAksi('salin')}>Salin minggu lalu</DropdownMenuItem>
                            {tanggalKosong.length > 0 ? (
                                <DropdownMenuItem
                                    onSelect={() => AturDialog({ jenis: 'kosong', tanggal: tanggalKosong[0] ?? '' })}
                                >
                                    Buat shift kosong
                                </DropdownMenuItem>
                            ) : null}
                            <DropdownMenuItem onSelect={() => AturDialog({ jenis: 'shift' })}>
                                Shift kerja
                            </DropdownMenuItem>
                            <DropdownMenuItem onSelect={() => AturDialog({ jenis: 'kebutuhan' })}>
                                Kebutuhan staf
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/kelola/karyawan/cuti">Cuti dan izin</Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/kelola/karyawan/aturan-kehadiran">Aturan jadwal & kehadiran</Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                ) : null}
            </AksiHalaman>

            {/* D-279: bilah ini menyambung ke kepala halaman sebagai satu kartu (Gaya/Aplikasi.css). */}
            <div data-slot="bilah-halaman" className="flex flex-wrap items-end gap-3">
                <div className="w-full sm:w-64">
                    <BidangOutlet
                        nilai={UuidOutlet ?? ''}
                        opsi={OpsiOutlet.map((o) => ({ Nilai: o.Uuid, Label: o.Nama }))}
                        saatBerubah={(uuid) => Buka(uuid, Senin)}
                    />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Minggu sebelumnya"
                        onClick={() => Buka(UuidOutlet, GeserTanggal(Senin, -7))}
                    >
                        <ChevronLeftIcon aria-hidden="true" className="size-4" />
                    </Button>
                    <span className="min-w-40 text-center text-isi font-semibold tabular-nums">
                        {LabelMinggu(Senin, GeserTanggal(Senin, 6))}
                    </span>
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Minggu berikutnya"
                        onClick={() => Buka(UuidOutlet, GeserTanggal(Senin, 7))}
                    >
                        <ChevronRightIcon aria-hidden="true" className="size-4" />
                    </Button>
                    {Jadwal.Hari.length > 0 && !Jadwal.Hari.includes(HariIni) ? (
                        <Button variant="outline" onClick={() => Buka(UuidOutlet, '')}>
                            Minggu ini
                        </Button>
                    ) : null}
                </div>
            </div>

            {data !== null && Jadwal.Baris.length > 0 ? (
                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Ringkasan minggu ini">
                    <div className="flex flex-col">
                        <dt className="text-keterangan text-teks-sekunder">Jam kerja terjadwal</dt>
                        <dd className="text-subjudul font-semibold tabular-nums text-teks-utama">
                            {FormatDurasi(totalMenit)}
                        </dd>
                    </div>
                    {totalBiaya !== null ? (
                        <div className="flex flex-col">
                            <dt className="text-keterangan text-teks-sekunder">Perkiraan biaya staf</dt>
                            <dd className="text-subjudul font-semibold tabular-nums text-teks-utama">
                                {FormatRupiah(totalBiaya)}
                            </dd>
                        </div>
                    ) : null}
                    {totalJual !== null ? (
                        <div className="flex flex-col">
                            <dt className="text-keterangan text-teks-sekunder">Perkiraan penjualan</dt>
                            <dd className="text-subjudul font-semibold tabular-nums text-teks-utama">
                                {FormatRupiah(totalJual)}
                            </dd>
                        </div>
                    ) : null}
                    {persenMinggu !== null ? (
                        <div className="flex flex-col">
                            <dt className="text-keterangan text-teks-sekunder">Biaya staf dari penjualan</dt>
                            <dd className="text-subjudul font-semibold tabular-nums text-teks-utama">
                                {FormatPersen(persenMinggu)}%
                                {Jadwal.Aturan.TargetPersenBiayaStaf ? (
                                    <span className="text-keterangan font-normal text-teks-sekunder">
                                        {' '}
                                        | target {FormatPersen(Jadwal.Aturan.TargetPersenBiayaStaf)}%
                                    </span>
                                ) : null}
                            </dd>
                        </div>
                    ) : null}
                </dl>
            ) : null}

            {Jadwal.JumlahDraf > 0 ? (
                <Pemberitahuan jenis="info" judul={`${Jadwal.JumlahDraf} shift masih draf`}>
                    Karyawan belum melihatnya dan absensi belum memakainya sampai Anda menerbitkannya.
                </Pemberitahuan>
            ) : null}

            <PanelPerhatianJadwal
                alamat={alamat}
                kekurangan={Jadwal.Kekurangan}
                tukarShift={Jadwal.TukarShift}
                bolehKelola={Izin.Kelola}
                shiftKosongDiajukan={Jadwal.ShiftTerbuka.filter((s) => s.Status === 'Diajukan')}
                shiftDitolak={shiftDitolak}
                jamKurang={jamKurang}
            />

            {data === null ? (
                <Pemberitahuan jenis="info" judul="Belum ada outlet">
                    Tambahkan outlet dulu sebelum menyusun jadwal kerja.
                </Pemberitahuan>
            ) : Jadwal.Baris.length === 0 ? (
                <Pemberitahuan jenis="info" judul="Belum ada karyawan di outlet ini">
                    Tambahkan karyawan dengan outlet utama ini di menu Karyawan.
                </Pemberitahuan>
            ) : (
                <KisiJadwal
                    jadwal={Jadwal}
                    isian={isian}
                    hariIni={HariIni}
                    bolehKelola={bolehUbah}
                    ringkasan={ringkasan}
                    saatBukaSel={(uuid, tanggal) => AturDialog({ jenis: 'sel', uuid, tanggal })}
                    saatBuatShiftKosong={(tanggal) => AturDialog({ jenis: 'kosong', tanggal })}
                    saatBatalkanShiftKosong={(uuid) =>
                        router.post(`${alamat}/shift-kosong/${uuid}/batal`, {}, { preserveScroll: true })
                    }
                />
            )}

            {bolehUbah && Jadwal.Baris.length > 0 ? (
                <div className="sticky bottom-0 z-10 tepi-bawah-aman flex flex-wrap items-center gap-3 border-t border-garis bg-permukaan py-3">
                    <Tombol
                        type="button"
                        memproses={memproses}
                        disabled={berubah.length === 0 || galatLokal}
                        onClick={Simpan}
                    >
                        Simpan jadwal
                    </Tombol>
                    <span className="text-keterangan text-teks-sekunder">
                        {galatLokal
                            ? 'Periksa jam yang ditandai: format JJ:MM, isi keduanya atau kosongkan keduanya.'
                            : berubah.length === 0
                              ? 'Belum ada perubahan.'
                              : `${berubah.length} hari berubah${Jadwal.Aturan.JadwalPerluTerbit ? ', tersimpan sebagai draf' : ''}.`}
                    </span>
                </div>
            ) : null}

            {dialog?.jenis === 'sel' && selTerbuka ? (
                <DialogUbahSel
                    baris={selTerbuka}
                    tanggal={dialog.tanggal}
                    indeksHari={Jadwal.Hari.indexOf(dialog.tanggal)}
                    isian={isian[selTerbuka.Uuid]?.[dialog.tanggal] ?? [BarisKosong()]}
                    blok={SusunBlokSel(selTerbuka, isian, dialog.tanggal)}
                    shiftAktif={Jadwal.ShiftKerja.filter((s) => s.Aktif)}
                    namaShift={new Map(Jadwal.ShiftKerja.map((s) => [s.Uuid, s.Nama]))}
                    pilihanMulai={SusunPilihanJam(isian, 'JamMulai')}
                    pilihanSelesai={SusunPilihanJam(isian, 'JamSelesai')}
                    peringatan={PeriksaSel(
                        selTerbuka,
                        isian,
                        Jadwal.Hari,
                        dialog.tanggal,
                        Jadwal.Aturan.JedaIstirahatMinimalJam,
                    )}
                    saatUbah={(baris) => UbahSel(selTerbuka.Uuid, dialog.tanggal, baris)}
                    saatTutup={Tutup}
                />
            ) : null}
            {UuidOutlet && dialog?.jenis === 'kosong' ? (
                <DialogShiftKosong
                    alamat={alamat}
                    uuidOutlet={UuidOutlet}
                    tanggal={tanggalKosong}
                    tanggalAwal={dialog.tanggal}
                    shift={Jadwal.ShiftKerja}
                    saatTutup={Tutup}
                />
            ) : null}
            {dialog?.jenis === 'terbitkan' ? (
                <DialogKonfirmasi
                    judul={`Terbitkan ${Jadwal.JumlahDraf} shift?`}
                    labelAksi="Terbitkan jadwal"
                    varian="utama"
                    memproses={memproses}
                    saatKonfirmasi={() => KirimAksi('terbitkan', { Kirim: kirimWa }, Tutup)}
                    saatBatal={Tutup}
                >
                    <p>
                        Karyawan bisa melihat dan menjawab shiftnya di halaman Absen. Absensi dan gaji mulai memakai
                        jadwal ini.
                    </p>
                    {whatsappTersedia ? (
                        <KotakCentang
                            label="Kirim juga jadwalnya lewat WhatsApp"
                            nilai={kirimWa}
                            saatBerubah={AturKirimWa}
                        />
                    ) : null}
                </DialogKonfirmasi>
            ) : null}
            {dialog?.jenis === 'susun' ? (
                <DialogKonfirmasi
                    judul="Susun jadwal otomatis?"
                    labelAksi="Susun jadwal"
                    varian="utama"
                    memproses={memproses}
                    saatKonfirmasi={() => KirimAksi('susun-otomatis', {}, Tutup)}
                    saatBatal={Tutup}
                >
                    <p>
                        Hari yang masih kosong diisi menurut kebutuhan staf
                        {Penjualan?.TransaksiPerStafPerJam ? ' atau ramainya penjualan' : ''}. Cuti, waktu tidak bisa,
                        batas jam, dan jeda istirahat dihormati.
                    </p>
                    <p>Hasilnya berupa draf. Periksa dulu, lalu terbitkan.</p>
                </DialogKonfirmasi>
            ) : null}
            {UuidOutlet && dialog?.jenis === 'shift' ? (
                <DialogShiftKerja alamat={alamat} shift={Jadwal.ShiftKerja} saatTutup={Tutup} />
            ) : null}
            {UuidOutlet && dialog?.jenis === 'massal' ? (
                <DialogIsiMassal
                    alamat={alamat}
                    uuidOutlet={UuidOutlet}
                    senin={Senin}
                    hari={Jadwal.Hari}
                    karyawan={Jadwal.Baris}
                    shift={Jadwal.ShiftKerja}
                    saatTutup={Tutup}
                />
            ) : null}
            {UuidOutlet && dialog?.jenis === 'kebutuhan' ? (
                <DialogKebutuhanStaf
                    alamat={alamat}
                    uuidOutlet={UuidOutlet}
                    kebutuhan={Jadwal.Kebutuhan}
                    saatTutup={Tutup}
                />
            ) : null}
        </TataLetakAplikasi>
    );
}
