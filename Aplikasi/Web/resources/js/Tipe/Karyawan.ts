import type { HasilTabel } from '@/Komponen/TabelData/Tipe';

/** Kontrak props halaman karyawan F-18 bagian 1 (karyawan, jadwal kerja, absensi). Uang string desimal; jam `HH:mm`. */

export type StatusKaryawan = 'Aktif' | 'Nonaktif';
export type SiklusGaji = 'Bulanan' | 'Mingguan';
export type DasarGaji = 'Tetap' | 'PerHariMasuk';
/** D-358: tarif lembur & potongan kehadiran dalam rupiah atau persen dari upah. */
export type SatuanTarif = 'Nominal' | 'Persen';
export type OpsiUuidNama = { Uuid: string; Nama: string };
/** D-458: shift terbit karyawan pada satu tanggal. `Nama` kosong = jamnya diketik sendiri di jadwal kerja. */
export type ShiftKaryawan = { Nama: string | null; Jam: string; NamaOutlet: string | null };

export type BarisKaryawan = {
    Uuid: string;
    Nama: string;
    Jabatan: string | null;
    LevelStaf: string | null;
    /** D-219: siklus bayar gaji dan cara gaji pokok dihitung (tetap per siklus atau upah per hari masuk). */
    SiklusGaji: SiklusGaji;
    DasarGaji: DasarGaji;
    /** Hanya untuk pelihat ber-izin `karyawan.kelola`. Gaji per siklus, atau upah per hari bila `DasarGaji` PerHariMasuk. */
    GajiPokok: string | null;
    /** D-44: tarif lembur per jam, potongan per menit terlambat, potongan per hari tidak masuk (hanya `karyawan.kelola`). */
    TarifLemburPerJam: string | null;
    PotonganTerlambatPerMenit: string | null;
    PotonganTidakMasukPerHari: string | null;
    SatuanTarifLembur: SatuanTarif;
    SatuanPotonganTerlambat: SatuanTarif;
    SatuanPotonganTidakMasuk: SatuanTarif;
    UuidPengguna: string | null;
    NamaPengguna: string | null;
    UuidOutlet: string | null;
    NamaOutlet: string | null;
    Status: StatusKaryawan;
    LabelStatus: string;
    /** D-180: ikut absensi (absen lewat login di halaman Absen). */
    IkutAbsensi: boolean;
    /** D-369: hari libur tetap mingguan (1 = Senin … 7 = Minggu). */
    HariLibur: number[];
    /** D-376: tanggal mulai/berhenti kerja `TTTT-BB-HH` (dasar prorata gaji). */
    TanggalMulaiKerja: string | null;
    TanggalBerhentiKerja: string | null;
    /** D-376: tunjangan tetap. Null = pelihat tanpa izin gaji (formulir tidak mengirimnya). */
    Tunjangan: TunjanganKaryawan[] | null;
    /** D-380: ikut iuran BPJS (berlaku hanya bila saklar usaha di Aturan gaji menyala). */
    IkutBpjsKesehatan: boolean;
    IkutBpjsKetenagakerjaan: boolean;
    /** F-18 bagian 4 (D-37): status wajah terdaftar terakhir. */
    StatusWajah: StatusWajahKaryawan | null;
};

export type StatusWajahKaryawan = 'Menunggu' | 'Disetujui' | 'Ditolak';

/** Isi panel wajah karyawan (`GET /kelola/karyawan/{uuid}/absen-hp`). */
export type AbsenHpKaryawan = {
    /** D-198: tautan absen pribadi yang bisa dibagikan; null bila belum dibuat atau sudah dicabut. */
    Tautan: string | null;
    TautanDibuatPada: string | null;
    Wajah: {
        Status: StatusWajahKaryawan;
        Label: string;
        JumlahFoto: number;
        AlasanTolak: string | null;
        DibuatPada: string | null;
        DitinjauPada: string | null;
    } | null;
};

/** Satu shift dalam sel jadwal (D-251). `OutletLain`: shift ada di outlet lain dan tidak bisa diubah dari outlet ini. */
export type SelJadwal = {
    Uuid: string;
    JamMulai: string;
    JamSelesai: string;
    OutletLain: boolean;
    UuidShift: string | null;
    /** D-361: belum diterbitkan, karyawan belum melihatnya. */
    Draf: boolean;
    /** D-361: jawaban karyawan atas shift terbit. */
    Konfirmasi: KonfirmasiJadwal | null;
    AlasanTolak: string | null;
};

export type KonfirmasiJadwal = 'Diterima' | 'Ditolak';

/** D-361: waktu rutin mingguan saat karyawan tidak bisa kerja. Jam kosong = seharian. */
export type TidakBisaKerja = {
    HariKe: number;
    JamMulai: string | null;
    JamSelesai: string | null;
    Catatan: string | null;
};

export type JenisCuti = 'Cuti' | 'Sakit' | 'Izin';

export type BarisJadwal = {
    Uuid: string;
    Nama: string;
    Jabatan: string | null;
    Aktif: boolean;
    /** Tanggal `TTTT-BB-HH` → daftar shift hari itu (kosong = libur). */
    Jadwal: Record<string, SelJadwal[]>;
    /** Hari cuti/izin yang berlaku minggu ini, kunci = tanggal `TTTT-BB-HH`. */
    Cuti: Record<string, { Jenis: JenisCuti; Berbayar: boolean }>;
    TidakBisa: TidakBisaKerja[];
    /** D-369: hari libur tetap mingguan (1 = Senin … 7 = Minggu), diatur pengelola. */
    HariLibur: number[];
};

/** D-361: shift kosong di outlet yang bisa diambil karyawan. */
export type ShiftKosong = {
    Uuid: string;
    Tanggal: string;
    JamMulai: string;
    JamSelesai: string;
    Catatan: string | null;
    Status: 'Terbuka' | 'Diajukan' | 'Terisi';
    Label: string;
    Pengaju: string | null;
};

/** D-361: perkiraan penjualan per hari (1 = Senin) dan saran staf per jam dari penjualan 4 minggu terakhir. */
export type PenjualanJadwal = {
    SaranPerJam: { HariKe: number; Jam: number; RataTransaksi: string; Saran: number }[];
    TransaksiPerStafPerJam: number | null;
};

/** Shift bernama milik usaha (Pagi, Siang, Malam). */
export type ShiftKerja = {
    Uuid: string;
    Nama: string;
    JamMulai: string;
    JamSelesai: string;
    Aktif: boolean;
    Urutan: number;
};

export type KebutuhanStaf = { HariKe: number; JamMulai: string; JamSelesai: string; Minimal: number };

export type KekuranganStaf = {
    Tanggal: string;
    JamMulai: string;
    JamSelesai: string;
    Minimal: number;
    Terjadwal: number;
    Kurang: number;
};

/** Permintaan tukar shift yang sudah disetujui rekan dan menunggu keputusan pengelola. */
export type TukarShiftMenunggu = {
    Uuid: string;
    Pemohon: string;
    Rekan: string;
    Tanggal: string;
    JamMulai: string;
    JamSelesai: string;
    TukarDengan: string | null;
    Alasan: string;
};

export type DataJadwalMingguan = {
    Hari: string[];
    Baris: BarisJadwal[];
    ShiftKerja: ShiftKerja[];
    Kebutuhan: KebutuhanStaf[];
    Kekurangan: KekuranganStaf[];
    TukarShift: TukarShiftMenunggu[];
    ShiftTerbuka: ShiftKosong[];
    JumlahDraf: number;
    Aturan: {
        BatasJamMingguan: number | null;
        JedaIstirahatMinimalJam: number | null;
        JadwalPerluTerbit: boolean;
        /** D-369: libur paling sedikit seminggu (null = tidak dipakai). */
        LiburMinimalPerMinggu: number | null;
    };
};

export type PropsJadwalKerja = {
    OpsiOutlet: OpsiUuidNama[];
    UuidOutlet: string | null;
    Senin: string;
    /** Tanggal hari ini menurut outlet (`TTTT-BB-HH`): hari sebelumnya tidak bisa diberi shift kosong. */
    HariIni: string;
    /** Kosong bila belum ada outlet. */
    Jadwal: DataJadwalMingguan | null;
    Penjualan: PenjualanJadwal | null;
    Izin: { Kelola: boolean; KelolaShift: boolean; Penjualan: boolean };
};

export type StatusKehadiran = 'TepatWaktu' | 'Terlambat' | 'PulangCepat' | 'Lembur' | 'TanpaJadwal' | 'BelumKeluar';

export type BarisAbsensi = {
    Uuid: string;
    TanggalBisnis: string;
    UuidKaryawan: string | null;
    NamaKaryawan: string | null;
    NamaOutlet: string | null;
    /** Tanggal kalender masuk (waktu outlet). Beda dari `TanggalBisnis` bila masuk sebelum jam tutup buku outlet. */
    TanggalMasuk: string;
    JamMasuk: string;
    JamKeluar: string | null;
    KeluarBeda: boolean;
    DurasiMenit: number | null;
    Jadwal: string | null;
    TerlambatMenit: number;
    PulangCepatMenit: number;
    LemburMenit: number;
    /** D-44: absen POS (offline) yang masuk saat aturan wajib-jadwal aktif tetapi tidak sesuai jadwal. */
    DiluarJadwal: boolean;
    /** D-180: lokasi janggal (di luar radius, GPS lemah, titik outlet belum diatur); absen tetap tercatat. */
    PerluDicek: boolean;
    /** D-250: jam keluar diisi sistem sesuai jam selesai jadwal (karyawan lupa absen keluar). */
    KeluarOtomatis: boolean;
    CatatanPeriksa: string | null;
    Status: StatusKehadiran;
    LabelStatus: string;
    AdaSwafotoMasuk: boolean;
    AdaSwafotoKeluar: boolean;
    /** v3.34: `Pos` (absen dari kasir) atau `Manual` (dicatat pengelola); v4.21 `Web` = HP pribadi (D-37). */
    Sumber: 'Pos' | 'Manual' | 'Web';
    Dikoreksi: boolean;
    AlasanKoreksi: string | null;
    /** Absen dari HP: jarak ke outlet (meter) & kemiripan wajah (0–1, teks desimal). */
    JarakMasukMeter: number | null;
    JarakKeluarMeter: number | null;
    KemiripanWajahMasuk: string | null;
    KemiripanWajahKeluar: string | null;
};

/** D-180: karyawan yang gagal absen meminta manajer mencatat jamnya ("Minta koreksi ke manajer"). */
export type PermintaanKoreksiAbsensi = {
    Uuid: string;
    UuidKaryawan: string | null;
    NamaKaryawan: string;
    UuidOutlet: string | null;
    NamaOutlet: string | null;
    Jenis: 'Masuk' | 'Keluar';
    Alasan: string;
    DiajukanPada: string;
};

export type PropsAbsensi = {
    Absensi: HasilTabel<BarisAbsensi>;
    /** Permintaan koreksi yang menunggu (hanya untuk `karyawan.kelola`). */
    PermintaanKoreksi?: PermintaanKoreksiAbsensi[];
    OpsiKaryawan: OpsiUuidNama[];
    OpsiOutlet: OpsiUuidNama[];
    /** v3.34: `karyawan.kelola` boleh menambah absensi terlewat & mengoreksi jam. */
    BolehKoreksi: boolean;
};

/* F-18 bagian 2: komisi. */
export type CakupanKomisi = 'Semua' | 'Kategori' | 'Produk';
export type JenisKomisi = 'Persen' | 'Tetap';

export type BarisAturanKomisi = {
    Uuid: string;
    Nama: string;
    Cakupan: CakupanKomisi;
    LabelCakupan: string;
    UuidProduk: string | null;
    UuidKategori: string | null;
    NamaSasaran: string;
    LevelStaf: string | null;
    Jenis: JenisKomisi;
    Nilai: string;
    Status: 'Aktif' | 'Diarsipkan';
};

export type PropsAturanKomisi = {
    Aturan: BarisAturanKomisi[];
    OpsiKategori: OpsiUuidNama[];
    Izin: { Kelola: boolean };
};

/** Halaman penuh "Tambah aturan komisi" (`/kelola/karyawan/komisi/buat`). */
export type PropsBuatAturanKomisi = Pick<PropsAturanKomisi, 'OpsiKategori'>;

export type BarisLaporanKomisi = {
    Uuid: string;
    Nama: string;
    Jabatan: string | null;
    JumlahBaris: number;
    TotalDasar: string;
    Kotor: string;
    Dibatalkan: string;
    Bersih: string;
};

export type PropsLaporanKomisi = {
    Komisi: HasilTabel<BarisLaporanKomisi, { Bersih: string }> & { Ringkasan: { Bersih: string } };
    OpsiOutlet: OpsiUuidNama[];
};

/** F-18 bagian 3: kasbon karyawan. */
export type StatusKasbon = 'Aktif' | 'Lunas' | 'Dibatalkan';

export type BarisKasbon = {
    Uuid: string;
    Karyawan: string;
    UuidKaryawan: string | null;
    Tanggal: string;
    Jumlah: string;
    Sisa: string;
    Status: StatusKasbon;
    LabelStatus: string;
    Keterangan: string | null;
    AkunKasBank: string;
    AlasanBatal: string | null;
};

export type PropsKasbon = {
    Kasbon: HasilTabel<BarisKasbon>;
    TotalSisa: string;
    OpsiKaryawan: OpsiUuidNama[];
    OpsiAkunKasBank: OpsiUuidNama[];
    Izin: { Kelola: boolean };
};

/** F-18 EMP-03: cuti/izin/sakit karyawan. */
export type StatusCuti = 'Aktif' | 'Dibatalkan';

export type BarisCuti = {
    Uuid: string;
    Karyawan: string;
    UuidKaryawan: string | null;
    Jenis: JenisCuti;
    TanggalMulai: string;
    TanggalSelesai: string;
    Berbayar: boolean;
    Alasan: string | null;
    Status: StatusCuti;
    LabelStatus: string;
    AlasanBatal: string | null;
};

export type PropsCuti = {
    Cuti: HasilTabel<BarisCuti>;
    OpsiKaryawan: OpsiUuidNama[];
    Izin: { Kelola: boolean };
};

/** D-376: tunjangan tetap per siklus gaji (ikut prorata) atau per hari masuk. */
export type DasarTunjangan = 'Tetap' | 'PerHariMasuk';

export type TunjanganKaryawan = { Nama: string; Dasar: DasarTunjangan; Jumlah: string };

/** D-376: salinan tunjangan di baris rekap. `Hari` = hari masuk (per hari) atau hari prorata (null = penuh). */
export type RincianTunjanganGaji = {
    Nama: string;
    Dasar: DasarTunjangan;
    Nilai: string;
    Hari: number | null;
    Jumlah: string;
};

/** D-380: iuran BPJS satu program di baris rekap. `DitanggungUsaha` = bagian pekerja yang tidak tertutup gaji. */
export type ProgramBpjs = 'Kesehatan' | 'Jht' | 'Jp' | 'Jkk' | 'Jkm' | 'DitanggungUsaha';

export type RincianBpjsGaji = {
    Program: ProgramBpjs;
    DasarUpah: string;
    PersenPekerja: string;
    PersenPemberiKerja: string;
    Pekerja: string;
    PemberiKerja: string;
};

/** D-380: aturan gaji usaha (iuran BPJS opsional). */
export type TingkatRisikoJkk = 'SangatRendah' | 'Rendah' | 'Sedang' | 'Tinggi' | 'SangatTinggi';

export type AturanGaji = {
    BpjsKesehatanAktif: boolean;
    BpjsKetenagakerjaanAktif: boolean;
    IkutJht: boolean;
    IkutJp: boolean;
    TingkatRisikoJkk: TingkatRisikoJkk;
};

export type TarifBpjsProgram = { PersenPemberiKerja: string; PersenPekerja: string; BatasUpah: string | null };

export type PropsAturanGaji = {
    Aturan: AturanGaji;
    OpsiRisiko: { Nilai: TingkatRisikoJkk; Label: string }[];
    /** Tarif yang berlaku hari ini per tingkat risiko JKK (program lain sama di semua tingkat). */
    Tarif: {
        Risiko: TingkatRisikoJkk;
        Tarif: Partial<Record<Exclude<ProgramBpjs, 'DitanggungUsaha'>, TarifBpjsProgram>>;
    }[];
};

/** F-18 bagian 3: rekap gaji bulanan atau mingguan (D-219). Uang = string desimal. D-376: disetujui sebelum dibayar. */
export type StatusRekapGaji = 'Draf' | 'Disetujui' | 'Dibayar';

export type BarisRekapGaji = {
    Uuid: string;
    Periode: string;
    LabelPeriode: string;
    Siklus: SiklusGaji;
    LabelSiklus: string;
    TanggalMulai: string;
    TanggalSelesai: string;
    /** Jumlah hari dalam rentang rekap (batas hari masuk upah harian). */
    JumlahHari: number;
    /** D-454: "Semua karyawan" atau nama karyawan pilihan. Hanya di daftar rekap. */
    LabelKaryawan?: string;
    Status: StatusRekapGaji;
    LabelStatus: string;
    TotalKotor: string;
    TotalPotongan: string;
    TotalBersih: string;
    TanggalBayar: string | null;
};

export type PropsDaftarRekapGaji = {
    Rekap: HasilTabel<BarisRekapGaji>;
    /** Usulan periode bulanan: sehari setelah rekap bulanan terakhir (tanpa rekap, bulan berjalan). */
    UsulanBulanan: { Dari: string; Sampai: string };
    OpsiStatus: { Nilai: StatusRekapGaji; Label: string }[];
    OpsiSiklus: { Nilai: SiklusGaji; Label: string }[];
    /** D-454: karyawan aktif dan yang berhenti setahun terakhir, disaring menurut siklus dan tanggal di formulir. */
    OpsiKaryawan: { Uuid: string; Nama: string; Siklus: SiklusGaji; TanggalBerhenti: string | null }[];
    /** Usulan rekap mingguan berikutnya: sehari setelah rekap mingguan terakhir (tanpa rekap, Senin pekan ini). */
    UsulanMingguan: {
        Usulan: string;
        UsulanSelesai: string;
        LabelUsulan: string;
        JumlahKaryawan: number;
        SudahLewat: boolean;
    };
};

export type BarisGajiKaryawan = {
    UuidKaryawan: string;
    Nama: string;
    Jabatan: string | null;
    /** D-450: periode di slip, mengikuti masa kerja bila mulai/berhenti di tengah rekap. */
    LabelPeriode: string;
    GajiPokok: string;
    /** D-219: hanya karyawan berupah per hari masuk (GajiPokok = UpahHarian × HariMasuk). */
    UpahHarian: string | null;
    /** Hari hadir menurut absensi (D-440). Untuk upah harian juga dasar GajiPokok. */
    HariMasuk: number | null;
    /** D-376: hari kalender bekerja bila gaji pokok diprorata (null = penuh). */
    HariProrata: number | null;
    Tunjangan: string;
    RincianTunjangan: RincianTunjanganGaji[];
    /** D-380: iuran BPJS bagian pekerja (dipotong) dan bagian usaha (beban). */
    BpjsPekerja: string;
    BpjsPemberiKerja: string;
    RincianBpjs: RincianBpjsGaji[];
    Komisi: string;
    Tambahan: string;
    /** D-44: lembur & potongan kehadiran dari absensi vs jadwal; bisa disesuaikan selama draf. */
    LemburMenit: number;
    Lembur: string;
    TerlambatMenit: number;
    PotonganTerlambat: string;
    HariTidakMasuk: number;
    PotonganTidakMasuk: string;
    Kotor: string;
    PotonganKasbon: string;
    PotonganLain: string;
    Bersih: string;
    Catatan: string | null;
    /** Sisa kasbon aktif saat ini: batas potongan kasbon selama draf. */
    SisaKasbon: string;
};

export type OpsiAkunGaji = { Uuid: string; Kode: string; Nama: string };

export type PropsDetailRekapGaji = {
    Rekap: BarisRekapGaji & {
        AkunKasBank: string | null;
        AkunBeban: string | null;
        Jurnal: { Uuid: string; Nomor: string } | null;
        DisetujuiOleh: string | null;
        DisetujuiPada: string | null;
    };
    Baris: BarisGajiKaryawan[];
    OpsiAkunKasBank: OpsiAkunGaji[];
    OpsiAkunBeban: OpsiAkunGaji[];
    /** D-376: boleh menyetujui / mengembalikan ke draf (`karyawan.gaji.setujui`). */
    Izin: { Setujui: boolean };
};

/** F-18 bagian 3: target penjualan bulanan per outlet/karyawan + progres. */
export type CakupanTargetPenjualan = 'Outlet' | 'Karyawan';

export type BarisTargetPenjualan = {
    Uuid: string;
    Cakupan: CakupanTargetPenjualan;
    LabelCakupan: string;
    UuidSasaran: string;
    NamaSasaran: string;
    Nilai: string;
    Realisasi: string;
    /** Persen realisasi ÷ target, 1 desimal ("82.5"); bisa > 100. */
    Persen: string;
    Sisa: string;
    /** Hanya bulan berjalan: realisasi ÷ hari berlalu × jumlah hari. */
    Proyeksi: string | null;
};

export type PropsTargetPenjualan = {
    Periode: string;
    Berjalan: boolean;
    OpsiPeriode: { Nilai: string; Label: string }[];
    Target: BarisTargetPenjualan[];
    OpsiOutlet: OpsiUuidNama[];
    OpsiKaryawan: OpsiUuidNama[];
    Izin: { Kelola: boolean };
};

/** v3.35: slip gaji per karyawan (halaman cetak). D-376: dari halaman Absen hanya ringkasan rekap + jalan kembali. */
export type PropsSlipGaji = {
    Rekap: Pick<BarisRekapGaji, 'Uuid' | 'Periode' | 'LabelPeriode' | 'Status' | 'TanggalBayar'>;
    Baris: BarisGajiKaryawan[];
    Usaha: { Nama: string | null; Npwp: string | null };
    /** D-460: alamat dan logo outlet tiap karyawan, per `UuidKaryawan`. */
    Kop: Record<string, { Alamat: string | null; Logo: string | null }>;
    /** D-450: alamat relatif untuk mengunduh slip ini sebagai PDF. */
    UnduhPdf: string;
    AlamatKembali?: string;
    /** D-379: teks tautan kembali (bawaan "Kembali ke halaman Absen"). */
    LabelKembali?: string;
};

/** D-376: slip gaji milik sendiri di halaman Absen (rekap yang sudah dibayar). */
export type SlipGajiSaya = { UuidRekap: string; LabelPeriode: string; TanggalBayar: string | null; Bersih: string };

/* F-18 bagian 4 (D-37, K37): kalibrasi ambang kemiripan wajah absensi web. */
export type KalibrasiWajah = {
    Ambang: string;
    Hari: number;
    JumlahDiterima: number;
    JumlahDitolak: number;
    PersenDitolak: string | null;
    TerendahDiterima: string | null;
    MedianDiterima: string | null;
    TertinggiDitolak: string | null;
    CukupData: boolean;
    Kelompok: { Dari: string; Sampai: string; Diterima: number; Ditolak: number }[];
};

/** F-18 bagian 5 (D-44): aturan kehadiran tenant — jadwal kerja ↔ absensi ↔ notifikasi WhatsApp. Semua menit bulat. */
export type AturanKehadiran = {
    WajibJadwal: boolean;
    MasukPalingAwalMenit: number;
    ToleransiTerlambatMenit: number;
    ToleransiPulangCepatMenit: number;
    LemburSetelahMenit: number;
    PengingatShiftAktif: boolean;
    PengingatShiftMenitSebelum: number;
    PeringatanPengelolaAktif: boolean;
    PeringatanPengelolaSetelahMenit: number;
    /** D-180: simpan swafoto tiap absen sebagai bukti (wajah tetap selalu dicocokkan). */
    SimpanFotoBukti: boolean;
    /** D-180: tolak absen di luar radius outlet (bawaan: absen tetap tercatat dan ditandai perlu dicek). */
    TolakDiLuarRadius: boolean;
    /** D-347: wajah cocok tetapi skor keaslian rendah diterima dan ditandai perlu dicek (mati = ditolak). */
    TerimaKeaslianRendah: boolean;
    /** D-250: absensi yang lupa keluar ditutup otomatis sesuai jam selesai jadwal. */
    TutupOtomatisAktif: boolean;
    /** D-250: menunggu sekian menit setelah jam selesai sebelum ditutup (ruang lembur). */
    TutupOtomatisSetelahMenit: number;
    /** D-361: peringatan jadwal melewati jam kerja seminggu (kosong = tanpa batas). */
    BatasJamMingguan: number | null;
    /** D-361: peringatan jeda antar shift kurang dari sekian jam (kosong = tanpa batas). */
    JedaIstirahatMinimalJam: number | null;
    /** D-361: ubahan jadwal jadi draf dan baru terlihat karyawan setelah diterbitkan. */
    JadwalPerluTerbit: boolean;
    /** D-361: transaksi yang sanggup dilayani satu staf per jam, dasar saran jumlah staf. */
    TransaksiPerStafPerJam: number | null;
    /** D-369: libur paling sedikit seminggu (null = tidak dipakai). */
    LiburMinimalPerMinggu: number | null;
};

export type PropsAturanKehadiran = {
    Aturan: AturanKehadiran;
    /** Pengiriman WhatsApp aktif untuk usaha ini (integrasi P-05 + fitur paket); tanpa itu notifikasi tidak terkirim. */
    WhatsappAktif: boolean;
    Izin: { Kelola: boolean };
};

/** Satu absen terakhir di halaman Absen (D-180). `PerluDicek` = lokasinya janggal dan sedang menunggu pemeriksaan pengelola. */
export type RiwayatAbsenSaya = {
    MasukPada: string;
    KeluarPada: string | null;
    NamaOutlet: string | null;
    PerluDicek: boolean;
    /** D-250: jam keluar diisi sistem sesuai jam selesai jadwal karena karyawan lupa absen keluar. */
    KeluarOtomatis: boolean;
    /** D-459: untuk membuka foto absen sendiri di `{AlamatDasar}/foto/{Uuid}/{masuk|keluar}`. */
    Uuid?: string;
    FotoMasuk?: boolean;
    FotoKeluar?: boolean;
};

/** D-459: titik outlet tempat karyawan ini boleh absen, untuk peta. */
export type LokasiTokoAbsen = { Nama: string; Lintang: string; Bujur: string; RadiusMeter: number };

/** Props halaman Absen (berlogin `/kelola/absen` maupun tautan pribadi `/{slug}/absen/{token}`, D-198). */
/** D-349: [KeluarPada] jam keluar otomatis yang tercatat, [SampaiPada] batas akhir absen pulang susulan. */
export type PulangSusulanAbsen = {
    Uuid: string;
    MasukPada: string;
    KeluarPada: string;
    SampaiPada: string;
    NamaOutlet: string | null;
};

export type PropsAbsenSaya = {
    NamaToko: string;
    NamaKaryawan: string;
    AlamatModelWajah: string;
    /** Alamat dasar titik kirim: `/kelola/absen` (berlogin) atau `/{slug}/absen/{token}` (tautan pribadi, D-198). */
    AlamatDasar: string;
    /** Berlogin: tampilkan Keluar. Lewat tautan pribadi tidak ada sesi untuk diakhiri. */
    Berlogin: boolean;
    /** Akun ini juga punya akses dashboard: tampilkan jalan ke sana. */
    BisaDashboard: boolean;
    Wajah: { Status: 'Menunggu' | 'Disetujui' | 'Ditolak'; Label: string; AlasanTolak: string | null } | null;
    AbsensiTerbuka: { Uuid: string; MasukPada: string; NamaOutlet: string | null } | null;
    /** D-349: absen yang baru ditutup otomatis dan masih boleh diselesaikan karyawan yang ternyata masih bekerja. */
    PulangSusulan?: PulangSusulanAbsen | null;
    Riwayat: RiwayatAbsenSaya[];
    /** D-459: yang paling relevan lebih dulu. Kosong bila titik lokasi outlet belum diatur. */
    LokasiToko?: LokasiTokoAbsen[];
    JumlahFotoDaftar: number;
    /** Aturan "simpan foto bukti": foto hanya dikirim bila menyala (wajah tetap dicocokkan lewat sidik). */
    SimpanFoto: boolean;
    /** D-251: jadwal pribadi + tukar shift. Sejak D-372 juga di tautan pribadi. */
    JadwalSaya?: JadwalSaya;
    /** D-370: tanggal hari ini (kalender outlet), shift terbit hari ini & berikutnya, dan ringkasan minggu ini. */
    HariIni?: string;
    ShiftHariIni?: ShiftAbsenSaya[];
    ShiftBerikutnya?: (ShiftAbsenSaya & { Tanggal: string }) | null;
    MingguIni?: MingguIniAbsen;
    /** D-371: kalender jadwal sebulan (berlogin dan tautan pribadi, D-372). */
    KalenderJadwal?: KalenderJadwal;
    /** D-376: slip gaji yang sudah dibayar. */
    SlipGaji?: SlipGajiSaya[];
};

/** Kalender jadwal sebulan di halaman Absen (D-371). `Bulan` `TTTT-BB`, tanggal `TTTT-BB-HH`. */
export type KalenderJadwal = {
    Bulan: string;
    BulanMin: string;
    BulanMaks: string;
    HariIni: string;
    Hari: HariKalender[];
};

export type StatusHariKalender = 'Hadir' | 'Terlambat' | 'TidakHadir';

export type ShiftKalender = {
    Uuid: string;
    /** Nama shift kerja (Pagi, Siang), kosong bila jamnya diketik sendiri. */
    Nama: string | null;
    JamMulai: string;
    JamSelesai: string;
    NamaOutlet: string | null;
    Konfirmasi: KonfirmasiJadwal | null;
    AlasanTolak: string | null;
    /** Nama rekan dengan shift yang sama di outlet yang sama. */
    Rekan: string[];
};

export type AbsenKalender = {
    JamMasuk: string;
    JamKeluar: string | null;
    TerlambatMenit: number;
    DurasiMenit: number | null;
    KeluarOtomatis: boolean;
};

export type HariKalender = {
    Tanggal: string;
    LiburTetap: boolean;
    /** Cuti, Sakit, atau Izin yang berlaku hari itu. */
    Cuti: string | null;
    Status: StatusHariKalender | null;
    Shift: ShiftKalender[];
    Absen: AbsenKalender[];
    ShiftKosong: {
        Uuid: string;
        JamMulai: string;
        JamSelesai: string;
        NamaOutlet: string | null;
        Status: 'Terbuka' | 'Diajukan';
        Label: string;
    }[];
};

export type ShiftAbsenSaya = { JamMulai: string; JamSelesai: string; NamaOutlet: string | null };

/** Senin minggu ini, menit kerja, tanggal hadir & berjadwal (`TTTT-BB-HH`), hari libur tetap (1 = Senin). */
export type MingguIniAbsen = { Senin: string; Menit: number; Hadir: string[]; Terjadwal: string[]; Libur: number[] };

/** Shift pribadi 14 hari ke depan, rekan yang bisa diajak bertukar, dan permintaan tukar shift (D-251). */
export type JadwalSaya = {
    Shift: {
        Uuid: string;
        Tanggal: string;
        JamMulai: string;
        JamSelesai: string;
        NamaOutlet: string | null;
        /** D-361: jawaban saya atas shift ini. */
        Konfirmasi: KonfirmasiJadwal | null;
        AlasanTolak: string | null;
    }[];
    /** D-361: shift kosong di outlet saya yang bisa diambil (dan yang sedang saya ajukan). */
    ShiftTerbuka: {
        Uuid: string;
        Tanggal: string;
        JamMulai: string;
        JamSelesai: string;
        Catatan: string | null;
        NamaOutlet: string | null;
        Status: 'Terbuka' | 'Diajukan';
        Label: string;
    }[];
    /** D-361: waktu rutin saya tidak bisa kerja. */
    TidakBisa: TidakBisaKerja[];
    Rekan: {
        Uuid: string;
        Nama: string;
        Shift: { Uuid: string; Tanggal: string; JamMulai: string; JamSelesai: string }[];
    }[];
    Diajukan: {
        Uuid: string;
        Status: string;
        Label: string;
        Tanggal: string;
        JamMulai: string;
        JamSelesai: string;
        Rekan: string;
        TukarDengan: string | null;
        AlasanKeputusan: string | null;
    }[];
    Masuk: {
        Uuid: string;
        Pemohon: string;
        Tanggal: string;
        JamMulai: string;
        JamSelesai: string;
        TukarDengan: string | null;
        Alasan: string;
    }[];
};

/** Satu kejadian di rekap kehadiran: tanggalnya, supaya angka di rekap bisa dirunut tanpa membuka jadwal dan absensi. */
export type RincianRekapKehadiran = {
    Tanggal: string;
    Jenis: 'TidakMasuk' | 'Terlambat' | 'Lembur' | 'PerluDicek' | 'DiluarJadwal';
    Menit: number;
    Keterangan: string;
};

/** Satu baris rekap kehadiran per karyawan (`GET /kelola/karyawan/rekap-kehadiran`). */
export type BarisRekapKehadiran = {
    Uuid: string;
    Nama: string;
    Jabatan: string | null;
    NamaOutlet: string | null;
    HariBerjadwal: number;
    HariHadir: number;
    KaliTerlambat: number;
    TerlambatMenit: number;
    HariTidakMasuk: number;
    HariCuti: number;
    JamKerjaMenit: number;
    LemburMenit: number;
    DiluarJadwal: number;
    PerluDicek: number;
    Rincian: RincianRekapKehadiran[];
};

export type PropsRekapKehadiran = {
    Dari: string;
    Sampai: string;
    UuidOutlet: string | null;
    Baris: BarisRekapKehadiran[];
    OpsiOutlet: OpsiUuidNama[];
};
