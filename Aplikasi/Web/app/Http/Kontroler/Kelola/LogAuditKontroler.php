<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola;

use App\Domain\Bersama\Audit\Kueri\DaftarLogAudit;
use App\Domain\Bersama\Audit\Layanan\KamusPeristiwaAudit;
use App\Domain\Bersama\Audit\Layanan\PenerjemahPerubahanAudit;
use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Organisasi\Kueri\DaftarAnggota;
use App\Http\Respons\ResponsTabel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Log audit tenant, hanya baca (aturan `LogAudit` §13.2, §25 no. 17).
 */
final class LogAuditKontroler extends DasarKelolaKontroler
{
    public function Daftar(Request $permintaan, DaftarLogAudit $daftar, DaftarAnggota $anggota): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarLogAudit::KOLOM_URUT, '-DibuatPada', DaftarLogAudit::KOLOM_SARING);
        $petakan = $this->PetakanLog($anggota);

        return ResponsTabel::Kirim($permintaan, 'Kelola/LogAudit/Daftar', 'Log', fn (): array => $daftar->AmbilTabel($tabel, $petakan));
    }

    /**
     * D-396: ekspor log audit sesuai saringan & cari yang aktif (izin sama dengan daftar: `audit.lihat`). Kolom Perubahan
     * memakai terjemahan yang sudah menutup nilai rahasia (`PenerjemahPerubahanAudit`), nilai mentah tidak diekspor.
     */
    public function Ekspor(Request $permintaan, DaftarLogAudit $daftar, DaftarAnggota $anggota): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarLogAudit::KOLOM_URUT, '-DibuatPada', DaftarLogAudit::KOLOM_SARING);
        $petakan = $this->PetakanLog($anggota);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->AmbilTabel($t, $petakan),
            'Log Audit',
            'log-audit',
            [
                new KolomLaporan('Waktu', JenisKolom::TanggalWaktu), new KolomLaporan('Kejadian', JenisKolom::Teks, 40),
                new KolomLaporan('Kode peristiwa', JenisKolom::Teks, 28), new KolomLaporan('Pelaku', JenisKolom::Teks, 24),
                new KolomLaporan('Objek', JenisKolom::Teks, 28), new KolomLaporan('Perubahan', JenisKolom::Teks, 60),
                new KolomLaporan('IP', JenisKolom::Teks, 18),
            ],
            fn (array $b): array => [
                CarbonImmutable::parse($b['DibuatPada']), $b['Kalimat'], $b['Peristiwa'], $b['Pelaku'], $b['Objek'] ?? '',
                implode(' | ', array_map(
                    fn (array $p): string => $p['Bidang'].': '.($p['Lama'] === null ? '' : "{$p['Lama']} → ").($p['Baru'] ?? 'dihapus'),
                    $b['Perubahan'],
                )),
                $b['Ip'] ?? '',
            ],
        );
    }

    /** @return Closure(list<LogAudit>): list<array<string, mixed>> */
    private function PetakanLog(DaftarAnggota $anggota): Closure
    {
        return function (array $log) use ($anggota): array {
            $idPelaku = array_values(array_unique(array_filter(array_map(fn (LogAudit $l) => $l->IdPengguna, $log))));
            $namaPelaku = $anggota->AmbilNamaPengguna($this->IdTenant(), $idPelaku);

            return array_values(array_map(fn (LogAudit $l): array => [
                'Id' => $l->Id,
                'Peristiwa' => $l->Peristiwa,
                'Kalimat' => KamusPeristiwaAudit::Label($l->Peristiwa),
                // Petugas Payoung lewat akses dukungan dan perangkat kasir ditulis apa adanya, bukan "Sistem"/"Pengguna lain".
                'Pelaku' => match (true) {
                    $l->IdPenggunaPengelola !== null => 'Tim dukungan Payoung',
                    $l->IdPengguna !== null => $namaPelaku[$l->IdPengguna] ?? 'Pengguna lain',
                    $l->IdPerangkat !== null => 'Perangkat kasir',
                    default => 'Sistem',
                },
                'JenisObjek' => $l->JenisObjek,
                'IdObjek' => $l->IdObjek,
                'Objek' => KamusPeristiwaAudit::LabelObjek($l->JenisObjek, $l->IdObjek),
                'Perubahan' => PenerjemahPerubahanAudit::Terjemahkan($l->NilaiLama, $l->NilaiBaru),
                'NilaiLama' => $l->NilaiLama,
                'NilaiBaru' => $l->NilaiBaru,
                'Ip' => $l->Ip,
                'DibuatPada' => $l->DibuatPada->toIso8601String(),
            ], $log));
        };
    }
}
