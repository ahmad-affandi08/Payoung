import { LocateFixedIcon, MapPinIcon } from 'lucide-react';
import { useLayoutEffect, useMemo, useRef, useState } from 'react';

import { FormatJarak, SusunPeta, type TokoTerpilih, type Titik } from '@/Fitur/Absensi/LogikaPeta';
import { AmbilInisial } from '@/Fitur/Absensi/LogikaHariIni';
import type { KeadaanPosisi } from '@/Fitur/Absensi/usePosisi';

/** Bentuk pin bergambar gerai, ujungnya tepat di titik toko. */
function PinToko() {
    return (
        <svg viewBox="0 0 48 62" className="absolute bottom-0 left-1/2 h-12 -translate-x-1/2" aria-hidden="true">
            <ellipse cx="24" cy="59" rx="9" ry="3" className="fill-brand-gelap/30" />
            <path d="M24 58C10 42 3 34 3 23a21 21 0 0 1 42 0c0 11-7 19-21 35Z" className="fill-brand-gelap" />
            <circle cx="24" cy="23" r="15" className="fill-permukaan" />
            <path d="M15 22h18v9H15Z" className="fill-brand" />
            <path d="M26 24h4.5v7H26Z" className="fill-aksen-lembut" />
            <path d="M14.5 15h19l1.5 6a3 3 0 0 1-3 2.5H16a3 3 0 0 1-3-2.5Z" className="fill-aksen" />
        </svg>
    );
}

/**
 * Peta toko di atas kartu shift (D-459): pin toko, lingkaran radius absen, dan posisi karyawan bila lokasi sudah
 * diizinkan. Pusatnya selalu toko. Ubin yang gagal dimuat disembunyikan, sehingga pin, radius, dan jarak tetap terbaca
 * di atas latar polos.
 */
export default function PetaToko({
    pilihan,
    keadaan,
    namaKaryawan,
}: {
    pilihan: TokoTerpilih;
    keadaan: KeadaanPosisi;
    namaKaryawan: string;
}) {
    const wadah = useRef<HTMLDivElement>(null);
    const [ukuran, AturUkuran] = useState({ Lebar: 358, Tinggi: 176 });
    const { Toko, Titik: pusat, JarakMeter, DiToko } = pilihan;
    const posisi: Titik | null = keadaan.posisi;

    useLayoutEffect(() => {
        const elemen = wadah.current;

        if (elemen === null || typeof ResizeObserver === 'undefined') {
            return;
        }

        const pengamat = new ResizeObserver(() => {
            if (elemen.clientWidth > 0) {
                AturUkuran({ Lebar: elemen.clientWidth, Tinggi: elemen.clientHeight });
            }
        });
        pengamat.observe(elemen);

        return () => pengamat.disconnect();
    }, []);

    const peta = useMemo(
        () =>
            SusunPeta(
                { Lintang: pusat.Lintang, Bujur: pusat.Bujur },
                Toko.RadiusMeter,
                posisi,
                ukuran.Lebar,
                ukuran.Tinggi,
            ),
        [pusat.Lintang, pusat.Bujur, Toko.RadiusMeter, posisi, ukuran],
    );

    return (
        <div ref={wadah} className="relative isolate h-44 overflow-hidden bg-ubin">
            <div
                role="img"
                aria-label={`Peta ${Toko.Nama}${JarakMeter === null ? '' : `, Anda ${FormatJarak(JarakMeter)} dari toko`}`}
                className="absolute inset-0"
            >
                {peta.Ubin.map((u) => (
                    <img
                        key={u.Kunci}
                        src={u.Alamat}
                        alt=""
                        decoding="async"
                        draggable={false}
                        onError={(kejadian) => {
                            kejadian.currentTarget.style.visibility = 'hidden';
                        }}
                        className="absolute max-w-none opacity-90 saturate-50 select-none"
                        style={{
                            left: u.Kiri,
                            top: u.Atas,
                            width: peta.UkuranUbin + 0.5,
                            height: peta.UkuranUbin + 0.5,
                        }}
                    />
                ))}
                <span
                    className="absolute top-1/2 left-1/2 -translate-1/2 rounded-full border-2 border-dashed border-brand bg-brand/15"
                    style={{ width: peta.RadiusPiksel * 2, height: peta.RadiusPiksel * 2 }}
                />
                <span className="absolute top-1/2 left-1/2 size-0">
                    <PinToko />
                </span>
                {peta.Karyawan ? (
                    <span
                        className="absolute top-1/2 left-1/2 grid size-8 place-items-center rounded-full border-2 border-permukaan bg-aksen text-keterangan font-semibold text-brand-gelap shadow-md transition-transform duration-500 motion-reduce:transition-none"
                        style={{
                            transform: `translate(calc(-50% + ${String(peta.Karyawan.X)}px), calc(-50% + ${String(peta.Karyawan.Y)}px))`,
                        }}
                    >
                        {AmbilInisial(namaKaryawan)}
                    </span>
                ) : null}
            </div>

            <span className="absolute top-3 left-3 inline-flex max-w-[60%] items-center gap-1.5 rounded-full bg-permukaan px-3 py-1.5 text-keterangan font-semibold text-teks-utama shadow-md">
                <MapPinIcon aria-hidden="true" className="size-3.5 shrink-0 text-brand" />
                <span className="truncate">{Toko.Nama}</span>
            </span>
            {JarakMeter !== null ? (
                <span
                    role="status"
                    className={`absolute top-3 right-3 rounded-full px-3 py-1.5 text-keterangan font-semibold tabular-nums shadow-md ${
                        DiToko ? 'bg-sukses-lembut text-sukses' : 'bg-peringatan-lembut text-peringatan'
                    }`}
                >
                    {DiToko ? `Di toko, ${FormatJarak(JarakMeter)}` : `${FormatJarak(JarakMeter)} dari toko`}
                </span>
            ) : keadaan.bisaMinta ? (
                <button
                    type="button"
                    onClick={keadaan.Minta}
                    className="absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-permukaan px-3 py-1.5 text-keterangan font-semibold text-brand shadow-md before:absolute before:-inset-2 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                >
                    <LocateFixedIcon aria-hidden="true" className="size-3.5" />
                    Posisi saya
                </button>
            ) : null}
            <a
                href="https://www.openstreetmap.org/copyright"
                target="_blank"
                rel="noreferrer"
                className="absolute right-0 bottom-0 bg-permukaan/80 px-1.5 text-keterangan text-teks-sekunder"
            >
                © OpenStreetMap
            </a>
        </div>
    );
}
