import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import BidangPilihan from '@/Komponen/Formulir/BidangPilihan';
import BilahAksiForm from '@/Komponen/Formulir/BilahAksiForm';
import KotakCentang from '@/Komponen/Formulir/KotakCentang';
import Tombol from '@/Komponen/Formulir/Tombol';
import Panel from '@/Komponen/Kelola/Panel';
import { KalimatTarif, LabelProgramBpjs } from '@/Fitur/Karyawan/LabelBpjs';
import { FormatRupiah } from '@/Pustaka/Format';
import TataLetakAplikasi from '@/TataLetak/TataLetakAplikasi';
import type { AturanGaji, PropsAturanGaji, TingkatRisikoJkk } from '@/Tipe/Karyawan';

const alamat = '/kelola/karyawan/aturan-gaji';

/** Satu baris tarif berlaku: "BPJS Kesehatan: Usaha 4% + karyawan 1%, upah maks Rp 12.000.000". */
function BarisTarif({ program, kalimat }: { program: string; kalimat: string | null }) {
    return (
        <div className="flex flex-col gap-0.5 sm:flex-row sm:gap-2">
            <dt className="text-label font-semibold text-teks-utama sm:w-40">{program}</dt>
            <dd className="text-isi text-teks-sekunder">{kalimat ?? 'Tarif belum tersedia'}</dd>
        </div>
    );
}

/**
 * Aturan gaji usaha (D-380): iuran BPJS di rekap gaji bulanan. Bawaan mati, jadi usaha yang tidak memakai BPJS tidak
 * melihat perubahan apa pun. Tarif yang berlaku ditampilkan apa adanya dari data resmi (bukan diisi pemilik).
 */
export default function HalamanAturanGaji({ Aturan, OpsiRisiko, Tarif }: PropsAturanGaji) {
    const formulir = useForm<AturanGaji>({ ...Aturan });
    const tarif = Tarif.find((t) => t.Risiko === formulir.data.TingkatRisikoJkk)?.Tarif ?? {};
    const Kalimat = (program: keyof typeof tarif) => {
        const t = tarif[program];

        return t ? KalimatTarif(t, FormatRupiah) : null;
    };

    const Kirim = (peristiwa: FormEvent) => {
        peristiwa.preventDefault();
        formulir.put(alamat, { preserveScroll: true });
    };

    return (
        <TataLetakAplikasi judul="Aturan gaji">
            <p className="max-w-3xl text-isi text-teks-sekunder">
                Nyalakan iuran BPJS bila karyawan Anda terdaftar. Iuran dihitung otomatis di rekap gaji bulanan
                berikutnya.
            </p>
            <form onSubmit={Kirim} className="flex flex-col gap-4" aria-label="Aturan gaji" noValidate>
                <Panel
                    judul="BPJS Kesehatan"
                    keterangan="Bagian karyawan memotong gaji, bagian usaha dicatat sebagai beban."
                >
                    <div className="flex flex-col gap-3">
                        <KotakCentang
                            label="Hitung iuran BPJS Kesehatan"
                            nilai={formulir.data.BpjsKesehatanAktif}
                            saatBerubah={(nilai) => formulir.setData('BpjsKesehatanAktif', nilai)}
                        />
                        <dl>
                            <BarisTarif program={LabelProgramBpjs.Kesehatan} kalimat={Kalimat('Kesehatan')} />
                        </dl>
                    </div>
                </Panel>

                <Panel
                    judul="BPJS Ketenagakerjaan"
                    keterangan="JKK dan JKM selalu ikut. JHT dan JP dipilih sesuai pendaftaran usaha Anda."
                >
                    <div className="flex flex-col gap-4">
                        <KotakCentang
                            label="Hitung iuran BPJS Ketenagakerjaan"
                            nilai={formulir.data.BpjsKetenagakerjaanAktif}
                            saatBerubah={(nilai) => formulir.setData('BpjsKetenagakerjaanAktif', nilai)}
                        />
                        {formulir.data.BpjsKetenagakerjaanAktif ? (
                            <div className="grid gap-4 lg:grid-cols-2">
                                <BidangPilihan
                                    label="Tingkat risiko kerja (JKK)"
                                    nilai={formulir.data.TingkatRisikoJkk}
                                    opsi={OpsiRisiko}
                                    saatBerubah={(nilai) =>
                                        formulir.setData(
                                            'TingkatRisikoJkk',
                                            (OpsiRisiko.find((o) => o.Nilai === nilai)?.Nilai ??
                                                'SangatRendah') as TingkatRisikoJkk,
                                        )
                                    }
                                    galat={formulir.errors.TingkatRisikoJkk}
                                    required
                                />
                                <div className="flex flex-col gap-2">
                                    <KotakCentang
                                        label="Ikut Jaminan Hari Tua (JHT)"
                                        nilai={formulir.data.IkutJht}
                                        saatBerubah={(nilai) => formulir.setData('IkutJht', nilai)}
                                    />
                                    <KotakCentang
                                        label="Ikut Jaminan Pensiun (JP)"
                                        nilai={formulir.data.IkutJp}
                                        saatBerubah={(nilai) => formulir.setData('IkutJp', nilai)}
                                    />
                                </div>
                            </div>
                        ) : null}
                        <dl className="flex flex-col gap-2">
                            <BarisTarif program={LabelProgramBpjs.Jkk} kalimat={Kalimat('Jkk')} />
                            <BarisTarif program={LabelProgramBpjs.Jkm} kalimat={Kalimat('Jkm')} />
                            <BarisTarif program={LabelProgramBpjs.Jht} kalimat={Kalimat('Jht')} />
                            <BarisTarif program={LabelProgramBpjs.Jp} kalimat={Kalimat('Jp')} />
                        </dl>
                    </div>
                </Panel>

                <Panel judul="Cara iuran dihitung">
                    <ul className="flex list-disc flex-col gap-1 pl-5 text-isi text-teks-sekunder">
                        <li>
                            Dasar iuran = gaji pokok sebulan ditambah tunjangan tetap, dibatasi upah maksimal program.
                        </li>
                        <li>Hanya rekap gaji bulanan. Karyawan bisa dikecualikan satu per satu di data karyawan.</li>
                        <li>Bila gaji tidak cukup untuk bagian karyawan, kekurangannya ditanggung usaha.</li>
                        <li>Iuran tercatat sebagai Utang iuran BPJS sampai disetor lewat Kas & bank.</li>
                    </ul>
                </Panel>

                <BilahAksiForm>
                    <Tombol type="submit" memproses={formulir.processing}>
                        Simpan aturan gaji
                    </Tombol>
                </BilahAksiForm>
            </form>
        </TataLetakAplikasi>
    );
}
