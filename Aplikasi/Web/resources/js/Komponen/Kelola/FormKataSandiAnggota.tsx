import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import BidangTeks from '@/Komponen/Formulir/BidangTeks';
import Tombol from '@/Komponen/Formulir/Tombol';

type PropsFormKataSandiAnggota = { alamat: string; saatSelesai: () => void };

/** Kata sandi sementara untuk anggota yang lupa kata sandinya (D-351), dikirim ke `PUT /kelola/pengguna/{uuid}/kata-sandi`. */
export default function FormKataSandiAnggota({ alamat, saatSelesai }: PropsFormKataSandiAnggota) {
    const formulir = useForm({ KataSandi: '' });

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.put(alamat, { preserveScroll: true, onSuccess: saatSelesai, onFinish: () => formulir.reset() });
    };

    return (
        <form onSubmit={Kirim} className="flex flex-col gap-4" noValidate>
            <BidangTeks
                label="Kata sandi sementara"
                jenis="password"
                autoComplete="new-password"
                keterangan="Minimal 8 karakter, berisi huruf dan angka."
                nilai={formulir.data.KataSandi}
                saatBerubah={(nilai) => formulir.setData('KataSandi', nilai)}
                galat={formulir.errors.KataSandi}
                required
            />
            <div className="flex gap-2">
                <Tombol type="submit" memproses={formulir.processing}>
                    Simpan kata sandi sementara
                </Tombol>
                <Tombol varian="sekunder" onClick={saatSelesai}>
                    Batal
                </Tombol>
            </div>
        </form>
    );
}
