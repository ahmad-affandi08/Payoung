<?php

declare(strict_types=1);

namespace App\Domain\Pengelola\Tenant\Layanan;

use App\Domain\Bersama\Nilai\Uang;
use App\Domain\Pengelola\Rilis\Kueri\AcuanVersiAplikasi;
use App\Domain\Tenant\Model\RilisAplikasi;
use Carbon\CarbonImmutable;

/**
 * D-432 (P-07): jawaban singkat untuk "tenant ini kenapa" di tampilan 360°. Tidak membaca apa pun sendiri: hanya
 * menilai angka yang sudah dikumpulkan `TampilanTenant` (langganan, tagihan, perangkat, kuota, tiket, QRIS, skor), lalu
 * menyusun temuan berurut dari yang paling mendesak, masing-masing dengan saran dan tab tujuan. Bagian yang pelakunya
 * tidak boleh melihat (tagihan, tiket) tidak dinilai dan disebut di `TidakDiperiksa`, bukan dianggap sehat.
 */
final class PenyusunDiagnosisTenant
{
    public const BAHAYA = 'Bahaya';

    public const PERHATIAN = 'Perhatian';

    public const INFO = 'Info';

    /** Pemakaian mulai diperingatkan di persen ini, dan dianggap penuh di 100. */
    private const PERSEN_PERINGATAN = 90;

    /** Trial dianggap hampir habis bila sisa hari ≤ ini. */
    private const HARI_TRIAL_HAMPIR_HABIS = 3;

    public function __construct(private readonly AcuanVersiAplikasi $acuan) {}

    /**
     * @param  array<string, mixed>|null  $langganan  keluaran `TampilanTenant::PetakanLangganan`
     * @param  array{Data: list<array<string, mixed>>, JumlahAktif: int, JumlahOffline: int, TotalOutboxTertunda: int}  $perangkat
     * @param  array{Data: list<array<string, mixed>>, JumlahTerbuka: int, TotalTerbuka: string}|null  $tagihan
     * @param  array{Data: list<array<string, mixed>>, JumlahTerbuka: int, JumlahLewatSla: int}|null  $tiket
     * @param  list<array{Label: string, Pakai: int, Batas: int|null}>  $pemakaian
     * @param  array<string, mixed>|null  $merchant
     * @param  array<string, mixed>|null  $kesehatan  skor terbaru (`Kategori`, `LabelKategori`, `Skor`)
     * @return array{Tingkat: string, Temuan: list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>, Diperiksa: list<string>, TidakDiperiksa: list<string>}
     */
    public function Susun(string $statusTenant, ?array $langganan, array $perangkat, ?array $tagihan, ?array $tiket, array $pemakaian, ?array $merchant, ?array $kesehatan): array
    {
        $diperiksa = ['Langganan', 'Perangkat dan versi aplikasi', 'Kuota dan batas paket', 'Aktivasi QRIS', 'Skor kesehatan'];
        $tidak = [];
        $temuan = [];

        if ($statusTenant === 'Ditutup') {
            return [
                'Tingkat' => self::INFO,
                'Temuan' => [$this->Temuan('akun-ditutup', self::INFO, 'Akun ini sudah ditutup', 'Pemilik menutup akun dan data pribadinya sudah dianonimkan (UU PDP).', 'Tidak ada yang perlu dilakukan. Akun tidak bisa dibuka kembali.', 'ringkasan')],
                'Diperiksa' => [],
                'TidakDiperiksa' => [],
            ];
        }

        array_push($temuan, ...$this->NilaiLangganan($langganan));

        if ($tagihan === null) {
            $tidak[] = 'Tagihan (butuh izin melihat tagihan)';
        } else {
            $diperiksa[] = 'Tagihan';
            array_push($temuan, ...$this->NilaiTagihan($tagihan, $langganan));
        }

        array_push($temuan, ...$this->NilaiPerangkat($perangkat));
        array_push($temuan, ...$this->NilaiKuota($pemakaian));

        if ($tiket === null) {
            $tidak[] = 'Tiket dukungan (butuh izin melihat tiket)';
        } else {
            $diperiksa[] = 'Tiket dukungan';
            array_push($temuan, ...$this->NilaiTiket($tiket));
        }

        array_push($temuan, ...$this->NilaiMerchant($merchant));
        array_push($temuan, ...$this->NilaiKesehatan($kesehatan));

        $urutan = [self::BAHAYA => 0, self::PERHATIAN => 1, self::INFO => 2];
        usort($temuan, fn (array $a, array $b): int => $urutan[$a['Tingkat']] <=> $urutan[$b['Tingkat']]);

        return [
            'Tingkat' => $temuan === [] ? 'Aman' : $temuan[0]['Tingkat'],
            'Temuan' => $temuan,
            'Diperiksa' => $diperiksa,
            'TidakDiperiksa' => $tidak,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $langganan
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiLangganan(?array $langganan): array
    {
        if ($langganan === null) {
            return [$this->Temuan('langganan-kosong', self::BAHAYA, 'Usaha ini belum punya langganan', 'Tidak ada data langganan sama sekali.', 'Periksa pendaftarannya, lalu buat langganan lewat tindakan di atas.', 'ringkasan')];
        }

        $status = (string) ($langganan['Status'] ?? '');

        if ($status === 'Ditangguhkan') {
            return [$this->Temuan('langganan-ditangguhkan', self::BAHAYA, 'Langganan ditangguhkan, kasir terkunci', 'Owner hanya bisa masuk, melihat laporan, dan membayar. Layar jual di kasir tidak bisa dipakai.', 'Lihat tab Tagihan. Bila tagihan sudah dibayar, aktifkan kembali dari tindakan di atas.', 'tagihan')];
        }

        if ($status === 'Tertunggak') {
            return [$this->Temuan('langganan-tertunggak', self::PERHATIAN, 'Langganan tertunggak', 'Tagihan lewat jatuh tempo. Setelah masa tenggang 7 hari langganan ditangguhkan otomatis.', 'Hubungi Owner untuk membayar sebelum masa tenggang habis.', 'tagihan')];
        }

        if ($status === 'Trial' && is_string($langganan['TrialBerakhirPada'] ?? null)) {
            $sisa = (int) now()->startOfDay()->diffInDays(CarbonImmutable::parse((string) $langganan['TrialBerakhirPada'])->startOfDay(), false);

            if ($sisa < 0) {
                return [$this->Temuan('trial-lewat', self::BAHAYA, 'Masa uji coba sudah lewat', 'Uji coba berakhir '.abs($sisa).' hari lalu dan langganan belum berubah.', 'Perpanjang uji coba atau minta Owner memilih paket.', 'ringkasan')];
            }

            if ($sisa <= self::HARI_TRIAL_HAMPIR_HABIS) {
                return [$this->Temuan('trial-hampir-habis', self::PERHATIAN, 'Uji coba hampir habis', $sisa === 0 ? 'Uji coba berakhir hari ini.' : "Uji coba berakhir {$sisa} hari lagi.", 'Hubungi Owner untuk memilih paket, atau perpanjang uji coba bila wajar.', 'ringkasan')];
            }
        }

        return [];
    }

    /**
     * @param  array{Data: list<array<string, mixed>>, JumlahTerbuka: int, TotalTerbuka: string}  $tagihan
     * @param  array<string, mixed>|null  $langganan
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiTagihan(array $tagihan, ?array $langganan): array
    {
        $status = (string) ($langganan['Status'] ?? '');

        if ($tagihan['JumlahTerbuka'] === 0 || in_array($status, ['Ditangguhkan', 'Tertunggak'], true)) {
            return [];
        }

        $lewat = array_filter($tagihan['Data'], fn (array $t): bool => ($t['Status'] ?? '') === 'JatuhTempo');

        return [$this->Temuan(
            'tagihan-terbuka',
            $lewat === [] ? self::INFO : self::PERHATIAN,
            "{$tagihan['JumlahTerbuka']} tagihan belum dibayar",
            'Total '.Uang::Dari($tagihan['TotalTerbuka'])->FormatRupiah().($lewat === [] ? '.' : ', ada yang sudah lewat jatuh tempo.'),
            'Lihat tab Tagihan. Tagihan lewat jatuh tempo menahan perpanjangan langganan.',
            'tagihan',
        )];
    }

    /**
     * @param  array{Data: list<array<string, mixed>>, JumlahAktif: int, JumlahOffline: int, TotalOutboxTertunda: int}  $perangkat
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiPerangkat(array $perangkat): array
    {
        $hasil = [];
        $aktif = array_values(array_filter($perangkat['Data'], fn (array $p): bool => ($p['Dicabut'] ?? false) !== true));

        if ($aktif === []) {
            return [$this->Temuan('perangkat-kosong', self::INFO, 'Belum ada perangkat kasir aktif', 'Belum ada kasir yang diaktifkan dengan kode aktivasi.', 'Wajar bila usaha baru. Bila sudah lama, tanyakan Owner apakah kasirnya sudah terpasang.', 'perangkat')];
        }

        $offlineDenganAntrean = array_filter($aktif, fn (array $p): bool => ($p['LamaOffline'] ?? false) === true && (int) ($p['OutboxTertunda'] ?? 0) > 0);

        if ($offlineDenganAntrean !== []) {
            $jumlah = array_sum(array_map(fn (array $p): int => (int) ($p['OutboxTertunda'] ?? 0), $offlineDenganAntrean));
            $hasil[] = $this->Temuan('perangkat-antrean-macet', self::BAHAYA, 'Ada transaksi kasir yang belum sampai ke server', count($offlineDenganAntrean)." perangkat sudah lama offline dan masih menyimpan {$jumlah} data belum terkirim. Laporan Owner belum lengkap.", 'Minta kasir membuka aplikasi dengan internet menyala. Bila perangkat rusak atau hilang, cabut perangkatnya dari tab Perangkat setelah data dipulihkan.', 'perangkat');
        } elseif ($perangkat['JumlahOffline'] > 0) {
            $hasil[] = $this->Temuan('perangkat-offline', self::PERHATIAN, 'Ada perangkat yang lama tidak aktif', "{$perangkat['JumlahOffline']} perangkat belum terhubung lebih dari 7 hari.", 'Tanyakan Owner apakah perangkat itu masih dipakai. Bila tidak, cabut agar tidak dihitung.', 'perangkat');
        }

        $antrean = array_filter($aktif, fn (array $p): bool => ($p['LamaOffline'] ?? false) !== true && (int) ($p['OutboxTertunda'] ?? 0) > 0);

        if ($antrean !== []) {
            $jumlah = array_sum(array_map(fn (array $p): int => (int) ($p['OutboxTertunda'] ?? 0), $antrean));
            $hasil[] = $this->Temuan('perangkat-antrean', self::INFO, 'Ada data kasir yang menunggu dikirim', "{$jumlah} data di ".count($antrean).' perangkat. Wajar bila baru saja offline.', 'Pantau. Bila tidak berkurang dalam beberapa jam, buka tab Perangkat.', 'perangkat');
        }

        $dibawahMinimum = 0;
        $lama = 0;
        $acuan = [];

        foreach ($aktif as $p) {
            $versi = is_string($p['VersiAplikasi'] ?? null) ? explode('+', (string) $p['VersiAplikasi'])[0] : null;
            $platform = is_string($p['Platform'] ?? null) ? (string) $p['Platform'] : null;

            if ($versi === null || $platform === null) {
                continue;
            }

            $acuan[$platform] ??= $this->acuan->Ambil($platform);

            if ($acuan[$platform]['Minimal'] !== null && RilisAplikasi::BandingkanVersi($versi, $acuan[$platform]['Minimal']) < 0) {
                $dibawahMinimum++;
            } elseif ($acuan[$platform]['Terbaru'] !== null && RilisAplikasi::BandingkanVersi($versi, $acuan[$platform]['Terbaru']) < 0) {
                $lama++;
            }
        }

        if ($dibawahMinimum > 0) {
            $hasil[] = $this->Temuan('versi-dibawah-minimum', self::BAHAYA, 'Ada kasir di bawah versi minimum', "{$dibawahMinimum} perangkat wajib memperbarui aplikasi dan layar jualnya terkunci sampai itu.", 'Minta kasir memperbarui aplikasi dari toko aplikasi. Data yang belum terkirim tetap bisa dikirim.', 'perangkat');
        }

        if ($lama > 0) {
            $hasil[] = $this->Temuan('versi-lama', self::INFO, 'Ada kasir yang belum memperbarui aplikasi', "{$lama} perangkat belum memakai versi terbaru.", 'Tidak mendesak. Bila keluhan tenant sudah diperbaiki di versi baru, sarankan memperbarui.', 'perangkat');
        }

        return $hasil;
    }

    /**
     * @param  list<array{Label: string, Pakai: int, Batas: int|null}>  $pemakaian
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiKuota(array $pemakaian): array
    {
        $hasil = [];

        foreach ($pemakaian as $p) {
            if ($p['Batas'] === null || $p['Batas'] <= 0) {
                continue;
            }

            $persen = intdiv($p['Pakai'] * 100, $p['Batas']);
            $kode = 'kuota-'.strtolower((string) preg_replace('/\W+/', '-', $p['Label']));

            if ($persen >= 100) {
                $hasil[] = $this->Temuan($kode, self::BAHAYA, "{$p['Label']} sudah penuh", "{$p['Pakai']} dari batas {$p['Batas']}.", 'Tawarkan naik paket atau add-on. Override sementara bisa dipakai bila ada kesepakatan khusus.', 'ringkasan');
            } elseif ($persen >= self::PERSEN_PERINGATAN) {
                $hasil[] = $this->Temuan($kode, self::PERHATIAN, "{$p['Label']} hampir penuh", "{$p['Pakai']} dari batas {$p['Batas']} ({$persen}%).", 'Hubungi Owner sebelum penuh dan tawarkan paket yang lebih besar.', 'ringkasan');
            }
        }

        return $hasil;
    }

    /**
     * @param  array{Data: list<array<string, mixed>>, JumlahTerbuka: int, JumlahLewatSla: int}  $tiket
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiTiket(array $tiket): array
    {
        if ($tiket['JumlahLewatSla'] > 0) {
            return [$this->Temuan('tiket-lewat-sla', self::PERHATIAN, 'Ada tiket yang lewat batas SLA', "{$tiket['JumlahLewatSla']} dari {$tiket['JumlahTerbuka']} tiket terbuka sudah melewati batas jawab.", 'Buka tab Tiket dan tangani yang paling lama.', 'tiket')];
        }

        if ($tiket['JumlahTerbuka'] > 0) {
            return [$this->Temuan('tiket-terbuka', self::INFO, "{$tiket['JumlahTerbuka']} tiket masih terbuka", 'Semuanya masih dalam batas SLA.', 'Pantau lewat tab Tiket.', 'tiket')];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>|null  $merchant
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiMerchant(?array $merchant): array
    {
        $status = (string) ($merchant['Status'] ?? '');

        return match ($status) {
            'Ditolak' => [$this->Temuan('qris-ditolak', self::PERHATIAN, 'Aktivasi QRIS ditolak', (string) ($merchant['AlasanPenolakan'] ?? 'Pendaftaran ditolak oleh penyedia pembayaran.'), 'Bantu Owner memperbaiki datanya, lalu ajukan ulang.', 'ringkasan')],
            'Gagal' => [$this->Temuan('qris-gagal', self::PERHATIAN, 'Pendaftaran QRIS gagal dikirim', (string) ($merchant['PesanGalat'] ?? 'Ada galat saat mengirim pendaftaran.'), 'Coba kirim ulang dari panel Aktivasi QRIS. Bila berulang, cek integrasi penyedia.', 'ringkasan')],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>|null  $kesehatan
     * @return list<array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}>
     */
    private function NilaiKesehatan(?array $kesehatan): array
    {
        if (($kesehatan['Kategori'] ?? null) !== 'Berisiko') {
            return [];
        }

        return [$this->Temuan('kesehatan-berisiko', self::PERHATIAN, 'Skor kesehatan berisiko', 'Skor '.(int) ($kesehatan['Skor'] ?? 0).' dari 100. Pemakaiannya rendah atau sedang menurun.', 'Lihat faktor penyusun skor di tab Ringkasan, lalu hubungi Owner sebelum berhenti berlangganan.', 'ringkasan')];
    }

    /**
     * @return array{Kode: string, Tingkat: string, Judul: string, Uraian: string, Saran: string, Tab: string}
     */
    private function Temuan(string $kode, string $tingkat, string $judul, string $uraian, string $saran, string $tab): array
    {
        return ['Kode' => $kode, 'Tingkat' => $tingkat, 'Judul' => $judul, 'Uraian' => $uraian, 'Saran' => $saran, 'Tab' => $tab];
    }
}
