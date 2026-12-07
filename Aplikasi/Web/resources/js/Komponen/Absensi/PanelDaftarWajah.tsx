import { CameraIcon, ScanFaceIcon, SunIcon, UserRoundIcon } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useId, useState } from 'react';

import PemindaiWajah, { type HasilFoto } from '@/Komponen/Absensi/PemindaiWajah';
import Tombol from '@/Komponen/Formulir/Tombol';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { KirimJson } from '@/Pustaka/PermintaanJson';
import { ALAMAT_ABSEN } from '@/Fitur/Absensi/Alamat';
import type { PropsAbsenSaya } from '@/Tipe/Karyawan';

/**
 * Pendaftaran wajah sekali (persetujuan UU PDP, lalu rekam foto). Langsung aktif tanpa persetujuan pengelola (D-45).
 * Tampilan sambutan (D-370): tiga langkah bernomor, tips sebagai ubin ikon, persetujuan ringkas dengan naskah lengkap
 * yang bisa dibuka, dan tombol Mulai rekam wajah yang menempel di bawah layar.
 */
export default function PanelDaftarWajah({
    Wajah,
    AlamatModelWajah,
    JumlahFotoDaftar,
    daring,
    alamatDasar = ALAMAT_ABSEN,
}: Pick<PropsAbsenSaya, 'Wajah' | 'AlamatModelWajah' | 'JumlahFotoDaftar'> & {
    daring: boolean;
    alamatDasar?: string;
}) {
    const [setuju, AturSetuju] = useState(false);
    const [pindai, AturPindai] = useState(false);
    const [mengirim, AturMengirim] = useState(false);
    const [galat, AturGalat] = useState<string | null>(null);
    const idSetuju = useId();

    const Kirim = async (foto: HasilFoto[]) => {
        AturPindai(false);
        AturMengirim(true);
        AturGalat(null);

        try {
            await KirimJson(`${alamatDasar}/wajah`, {
                SidikWajah: foto.map((f) => f.Sidik),
                Foto: foto.map((f) => f.Swafoto),
                Persetujuan: setuju,
            });
            router.reload();
        } catch (kesalahan) {
            AturGalat(kesalahan instanceof Error ? kesalahan.message : 'Pendaftaran wajah gagal. Coba lagi.');
        } finally {
            AturMengirim(false);
        }
    };

    const [rinci, AturRinci] = useState(false);
    const langkah = [
        {
            Judul: 'Rekam wajah',
            Keterangan: `${String(JumlahFotoDaftar)} foto dengan kamera depan, sekitar 30 detik. Sekali saja.`,
        },
        { Judul: 'Izinkan kamera dan lokasi', Keterangan: 'Diminta HP saat absen pertama.' },
        { Judul: 'Siap absen', Keterangan: 'Setelah itu cukup satu ketukan tiap hari.' },
    ];
    const tips = [
        { Ikon: SunIcon, Teks: 'Tempat terang' },
        { Ikon: ScanFaceIcon, Teks: 'Tanpa masker dan kacamata gelap' },
        { Ikon: UserRoundIcon, Teks: 'Lurus ke kamera' },
    ];

    return (
        <section className="flex flex-col gap-3" aria-labelledby="judul-daftar-wajah">
            <h2 id="judul-daftar-wajah" className="sr-only">
                Daftarkan wajah
            </h2>
            {Wajah?.Status === 'Ditolak' ? (
                <div className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-3">
                    <LabelStatus jenis="bahaya" teks="Ditolak, daftar ulang" />
                    {Wajah.AlasanTolak ? (
                        <Pemberitahuan jenis="peringatan">Alasan pengelola: {Wajah.AlasanTolak}</Pemberitahuan>
                    ) : null}
                </div>
            ) : null}

            <ol
                className="flex flex-col rounded-panel border border-garis bg-permukaan p-4"
                aria-label="Langkah sebelum absen"
            >
                {langkah.map((l, indeks) => (
                    <li
                        key={l.Judul}
                        aria-current={indeks === 0 ? 'step' : undefined}
                        className="relative flex gap-3 pb-4 last:pb-0"
                    >
                        {indeks < langkah.length - 1 ? (
                            <span aria-hidden="true" className="absolute top-9 bottom-1 left-4 w-0.5 bg-garis" />
                        ) : null}
                        <span
                            className={`grid size-8 shrink-0 place-items-center rounded-full text-label font-semibold ${
                                indeks === 0 ? 'bg-brand-gelap text-permukaan' : 'bg-permukaan-redup text-teks-sekunder'
                            }`}
                        >
                            {indeks + 1}
                        </span>
                        <span className="flex flex-col gap-0.5">
                            <span
                                className={`text-isi font-semibold ${indeks === 0 ? 'text-teks-utama' : 'text-teks-sekunder'}`}
                            >
                                {l.Judul}
                            </span>
                            <span className="text-keterangan text-teks-sekunder">{l.Keterangan}</span>
                        </span>
                    </li>
                ))}
            </ol>

            <ul className="grid grid-cols-3 gap-2" aria-label="Tips rekam wajah">
                {tips.map(({ Ikon, Teks }) => (
                    <li
                        key={Teks}
                        className="flex flex-col items-center gap-1.5 rounded-panel bg-permukaan px-2 py-3 text-center text-keterangan font-semibold text-teks-utama"
                    >
                        <Ikon aria-hidden="true" className="size-5 text-brand" />
                        {Teks}
                    </li>
                ))}
            </ul>

            <div className="flex flex-col gap-2 rounded-panel border border-garis bg-permukaan p-4">
                <label htmlFor={idSetuju} className="flex items-start gap-3 text-keterangan text-teks-utama">
                    <input
                        id={idSetuju}
                        type="checkbox"
                        className="mt-0.5 size-5 shrink-0 accent-brand"
                        checked={setuju}
                        onChange={(peristiwa) => AturSetuju(peristiwa.target.checked)}
                    />
                    <span>
                        Saya setuju data wajah saya dipakai toko ini <strong>hanya untuk absensi</strong>, disimpan
                        terenkripsi, dan dihapus saat saya berhenti bekerja.
                    </span>
                </label>
                {rinci ? (
                    <p className="pl-8 text-keterangan text-teks-sekunder">
                        Yang diproses: foto dan sidik wajah. Dasar hukum: UU No. 27 Tahun 2022 tentang Pelindungan Data
                        Pribadi. Data tidak dibagikan ke pihak lain dan hanya dipakai mencocokkan wajah saat absen.
                    </p>
                ) : null}
                <button
                    type="button"
                    aria-expanded={rinci}
                    onClick={() => AturRinci(!rinci)}
                    className="self-start pl-8 text-keterangan font-semibold text-brand underline-offset-4 hover:underline"
                >
                    {rinci ? 'Tutup rincian' : 'Baca selengkapnya'}
                </button>
            </div>

            {galat ? <Pemberitahuan jenis="bahaya">{galat}</Pemberitahuan> : null}

            {pindai ? (
                <PemindaiWajah
                    alamatModel={AlamatModelWajah}
                    mode="daftar"
                    judul="Rekam wajah"
                    jumlah={JumlahFotoDaftar}
                    saatSelesai={(hasil) => void Kirim(hasil)}
                    saatBatal={() => AturPindai(false)}
                    saatGalat={(pesan) => {
                        AturPindai(false);
                        AturGalat(pesan);
                    }}
                />
            ) : null}

            <div className="fixed inset-x-0 bottom-0 z-10 border-t border-garis bg-permukaan tepi-bawah-aman">
                <div className="mx-auto flex w-full max-w-md flex-col gap-1 px-4 pt-3 pb-3">
                    <Tombol
                        ukuran="besar"
                        disabled={!setuju || !daring}
                        memproses={mengirim}
                        onClick={() => AturPindai(true)}
                    >
                        <CameraIcon aria-hidden="true" className="size-4" />
                        Mulai rekam wajah
                    </Tombol>
                    {!setuju || !daring ? (
                        <p className="text-center text-keterangan text-teks-sekunder">
                            {!daring ? 'Butuh koneksi internet.' : 'Centang persetujuan dulu.'}
                        </p>
                    ) : null}
                </div>
            </div>
        </section>
    );
}
