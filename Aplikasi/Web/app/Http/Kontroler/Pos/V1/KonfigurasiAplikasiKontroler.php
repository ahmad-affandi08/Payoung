<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Pos\V1;

use App\Domain\Integrasi\Whatsapp\KetersediaanWhatsapp;
use App\Domain\Organisasi\Aksi\AjukanPersetujuanJarakJauh;
use App\Domain\Organisasi\Enum\PlatformPerangkat;
use App\Domain\Organisasi\Model\Outlet;
use App\Domain\Penjualan\Enum\JangkaKuotaTransaksi;
use App\Domain\Penjualan\Layanan\KuotaTransaksiTenant;
use App\Domain\Tenant\Enum\AplikasiRilis;
use App\Domain\Tenant\Enum\PlatformPengumuman;
use App\Domain\Tenant\Kueri\FlagFiturTenant;
use App\Domain\Tenant\Kueri\PengumumanBerlaku;
use App\Domain\Tenant\Kueri\PengumumanPemilikAktif;
use App\Domain\Tenant\Kueri\RingkasanLanggananTenant;
use App\Domain\Tenant\Kueri\StatusLanggananTenant;
use App\Domain\Tenant\Kueri\VersiAplikasiPerangkat;
use App\Domain\Tenant\Layanan\PemeriksaFiturTenant;
use App\Domain\Tenant\Model\RilisAplikasi;
use App\Http\Kontroler\Kontroler;
use App\Http\Perantara\AutentikasiPerangkat;
use App\Http\Respons\Pos\V1\PerangkatPosRespons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /api/pos/v1/konfigurasi-aplikasi` (§14.6, §16.3): versi terbaru & minimal per platform (P-10 `RilisAplikasi`
 * per perangkat: kanal & rollout bertahap; cadangan config/aplikasi.php), catatan rilis, flag fitur tenant (P-10,
 * kunci → hidup/mati), pengumuman platform (v3.45 PGL-19), status langganan (boleh berjualan?), dan konfigurasi dasar
 * outlet & perangkat, `FiturPaket` (aditif: fitur paket yang mempengaruhi tampilan kasir), dan `Kuota.Transaksi` / `Kuota.TransaksiHarian` (P-04). Tetap bisa
 * dibuka saat langganan ditangguhkan agar aplikasi bisa menampilkan alasannya.
 */
final class KonfigurasiAplikasiKontroler extends Kontroler
{
    public function Tampilkan(Request $permintaan, StatusLanggananTenant $statusLangganan, VersiAplikasiPerangkat $versi, FlagFiturTenant $flag, PengumumanBerlaku $pengumuman, RingkasanLanggananTenant $ringkasanLangganan, PemeriksaFiturTenant $fiturTenant, KuotaTransaksiTenant $kuotaTransaksi, KetersediaanWhatsapp $whatsapp, PengumumanPemilikAktif $pengumumanPemilik): JsonResponse
    {
        $perangkat = AutentikasiPerangkat::AmbilPerangkat($permintaan);
        $outlet = Outlet::query()->findOrFail($perangkat->IdOutlet);
        $status = $statusLangganan->Ambil($perangkat->IdTenant);
        $versiHeader = $permintaan->header('X-Versi-Aplikasi');
        $versiSaatIni = is_string($versiHeader) && $versiHeader !== '' ? $versiHeader : $perangkat->VersiAplikasi;

        $perPlatform = [];

        foreach (PlatformPerangkat::cases() as $platform) {
            $perPlatform[$platform->value] = $versi->Tentukan(AplikasiRilis::Pos, $platform->value, $perangkat->IdTenant, $perangkat->Uuid);
        }

        $versiPlatform = $perangkat->Platform === null ? null : $perPlatform[$perangkat->Platform->value];

        return response()->json([
            'Aplikasi' => [
                'Platform' => $perangkat->Platform?->value,
                'VersiSaatIni' => $versiSaatIni,
                'VersiTerbaru' => $versiPlatform['VersiTerbaru'] ?? null,
                'VersiMinimal' => $versiPlatform['VersiMinimal'] ?? null,
                'TautanUnduh' => $versiPlatform['TautanUnduh'] ?? null,
                // POS-23 (aditif): SHA-256 berkas di TautanUnduh; syarat pembaruan otomatis Windows di aplikasi kasir.
                'Sha256Unduhan' => $versiPlatform['Sha256Unduhan'] ?? null,
                'CatatanRilis' => $versiPlatform['CatatanRilis'] ?? null,
                'AdaPembaruan' => $versiPlatform !== null && $versiSaatIni !== null && RilisAplikasi::BandingkanVersi($versiSaatIni, $versiPlatform['VersiTerbaru']) < 0,
                'WajibPembaruan' => $versiPlatform !== null && $versiSaatIni !== null && RilisAplikasi::BandingkanVersi($versiSaatIni, $versiPlatform['VersiMinimal']) < 0,
                'PerPlatform' => array_map(fn (array $v): array => ['VersiTerbaru' => $v['VersiTerbaru'], 'VersiMinimal' => $v['VersiMinimal'], 'TautanUnduh' => $v['TautanUnduh']], $perPlatform),
            ],
            'FlagFitur' => (object) $flag->AmbilUntukTenant($perangkat->IdTenant),
            // Aditif: fitur paket yang mengubah tampilan kasir. Dibaca ulang tiap pemeriksaan (±15 menit) supaya
            // perubahan paket di konsol sampai ke perangkat tanpa menunggu kasir menekan "Perbarui data kasir".
            'FiturPaket' => [
                'PersetujuanJarakJauh' => $fiturTenant->CekAktif($perangkat->IdTenant, AjukanPersetujuanJarakJauh::KUNCI_FITUR),
            ],
            // D-299 (aditif): sama dengan `Whatsapp` di data-awal, dibaca ulang tiap pemeriksaan supaya konsol/paket yang
            // berubah sampai ke kasir tanpa menunggu "Perbarui data kasir".
            'Whatsapp' => ['Tersedia' => $whatsapp->TersediaUntuk($perangkat->IdTenant)],
            // P-04 (aditif): kuota transaksi penjualan bulan ini. Aplikasi Kasir menampilkan peringatan pada HampirHabis
            // dan mengunci layar jual pada Habis (transaksi yang sudah terjadi tetap diterima saat sinkron). Server lama
            // tidak mengirimnya, dan aplikasi lama mengabaikannya.
            // `Transaksi` = per bulan (kunci lama, tetap); `TransaksiHarian` = per hari bisnis outlet perangkat ini.
            'Kuota' => [
                'Transaksi' => $kuotaTransaksi->Ambil($perangkat->IdTenant)->KeLarik(),
                'TransaksiHarian' => $kuotaTransaksi->Ambil($perangkat->IdTenant, JangkaKuotaTransaksi::Hari, $perangkat->IdOutlet)->KeLarik(),
            ],
            // v3.45 PGL-19 (aditif): banner pengumuman/pemeliharaan untuk platform, versi, paket & sektor outlet perangkat.
            // D-391: pengumuman dari pemilik (Aplikasi Owner) disisipkan setelah yang Penting/Pemeliharaan dari platform.
            'Pengumuman' => $this->GabungPengumuman($perangkat->Platform === null ? [] : $pengumuman->AmbilUntuk(
                PlatformPengumuman::from($perangkat->Platform->value),
                $ringkasanLangganan->Ambil($perangkat->IdTenant)['KodePaket'] ?? null,
                $outlet->TemplateSektor === null ? [] : [$outlet->TemplateSektor],
                $versiSaatIni,
            ), $pengumumanPemilik->AmbilUntukKasir()),
            // PGL-16 bagian 2 (aditif): dukungan meminta perangkat mengunggah log lokalnya ke `POST perangkat/log`.
            'PermintaanLog' => [
                'Diminta' => $perangkat->CekPermintaanLogBerjalan(),
                'Sejak' => $perangkat->CekPermintaanLogBerjalan() ? $perangkat->MintaLogPada?->utc()->toIso8601ZuluString() : null,
            ],
            'Langganan' => PerangkatPosRespons::Langganan($status, $statusLangganan->CekBolehBertransaksiPos($status)),
            'Perangkat' => PerangkatPosRespons::Perangkat($perangkat),
            'Outlet' => PerangkatPosRespons::Outlet($outlet),
            'WaktuServer' => now()->utc()->toIso8601ZuluString(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $platform
     * @param  list<array<string, mixed>>  $pemilik
     * @return list<array<string, mixed>>
     */
    private function GabungPengumuman(array $platform, array $pemilik): array
    {
        $mendesak = array_values(array_filter($platform, fn (array $p): bool => in_array($p['Jenis'], ['Penting', 'Pemeliharaan'], true)));
        $lain = array_values(array_filter($platform, fn (array $p): bool => ! in_array($p['Jenis'], ['Penting', 'Pemeliharaan'], true)));

        return array_slice([...$mendesak, ...$pemilik, ...$lain], 0, PengumumanBerlaku::MAKS);
    }
}
