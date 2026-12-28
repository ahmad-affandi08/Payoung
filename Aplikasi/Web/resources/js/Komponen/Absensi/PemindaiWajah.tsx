import { CameraIcon, CheckCircle2Icon, ScanFaceIcon, TriangleAlertIcon, XCircleIcon, XIcon } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { Progress } from '@/Komponen/Ui/progress';
import { Spinner } from '@/Komponen/Ui/spinner';
import { AmbilSwafoto, MuatMesinWajah, PindaiWajah } from '@/Fitur/Absensi/MesinWajah';
import {
    AmbilPetunjukPosisi,
    AmbilTampilanKeadaan,
    BolehAmbilFoto,
    PenstabilKeadaan,
    TentukanKeadaan,
    type AlasanWajahGagal,
    type KeadaanPemindai,
    type PenilaianWajah,
    type SkorKeaslian,
} from '@/Fitur/Absensi/SidikWajah';
import { useMesinWajah } from '@/Fitur/Absensi/useMesinWajah';

export type HasilFoto = { Sidik: number[]; Swafoto: string; Skor?: SkorKeaslian };

type PropsPemindai = {
    alamatModel: string;
    /** `daftar`: merekam wajah baru (hijau bila wajah terbaca jelas). `absen`: hijau hanya bila cocok dengan wajah terdaftar. */
    mode: 'daftar' | 'absen';
    judul: string;
    /** Jumlah foto yang dikumpulkan sebelum [saatSelesai]; 1 untuk absen. */
    jumlah: number;
    /** Wajib pada mode `absen`: jawaban server apakah sidik ini cocok dengan wajah terdaftar. */
    cekKecocokan?: (sidik: number[]) => Promise<boolean>;
    saatSelesai: (hasil: HasilFoto[]) => void;
    saatBatal: () => void;
    saatGalat: (pesan: string) => void;
    /** D-459: kalimat di bawah status saat foto boleh diambil, misal nama toko tempat karyawan berada. */
    keterangan?: string;
};

/** Jeda antar-pemindaian (ms): cukup rapat untuk umpan balik terasa langsung, cukup longgar untuk HP biasa. */
const JEDA_PINDAI_MS = 90;
/** Seberapa sering sidik yang sama diperiksa ke server (ms), dan berapa lama jawabannya masih dianggap sahih. */
const JEDA_CEK_MS = 700;
const MASA_BERLAKU_CEK_MS = 3500;
/** Jeda sesudah satu foto pendaftaran, supaya foto berikutnya tidak identik. */
const JEDA_ANTAR_FOTO_MS = 1300;

const PETUNJUK_POSE = [
    'Hadap lurus ke kamera.',
    'Miringkan kepala sedikit ke kiri.',
    'Miringkan kepala sedikit ke kanan.',
];

/** Warna lingkaran & petunjuk per nada; selalu disertai ikon dan teks (warna bukan satu-satunya penanda). */
const kelasNada = {
    netral: { cincin: 'border-garis-input', petunjuk: 'bg-permukaan-redup text-teks-utama' },
    sukses: { cincin: 'border-sukses ring-4 ring-sukses-lembut', petunjuk: 'bg-sukses-lembut text-sukses' },
    bahaya: { cincin: 'border-bahaya ring-4 ring-bahaya-lembut', petunjuk: 'bg-bahaya-lembut text-bahaya' },
    peringatan: {
        cincin: 'border-peringatan ring-4 ring-peringatan-lembut',
        petunjuk: 'bg-peringatan-lembut text-peringatan',
    },
} as const;

type Kecocokan = { Hasil: 'cocok' | 'tidak-cocok'; Sidik: number[]; Skor?: SkorKeaslian | undefined; Waktu: number };

const Tunggu = (ms: number) => new Promise<void>((selesai) => setTimeout(selesai, ms));

/**
 * Kamera depan layar penuh dengan umpan balik langsung (D-186). Lingkaran **hijau** dan tombol "Ambil foto" aktif hanya
 * bila wajah memenuhi syarat (mode absen: cocok dengan wajah terdaftar menurut server); **merah** dan tombol mati bila
 * wajah tidak cocok atau tidak terbaca sebagai wajah asli; kuning saat posisi perlu diatur atau sedang diperiksa.
 * Foto tidak diambil otomatis: karyawan sendiri yang mengetuk tombol, sehingga bingkainya sesuai yang ia lihat.
 */
export default function PemindaiWajah({
    alamatModel,
    mode,
    judul,
    jumlah,
    cekKecocokan,
    saatSelesai,
    saatBatal,
    saatGalat,
    keterangan,
}: PropsPemindai) {
    const video = useRef<HTMLVideoElement>(null);
    const selesai = useRef(false);
    const penstabil = useRef(new PenstabilKeadaan());
    const keadaanRef = useRef<KeadaanPemindai>('menyiapkan');
    const sidikSegar = useRef<{ Sidik: number[]; Skor?: SkorKeaslian | undefined; Waktu: number } | null>(null);
    const kecocokan = useRef<Kecocokan | null>(null);
    const hasil = useRef<HasilFoto[]>([]);
    const sedangJeda = useRef(false);
    const [keadaan, AturKeadaan] = useState<KeadaanPemindai>('menyiapkan');
    const [alasan, AturAlasan] = useState<AlasanWajahGagal | null>(null);
    const [terkumpul, AturTerkumpul] = useState(0);
    const [jeda, AturJeda] = useState(false);
    const [kameraSiap, AturKameraSiap] = useState(false);
    const [galatCek, AturGalatCek] = useState(false);
    const [keaslianRendah, AturKeaslianRendah] = useState(false);
    const mesin = useMesinWajah(alamatModel, true);

    const Hentikan = useCallback(() => {
        selesai.current = true;
        const aliran = video.current?.srcObject;

        if (aliran !== null && aliran !== undefined && 'getTracks' in aliran) {
            aliran.getTracks().forEach((trek) => trek.stop());
        }
    }, []);

    useEffect(() => {
        selesai.current = false;
        let cekBerjalan = false;
        let cekTerakhir = 0;
        let gagalBerturut = 0;
        const sebelumnya = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const JalankanCek = (sidik: number[], skor: SkorKeaslian | undefined) => {
            if (mode !== 'absen' || cekKecocokan === undefined || cekBerjalan) {
                return;
            }

            cekBerjalan = true;
            cekTerakhir = Date.now();
            cekKecocokan(sidik)
                .then((cocok) => {
                    gagalBerturut = 0;
                    AturGalatCek(false);
                    kecocokan.current = {
                        Hasil: cocok ? 'cocok' : 'tidak-cocok',
                        Sidik: sidik,
                        Skor: skor,
                        Waktu: Date.now(),
                    };
                })
                .catch(() => {
                    gagalBerturut += 1;
                    AturGalatCek(gagalBerturut >= 3);
                })
                .finally(() => {
                    cekBerjalan = false;
                });
        };

        const Jalankan = async () => {
            // Kamera dan model disiapkan bersamaan; model biasanya sudah siap karena dimuat sejak halaman dibuka.
            const janjiMesin = MuatMesinWajah(alamatModel);
            janjiMesin.catch(() => undefined);
            let aliran: MediaStream;

            try {
                aliran = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                    audio: false,
                });
            } catch {
                saatGalat(
                    'Kamera tidak bisa dibuka. Izinkan akses kamera untuk situs ini di pengaturan browser, lalu coba lagi.',
                );

                return;
            }

            if (!video.current || selesai.current) {
                aliran.getTracks().forEach((trek) => trek.stop());

                return;
            }

            video.current.srcObject = aliran;

            try {
                await video.current.play();
            } catch {
                // Pemutaran otomatis ditolak browser: video tetap tampil begitu pengguna menyentuh layar.
            }

            AturKameraSiap(true);

            let human;

            try {
                human = await janjiMesin;
            } catch {
                Hentikan();
                saatGalat('Model wajah gagal dimuat. Periksa koneksi internet, lalu coba lagi.');

                return;
            }

            penstabil.current.Atur('tidak-ada-wajah');
            keadaanRef.current = 'tidak-ada-wajah';
            AturKeadaan('tidak-ada-wajah');
            let denganSidik = false;

            while (!selesai.current && video.current) {
                if (sedangJeda.current) {
                    await Tunggu(100);
                    continue;
                }

                const mulai = Date.now();
                // Absen: skor anti-tipu rendah hanya jadi tanda (D-347), pencocokan wajah di server tetap penentu.
                // Pendaftaran wajah tetap ketat supaya sidik acuan bersih.
                const pindai = await PindaiWajah(human, video.current, denganSidik, mode === 'absen');

                if (selesai.current || sedangJeda.current) {
                    continue;
                }

                // Wajah lolos tetapi sidik belum ada (bingkai pertama): belum boleh dianggap siap.
                const penilaian: PenilaianWajah =
                    pindai.Penilaian.Lolos && pindai.Sidik === null
                        ? { Lolos: false, Alasan: 'SidikKosong' }
                        : pindai.Penilaian;
                const kualitasBaik = penilaian.Lolos || (!penilaian.Lolos && penilaian.Alasan === 'SidikKosong');
                denganSidik = kualitasBaik;

                if (!kualitasBaik) {
                    sidikSegar.current = null;
                    kecocokan.current = null;
                }

                AturKeaslianRendah(penilaian.Lolos && penilaian.KeaslianRendah === true);

                if (penilaian.Lolos && pindai.Sidik !== null) {
                    sidikSegar.current = { Sidik: pindai.Sidik, Skor: pindai.Skor, Waktu: Date.now() };

                    if (Date.now() - cekTerakhir >= JEDA_CEK_MS) {
                        JalankanCek(pindai.Sidik, pindai.Skor);
                    }
                }

                const cek = kecocokan.current;
                const jawaban: 'belum' | 'cocok' | 'tidak-cocok' | null =
                    mode === 'daftar'
                        ? null
                        : cek !== null && Date.now() - cek.Waktu < MASA_BERLAKU_CEK_MS
                          ? cek.Hasil
                          : 'belum';
                const stabil = penstabil.current.Masukkan(TentukanKeadaan(penilaian, jawaban));
                keadaanRef.current = stabil;
                AturKeadaan(stabil);
                AturAlasan(!penilaian.Lolos ? penilaian.Alasan : null);

                await Tunggu(Math.max(20, JEDA_PINDAI_MS - (Date.now() - mulai)));
            }
        };

        void Jalankan();

        return () => {
            document.body.style.overflow = sebelumnya;
            Hentikan();
        };
        // Pemindaian dimulai sekali per tampilan panel.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const AmbilFoto = () => {
        const kamera = video.current;

        if (!kamera || !BolehAmbilFoto(keadaanRef.current) || sedangJeda.current) {
            return;
        }

        const sumber =
            mode === 'absen'
                ? kecocokan.current !== null &&
                  kecocokan.current.Hasil === 'cocok' &&
                  Date.now() - kecocokan.current.Waktu < MASA_BERLAKU_CEK_MS
                    ? kecocokan.current
                    : null
                : sidikSegar.current !== null && Date.now() - sidikSegar.current.Waktu < MASA_BERLAKU_CEK_MS
                  ? sidikSegar.current
                  : null;

        if (sumber === null) {
            return;
        }

        hasil.current.push({
            Sidik: sumber.Sidik,
            Swafoto: AmbilSwafoto(kamera),
            ...(sumber.Skor === undefined ? {} : { Skor: sumber.Skor }),
        });
        AturTerkumpul(hasil.current.length);

        if (hasil.current.length >= jumlah) {
            Hentikan();
            saatSelesai(hasil.current);

            return;
        }

        // Foto berikutnya: jeda sebentar dan minta wajah diperiksa ulang dari awal.
        sedangJeda.current = true;
        AturJeda(true);
        sidikSegar.current = null;
        kecocokan.current = null;
        penstabil.current.Atur('memeriksa');
        keadaanRef.current = 'memeriksa';
        AturKeadaan('memeriksa');
        setTimeout(() => {
            sedangJeda.current = false;
            AturJeda(false);
        }, JEDA_ANTAR_FOTO_MS);
    };

    const menyiapkan = keadaan === 'menyiapkan';
    const tampilan = AmbilTampilanKeadaan(keadaan, mode);
    const teksPetunjuk =
        keadaan === 'atur-posisi' && alasan !== null
            ? AmbilPetunjukPosisi(alasan)
            : jeda
              ? `Foto ${String(terkumpul)} tersimpan. ${PETUNJUK_POSE[Math.min(terkumpul, PETUNJUK_POSE.length - 1)] ?? ''}`
              : tampilan.teks;
    const kelas = kelasNada[tampilan.nada];
    const boleh = BolehAmbilFoto(keadaan) && !jeda;
    const Ikon =
        tampilan.nada === 'sukses'
            ? CheckCircle2Icon
            : tampilan.nada === 'bahaya'
              ? XCircleIcon
              : tampilan.nada === 'peringatan'
                ? TriangleAlertIcon
                : ScanFaceIcon;

    return (
        <div
            className="fixed inset-0 z-50 flex animate-in flex-col bg-brand-gelap text-permukaan duration-200 fade-in"
            role="dialog"
            aria-modal="true"
            aria-label={judul}
        >
            <header className="mx-auto flex w-full max-w-md items-center gap-3 px-4 pt-4 pb-2">
                <button
                    type="button"
                    aria-label="Batal"
                    onClick={() => {
                        Hentikan();
                        saatBatal();
                    }}
                    className="grid size-11 shrink-0 place-items-center rounded-full text-permukaan hover:bg-brand-gelap-sorot focus-visible:ring-2 focus-visible:ring-aksen focus-visible:outline-none"
                >
                    <XIcon aria-hidden="true" className="size-6" />
                </button>
                <p className="min-w-0 flex-1 truncate text-center text-subjudul font-semibold">{judul}</p>
                <span className="w-11 shrink-0 text-right text-keterangan text-brand-gelap-teks tabular-nums">
                    {jumlah > 1 ? `${String(Math.min(terkumpul + 1, jumlah))} dari ${String(jumlah)}` : ''}
                </span>
            </header>
            {jumlah > 1 ? (
                <div className="mx-auto flex w-full max-w-md gap-1.5 px-4" aria-hidden="true">
                    {Array.from({ length: jumlah }, (_, indeks) => (
                        <span
                            key={indeks}
                            className={`h-1 flex-1 rounded-full ${indeks < terkumpul ? 'bg-sukses' : 'bg-brand-gelap-sorot'}`}
                        />
                    ))}
                </div>
            ) : null}

            <div className="mx-auto flex w-full max-w-md flex-1 flex-col items-center justify-center gap-4 overflow-y-auto px-6 py-4">
                <div
                    className={`relative aspect-[4/5] w-full max-w-72 overflow-hidden rounded-[50%] border-[6px] bg-brand-gelap-sorot transition-colors duration-200 ${kelas.cincin} ${
                        keadaan === 'memeriksa' ? 'motion-safe:animate-pulse' : ''
                    }`}
                    data-keadaan={keadaan}
                >
                    <video
                        ref={video}
                        className="size-full -scale-x-100 object-cover"
                        playsInline
                        muted
                        aria-label="Pratinjau kamera depan"
                    />
                    {!kameraSiap ? (
                        <div className="absolute inset-0 grid place-items-center">
                            <Spinner role={undefined} aria-label={undefined} aria-hidden="true" className="size-8" />
                        </div>
                    ) : null}
                </div>

                {jumlah > 1 ? (
                    <p className="text-center text-isi font-semibold">
                        Foto {Math.min(terkumpul + 1, jumlah)} dari {jumlah}
                        {terkumpul < jumlah && !jeda
                            ? ` | ${PETUNJUK_POSE[Math.min(terkumpul, PETUNJUK_POSE.length - 1)] ?? ''}`
                            : ''}
                    </p>
                ) : null}
            </div>

            <footer className="rounded-t-3xl bg-permukaan text-teks-utama tepi-bawah-aman">
                <div className="mx-auto flex w-full max-w-md flex-col gap-4 px-5 pt-5 pb-5">
                    {menyiapkan ? (
                        <div className="flex w-full flex-col gap-2" role="status">
                            <p className="text-subjudul font-semibold">
                                {kameraSiap ? 'Menyiapkan pemindai wajah…' : 'Membuka kamera…'}
                            </p>
                            <Progress
                                value={kameraSiap ? mesin.Persen : 5}
                                aria-label="Kemajuan menyiapkan pemindai wajah"
                            />
                            <p className="text-keterangan text-teks-sekunder">
                                Pemindai disiapkan sekali, kunjungan berikutnya jauh lebih cepat.
                            </p>
                        </div>
                    ) : (
                        <div className="flex min-h-12 items-center gap-3">
                            <span
                                className={`grid size-12 shrink-0 place-items-center rounded-2xl transition-colors duration-200 ${kelas.petunjuk}`}
                            >
                                {keadaan === 'memeriksa' ? (
                                    <Spinner
                                        role={undefined}
                                        aria-label={undefined}
                                        aria-hidden="true"
                                        className="size-6"
                                    />
                                ) : (
                                    <Ikon aria-hidden="true" className="size-6" />
                                )}
                            </span>
                            <div className="flex min-w-0 flex-col gap-0.5">
                                <p className="text-subjudul font-semibold" role="status" aria-live="polite">
                                    {teksPetunjuk}
                                </p>
                                <p className="text-keterangan text-teks-sekunder">
                                    {boleh
                                        ? (keterangan ?? 'Ketuk untuk mengambil foto')
                                        : 'Tombol aktif saat lingkaran hijau'}
                                </p>
                            </div>
                        </div>
                    )}

                    {mode === 'absen' && keaslianRendah && keadaan === 'cocok' ? (
                        <p className="text-keterangan text-teks-sekunder" role="note">
                            Cahaya kurang terang. Absen tetap tercatat dan akan diperiksa pengelola. Di tempat yang
                            lebih terang biasanya langsung lolos.
                        </p>
                    ) : null}

                    {galatCek ? (
                        <p className="text-keterangan font-semibold text-bahaya" role="alert">
                            Pemeriksaan wajah ke server gagal. Periksa koneksi internet Anda.
                        </p>
                    ) : null}

                    <button
                        type="button"
                        disabled={!boleh}
                        onClick={AmbilFoto}
                        className="flex h-14 items-center justify-center gap-2.5 rounded-2xl bg-aksen text-subjudul font-semibold text-brand-gelap transition-transform duration-150 focus-visible:ring-4 focus-visible:ring-aksen/50 focus-visible:outline-none enabled:active:scale-[0.98] disabled:opacity-40"
                    >
                        <CameraIcon aria-hidden="true" className="size-6" />
                        Ambil foto
                    </button>
                </div>
            </footer>
        </div>
    );
}
