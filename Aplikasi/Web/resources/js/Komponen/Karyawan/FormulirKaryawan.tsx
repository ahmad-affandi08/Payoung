import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import BidangUang from '@/Komponen/Formulir/BidangUang';
import BidangHariLibur from '@/Komponen/Karyawan/BidangHariLibur';
import BidangTunjangan from '@/Komponen/Karyawan/BidangTunjangan';
import PemilihTanggal from '@/Komponen/Tanggal/PemilihTanggal';
import BidangTarifKehadiran from '@/Komponen/Karyawan/BidangTarifKehadiran';
import KotakCentang from '@/Komponen/Formulir/KotakCentang';
import DialogFormulir from '@/Komponen/Tindakan/DialogFormulir';
import Tombol from '@/Komponen/Formulir/Tombol';
import type { PropsBersamaAplikasi } from '@/Tipe/Aplikasi';
import type {
    BarisKaryawan,
    DasarGaji,
    OpsiUuidNama,
    SatuanTarif,
    SiklusGaji,
    TunjanganKaryawan,
} from '@/Tipe/Karyawan';

export const AlamatKaryawan = '/kelola/karyawan';

type IsianKaryawan = {
    Nama: string;
    Jabatan: string;
    LevelStaf: string;
    SiklusGaji: SiklusGaji;
    DasarGaji: DasarGaji;
    GajiPokok: string;
    TarifLemburPerJam: string;
    PotonganTerlambatPerMenit: string;
    PotonganTidakMasukPerHari: string;
    SatuanTarifLembur: SatuanTarif;
    SatuanPotonganTerlambat: SatuanTarif;
    SatuanPotonganTidakMasuk: SatuanTarif;
    UuidPengguna: string;
    UuidOutlet: string;
    IkutAbsensi: boolean;
    HariLibur: number[];
    TanggalMulaiKerja: string;
    TanggalBerhentiKerja: string;
    /** Null = pelihat tanpa izin gaji: tidak dikirim, jadi tidak terhapus. */
    Tunjangan: TunjanganKaryawan[] | null;
    IkutBpjsKesehatan: boolean;
    IkutBpjsKetenagakerjaan: boolean;
};

function BuatIsian(k: BarisKaryawan): IsianKaryawan {
    return {
        Nama: k.Nama,
        Jabatan: k.Jabatan ?? '',
        LevelStaf: k.LevelStaf ?? '',
        SiklusGaji: k.SiklusGaji,
        DasarGaji: k.DasarGaji,
        GajiPokok: (k.GajiPokok ?? '').replace(/\.00$/, ''),
        TarifLemburPerJam: (k.TarifLemburPerJam ?? '').replace(/\.00$/, ''),
        PotonganTerlambatPerMenit: (k.PotonganTerlambatPerMenit ?? '').replace(/\.00$/, ''),
        PotonganTidakMasukPerHari: (k.PotonganTidakMasukPerHari ?? '').replace(/\.00$/, ''),
        SatuanTarifLembur: k.SatuanTarifLembur,
        SatuanPotonganTerlambat: k.SatuanPotonganTerlambat,
        SatuanPotonganTidakMasuk: k.SatuanPotonganTidakMasuk,
        UuidPengguna: k.UuidPengguna ?? '',
        UuidOutlet: k.UuidOutlet ?? '',
        IkutAbsensi: k.IkutAbsensi,
        HariLibur: k.HariLibur,
        TanggalMulaiKerja: k.TanggalMulaiKerja ?? '',
        TanggalBerhentiKerja: k.TanggalBerhentiKerja ?? '',
        Tunjangan: k.Tunjangan?.map((t) => ({ ...t, Jumlah: t.Jumlah.replace(/\.00$/, '') })) ?? null,
        IkutBpjsKesehatan: k.IkutBpjsKesehatan,
        IkutBpjsKetenagakerjaan: k.IkutBpjsKetenagakerjaan,
    };
}

/**
 * Isian teks kosong dikirim sebagai null. Hari libur selalu dikirim (daftar kosong = tanpa libur tetap). Tunjangan hanya
 * dikirim bila pelihat boleh melihat gaji (D-376), supaya yang tidak boleh melihat tidak menghapusnya.
 */
export function SusunDataKaryawan(isian: IsianKaryawan): Record<string, unknown> {
    const { Tunjangan, ...lain } = isian;
    const data: Record<string, unknown> = Object.fromEntries(
        Object.entries(lain).map(([k, v]) => [
            k,
            typeof v === 'boolean' || Array.isArray(v) ? v : v.trim() === '' ? null : v.trim(),
        ]),
    );

    if (Tunjangan !== null) {
        data.Tunjangan = Tunjangan.map((t) => ({ Nama: t.Nama.trim(), Dasar: t.Dasar, Jumlah: t.Jumlah.trim() }));
    }

    return data;
}

type PropsIsiFormulirKaryawan = {
    karyawan: BarisKaryawan;
    opsiPengguna: OpsiUuidNama[];
    opsiOutlet: OpsiUuidNama[];
    /** Dipanggil setelah tersimpan (panel ubah menutup diri). */
    saatSelesai?: () => void;
    saatBatal: () => void;
    /** D-380: saklar BPJS usaha (Aturan gaji). Pilihan ikut BPJS hanya tampil untuk saklar yang menyala. */
    bpjsAktif?: { Kesehatan: boolean; Ketenagakerjaan: boolean } | undefined;
};

/** Isian formulir ubah karyawan (F-18). Karyawan baru ditambahkan lewat halaman Tambah anggota tim (D-101). */
function IsiFormulirKaryawan({
    karyawan,
    opsiPengguna,
    opsiOutlet,
    saatSelesai,
    saatBatal,
    bpjsAktif,
}: PropsIsiFormulirKaryawan) {
    const { props } = usePage<PropsBersamaAplikasi>();
    const galat = props.errors;
    const [isian, AturIsian] = useState<IsianKaryawan>(() => BuatIsian(karyawan));
    const [memproses, AturMemproses] = useState(false);
    const Ubah = (ubah: Partial<IsianKaryawan>) => AturIsian({ ...isian, ...ubah });
    // D-46: karyawan yang punya akun memakai nama akunnya (satu sumber nama).
    const akun = opsiPengguna.find((p) => p.Uuid === isian.UuidPengguna);

    const Simpan = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        const opsi = {
            preserveScroll: true,
            onStart: () => AturMemproses(true),
            onFinish: () => AturMemproses(false),
            onSuccess: () => saatSelesai?.(),
        };

        router.put(`${AlamatKaryawan}/${karyawan.Uuid}`, SusunDataKaryawan(isian) as never, opsi);
    };

    return (
        <form onSubmit={Simpan} className="flex flex-col gap-4" aria-label="Formulir karyawan" noValidate>
            <BidangTeks
                label="Nama karyawan"
                nilai={akun?.Nama ?? isian.Nama}
                saatBerubah={(nilai) => Ubah({ Nama: nilai })}
                galat={galat.Nama}
                {...(akun ? { keterangan: 'Nama mengikuti akun yang ditautkan.' } : {})}
                disabled={akun !== undefined}
                maxLength={150}
                required
            />
            <BidangTeks
                label="Jabatan (opsional)"
                nilai={isian.Jabatan}
                saatBerubah={(nilai) => Ubah({ Jabatan: nilai })}
                galat={galat.Jabatan}
                keterangan="Misal Barista, Terapis, Mekanik."
                maxLength={80}
            />
            <BidangTeks
                label="Level staf (opsional)"
                nilai={isian.LevelStaf}
                saatBerubah={(nilai) => Ubah({ LevelStaf: nilai })}
                galat={galat.LevelStaf}
                keterangan="Dipakai aturan komisi bertingkat, misal Senior atau Junior."
                maxLength={40}
            />
            <BidangPilihan
                label="Siklus gaji"
                nilai={isian.SiklusGaji}
                opsi={[
                    { Nilai: 'Bulanan', Label: 'Bulanan' },
                    { Nilai: 'Mingguan', Label: 'Mingguan' },
                ]}
                saatBerubah={(nilai) => Ubah({ SiklusGaji: nilai === 'Mingguan' ? 'Mingguan' : 'Bulanan' })}
                galat={galat.SiklusGaji}
            />
            <BidangPilihan
                label="Cara menghitung gaji pokok"
                nilai={isian.DasarGaji}
                opsi={[
                    { Nilai: 'Tetap', Label: `Gaji tetap per ${isian.SiklusGaji === 'Mingguan' ? 'minggu' : 'bulan'}` },
                    { Nilai: 'PerHariMasuk', Label: 'Upah per hari masuk' },
                ]}
                saatBerubah={(nilai) => Ubah({ DasarGaji: nilai === 'PerHariMasuk' ? 'PerHariMasuk' : 'Tetap' })}
                galat={galat.DasarGaji}
            />
            <BidangUang
                label={
                    isian.DasarGaji === 'PerHariMasuk'
                        ? 'Upah per hari masuk'
                        : isian.SiklusGaji === 'Mingguan'
                          ? 'Gaji pokok per minggu (opsional)'
                          : 'Gaji pokok (opsional)'
                }
                nilai={isian.GajiPokok}
                saatBerubah={(nilai) => Ubah({ GajiPokok: nilai })}
                galat={galat.GajiPokok}
                {...(isian.DasarGaji === 'PerHariMasuk'
                    ? {
                          required: true,
                          keterangan:
                              'Gaji pokok rekap = upah × hari masuk. Hari masuk bisa disesuaikan di draf rekap.',
                      }
                    : {})}
            />
            {isian.Tunjangan !== null ? (
                <BidangTunjangan
                    nilai={isian.Tunjangan}
                    siklusGaji={isian.SiklusGaji}
                    saatBerubah={(daftar) => Ubah({ Tunjangan: daftar })}
                    galat={galat}
                />
            ) : null}
            {bpjsAktif?.Kesehatan || bpjsAktif?.Ketenagakerjaan ? (
                <fieldset className="flex flex-col gap-1">
                    <legend className="text-label font-semibold text-teks-utama">Iuran BPJS</legend>
                    {bpjsAktif.Kesehatan ? (
                        <KotakCentang
                            label="Ikut BPJS Kesehatan"
                            nilai={isian.IkutBpjsKesehatan}
                            saatBerubah={(nilai) => Ubah({ IkutBpjsKesehatan: nilai })}
                        />
                    ) : null}
                    {bpjsAktif.Ketenagakerjaan ? (
                        <KotakCentang
                            label="Ikut BPJS Ketenagakerjaan"
                            nilai={isian.IkutBpjsKetenagakerjaan}
                            saatBerubah={(nilai) => Ubah({ IkutBpjsKetenagakerjaan: nilai })}
                        />
                    ) : null}
                    <p className="text-keterangan text-teks-sekunder">
                        Matikan untuk karyawan yang belum didaftarkan. Iurannya tidak dihitung di rekap gaji.
                    </p>
                </fieldset>
            ) : null}
            <div className="grid gap-4 sm:grid-cols-2">
                <PemilihTanggal
                    label="Mulai kerja (opsional)"
                    nilai={isian.TanggalMulaiKerja}
                    saatBerubah={(nilai) => Ubah({ TanggalMulaiKerja: nilai })}
                    galat={galat.TanggalMulaiKerja}
                    keterangan="Gaji bulan pertama dihitung prorata dari tanggal ini."
                />
                <PemilihTanggal
                    label="Berhenti kerja (opsional)"
                    nilai={isian.TanggalBerhentiKerja}
                    saatBerubah={(nilai) => Ubah({ TanggalBerhentiKerja: nilai })}
                    galat={galat.TanggalBerhentiKerja}
                    keterangan="Terisi otomatis saat karyawan dinonaktifkan."
                />
            </div>
            <BidangTarifKehadiran
                jenis="Lembur"
                satuan={isian.SatuanTarifLembur}
                nilai={isian.TarifLemburPerJam}
                siklusGaji={isian.SiklusGaji}
                dasarGaji={isian.DasarGaji}
                saatBerubah={(nilai) => Ubah({ TarifLemburPerJam: nilai })}
                saatBerubahSatuan={(satuan) => Ubah({ SatuanTarifLembur: satuan, TarifLemburPerJam: '' })}
                galat={galat.TarifLemburPerJam}
            />
            <BidangTarifKehadiran
                jenis="Terlambat"
                satuan={isian.SatuanPotonganTerlambat}
                nilai={isian.PotonganTerlambatPerMenit}
                siklusGaji={isian.SiklusGaji}
                dasarGaji={isian.DasarGaji}
                saatBerubah={(nilai) => Ubah({ PotonganTerlambatPerMenit: nilai })}
                saatBerubahSatuan={(satuan) => Ubah({ SatuanPotonganTerlambat: satuan, PotonganTerlambatPerMenit: '' })}
                galat={galat.PotonganTerlambatPerMenit}
            />
            <BidangTarifKehadiran
                jenis="TidakMasuk"
                satuan={isian.SatuanPotonganTidakMasuk}
                nilai={isian.PotonganTidakMasukPerHari}
                siklusGaji={isian.SiklusGaji}
                dasarGaji={isian.DasarGaji}
                saatBerubah={(nilai) => Ubah({ PotonganTidakMasukPerHari: nilai })}
                saatBerubahSatuan={(satuan) =>
                    Ubah({ SatuanPotonganTidakMasuk: satuan, PotonganTidakMasukPerHari: '' })
                }
                galat={galat.PotonganTidakMasukPerHari}
            />
            <BidangPilihan
                label="Akun untuk absen di POS (opsional)"
                nilai={isian.UuidPengguna}
                kosong="Tanpa akun"
                opsi={opsiPengguna.map((p) => ({ Nilai: p.Uuid, Label: p.Nama }))}
                saatBerubah={(nilai) => Ubah({ UuidPengguna: nilai })}
                galat={galat.UuidPengguna}
            />
            <BidangPilihan
                label="Outlet utama (opsional)"
                nilai={isian.UuidOutlet}
                kosong="Semua outlet"
                opsi={opsiOutlet.map((o) => ({ Nilai: o.Uuid, Label: o.Nama }))}
                saatBerubah={(nilai) => Ubah({ UuidOutlet: nilai })}
                galat={galat.UuidOutlet}
            />
            <BidangHariLibur
                nilai={isian.HariLibur}
                saatBerubah={(hari) => Ubah({ HariLibur: hari })}
                galat={galat.HariLibur ?? Object.entries(galat).find(([k]) => k.startsWith('HariLibur.'))?.[1]}
            />
            <div className="flex flex-col gap-1">
                <KotakCentang
                    label="Ikut absensi (absen masuk/pulang dari HP)"
                    nilai={isian.IkutAbsensi}
                    saatBerubah={(nilai) => Ubah({ IkutAbsensi: nilai })}
                />
                <p className="text-keterangan text-teks-sekunder">
                    Butuh akun masuk dengan email atau tautan absen pribadi. Yang tidak ikut absensi tidak dihitung
                    terlambat dan tidak dipotong.
                </p>
                {galat.IkutAbsensi ? (
                    <p className="text-keterangan font-semibold text-bahaya">{galat.IkutAbsensi}</p>
                ) : null}
            </div>
            <div className="flex flex-wrap justify-end gap-2">
                <Tombol type="button" varian="sekunder" onClick={saatBatal}>
                    Batal
                </Tombol>
                <Tombol type="submit" memproses={memproses}>
                    Simpan karyawan
                </Tombol>
            </div>
        </form>
    );
}

/** Panel ubah karyawan (F-18), dibuka dari menu aksi baris di halaman Tim. */
export default function FormulirKaryawan({
    karyawan,
    opsiPengguna,
    opsiOutlet,
    saatTutup,
    bpjsAktif,
}: {
    karyawan: BarisKaryawan;
    opsiPengguna: OpsiUuidNama[];
    opsiOutlet: OpsiUuidNama[];
    saatTutup: () => void;
    bpjsAktif?: { Kesehatan: boolean; Ketenagakerjaan: boolean };
}) {
    const { props } = usePage<PropsBersamaAplikasi>();

    return (
        <DialogFormulir
            judul={`Ubah karyawan ${karyawan.Nama}`}
            jenis="panel"
            galatUmum={props.errors.Umum}
            saatTutup={saatTutup}
        >
            <IsiFormulirKaryawan
                karyawan={karyawan}
                opsiPengguna={opsiPengguna}
                opsiOutlet={opsiOutlet}
                saatSelesai={saatTutup}
                saatBatal={saatTutup}
                bpjsAktif={bpjsAktif}
            />
        </DialogFormulir>
    );
}
