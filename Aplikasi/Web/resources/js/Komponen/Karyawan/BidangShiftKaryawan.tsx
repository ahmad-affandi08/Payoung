import { useQuery } from '@tanstack/react-query';

import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import { KunciKueri } from '@/Pustaka/KunciKueri';
import type { ShiftKaryawan } from '@/Tipe/Karyawan';

async function AmbilShift(uuidKaryawan: string, tanggal: string, sinyal: AbortSignal): Promise<ShiftKaryawan[]> {
    const kueri = new URLSearchParams({ karyawan: uuidKaryawan, tanggal });
    const respons = await fetch(`/kelola/karyawan/absensi/shift?${kueri.toString()}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal: sinyal,
    });

    if (!respons.ok) {
        throw new Error(`Shift gagal dimuat (${String(respons.status)})`);
    }

    return ((await respons.json()) as { Shift: ShiftKaryawan[] }).Shift;
}

/**
 * D-458: shift karyawan pada tanggal yang dipilih di formulir absensi, hanya bisa dibaca. Tidak tampil bila karyawan tidak
 * punya shift terbit di tanggal itu. Jam absen tidak diisi dari sini karena yang dicatat jam datang sebenarnya.
 */
export default function BidangShiftKaryawan({
    uuidKaryawan,
    tanggal,
    namaOutlet,
}: {
    uuidKaryawan: string;
    tanggal: string;
    /** Outlet absensi: shift di outlet lain disebut nama outletnya. */
    namaOutlet: string | null;
}) {
    const kueri = useQuery({
        queryKey: KunciKueri.Karyawan.Shift(uuidKaryawan, tanggal),
        queryFn: ({ signal }) => AmbilShift(uuidKaryawan, tanggal, signal),
        enabled: uuidKaryawan !== '' && tanggal !== '',
    });

    if (kueri.isError) {
        return (
            <p role="status" className="self-center text-keterangan text-teks-sekunder">
                Shift gagal dimuat. Absensi tetap bisa disimpan.
            </p>
        );
    }

    const shift = kueri.data ?? [];

    if (shift.length === 0) {
        return null;
    }

    // Satu kotak per shift, bukan digabung: dua shift tidak muat dibaca dalam satu isian.
    return (
        <div className="flex flex-col gap-4">
            {shift.map((s, indeks) => (
                <BidangTeks
                    key={s.Jam}
                    label={shift.length === 1 ? 'Shift' : `Shift ${String(indeks + 1)}`}
                    nilai={s.Nama === null ? s.Jam : `${s.Nama} | ${s.Jam}`}
                    saatBerubah={() => undefined}
                    keterangan={
                        namaOutlet !== null && s.NamaOutlet !== null && s.NamaOutlet !== namaOutlet
                            ? `Jadwal kerja di ${s.NamaOutlet}, tidak bisa diubah.`
                            : 'Dari jadwal kerja, tidak bisa diubah.'
                    }
                    disabled
                />
            ))}
        </div>
    );
}
