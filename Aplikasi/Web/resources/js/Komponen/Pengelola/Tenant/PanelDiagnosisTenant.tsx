import Tombol from '@/Komponen/Formulir/Tombol';
import Panel from '@/Komponen/Kelola/Panel';
import LabelStatus from '@/Komponen/Umpan/LabelStatus';
import type { DiagnosisTenant, TemuanDiagnosis } from '@/Tipe/TenantPengelola';

type Jenis = 'sukses' | 'peringatan' | 'bahaya' | 'netral';

const jenisTingkat: Record<TemuanDiagnosis['Tingkat'], Jenis> = {
    Bahaya: 'bahaya',
    Perhatian: 'peringatan',
    Info: 'netral',
};

const labelTingkat: Record<TemuanDiagnosis['Tingkat'], string> = {
    Bahaya: 'Perlu tindakan',
    Perhatian: 'Perlu dicek',
    Info: 'Info',
};

const kesimpulan: Record<DiagnosisTenant['Tingkat'], { jenis: Jenis; teks: string }> = {
    Bahaya: { jenis: 'bahaya', teks: 'Ada yang perlu ditangani sekarang' },
    Perhatian: { jenis: 'peringatan', teks: 'Ada yang perlu dicek' },
    Info: { jenis: 'netral', teks: 'Tidak ada masalah mendesak' },
    Aman: { jenis: 'sukses', teks: 'Tidak ada masalah terdeteksi' },
};

const labelTab: Record<TemuanDiagnosis['Tab'], string> = {
    ringkasan: 'Ringkasan',
    tagihan: 'Tagihan',
    tiket: 'Tiket',
    perangkat: 'Perangkat',
};

type Props = {
    diagnosis: DiagnosisTenant;
    /** Tab yang benar-benar ada untuk pengguna ini (tab Tagihan dan Tiket bergantung izin). */
    tabTersedia: string[];
    saatBukaTab: (tab: string) => void;
};

/**
 * D-432 (P-07): jawaban cepat "tenant ini kenapa", paling mendesak di atas. Tiap temuan membawa saran dan jalan
 * pintas ke tab yang relevan. Bagian yang tidak dinilai karena izin disebut terang-terangan, bukan dianggap sehat.
 */
export default function PanelDiagnosisTenant({ diagnosis, tabTersedia, saatBukaTab }: Props) {
    const simpulan = kesimpulan[diagnosis.Tingkat];

    return (
        <Panel
            judul="Tenant ini kenapa?"
            keterangan="Dinilai dari langganan, tagihan, perangkat, kuota, tiket, QRIS, dan skor kesehatan."
            aksi={<LabelStatus jenis={simpulan.jenis} teks={simpulan.teks} />}
        >
            <div className="grid gap-3">
                {diagnosis.Temuan.length === 0 ? (
                    <p className="text-isi text-teks-sekunder">
                        Yang diperiksa: {diagnosis.Diperiksa.join(', ')}. Semuanya dalam batas wajar.
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {diagnosis.Temuan.map((t) => (
                            <li key={t.Kode} className="grid gap-1.5 rounded-panel border border-garis p-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <LabelStatus jenis={jenisTingkat[t.Tingkat]} teks={labelTingkat[t.Tingkat]} />
                                    <span className="text-isi font-semibold text-teks-utama">{t.Judul}</span>
                                </div>
                                <p className="text-isi text-teks-sekunder">{t.Uraian}</p>
                                <p className="text-isi text-teks-utama">Saran: {t.Saran}</p>
                                {tabTersedia.includes(t.Tab) ? (
                                    <div>
                                        <Tombol varian="sekunder" onClick={() => saatBukaTab(t.Tab)}>
                                            Buka tab {labelTab[t.Tab]}
                                        </Tombol>
                                    </div>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
                {diagnosis.TidakDiperiksa.length > 0 ? (
                    <p className="text-keterangan text-teks-sekunder">
                        Tidak diperiksa: {diagnosis.TidakDiperiksa.join(', ')}.
                    </p>
                ) : null}
            </div>
        </Panel>
    );
}
