<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Karyawan\Aksi\SimpanAbsensiManual;
use App\Domain\Karyawan\Aksi\TandaiAbsensiSudahDicek;
use App\Domain\Karyawan\Aksi\TutupPermintaanKoreksiAbsensi;
use App\Domain\Karyawan\Enum\StatusPermintaanKoreksi;
use App\Domain\Karyawan\Kueri\DaftarAbsensi;
use App\Domain\Karyawan\Kueri\DaftarKaryawan;
use App\Domain\Karyawan\Kueri\DaftarPermintaanKoreksi;
use App\Domain\Karyawan\Kueri\KalibrasiWajah;
use App\Domain\Karyawan\Kueri\ShiftKaryawan;
use App\Domain\Karyawan\Layanan\PenyimpanSwafoto;
use App\Domain\Karyawan\Model\Absensi;
use App\Domain\Karyawan\Model\Karyawan;
use App\Domain\Karyawan\Model\PermintaanKoreksiAbsensi;
use App\Domain\Organisasi\Enum\IzinTenant;
use App\Domain\Organisasi\Kueri\AksesPengguna;
use App\Domain\Organisasi\Kueri\PetaUuidOutlet;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use App\Http\Respons\ResponsTabel;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rekap absensi (F-18, EMP-03, `/kelola/karyawan/absensi`) dan swafoto masuk/keluar (disk privat), izin
 * `karyawan.lihat`. Pengguna terbatas outlet hanya melihat absensi outletnya.
 */
final class AbsensiKontroler extends DasarKelolaKontroler
{
    public function Daftar(Request $permintaan, DaftarAbsensi $daftar, DaftarKaryawan $karyawan, PetaUuidOutlet $outlet, AksesPengguna $akses, DaftarPermintaanKoreksi $koreksi): Response|JsonResponse
    {
        $bolehKoreksi = $akses->CekIzin($this->IdTenant(), $this->Pelaku()->Id, IzinTenant::KaryawanKelola);

        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarAbsensi::KOLOM_URUT, DaftarAbsensi::URUT_BAWAAN, DaftarAbsensi::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Karyawan/Absensi', 'Absensi', fn (): array => $daftar->Ambil($tabel, $this->IdOutletBoleh()), fn (): array => [
            'OpsiKaryawan' => $karyawan->AmbilPilihan($this->IdOutletBoleh()),
            'OpsiOutlet' => array_map(fn (array $o): array => ['Uuid' => $o['Uuid'], 'Nama' => $o['Nama']], $outlet->AmbilRingkas($this->IdOutletBoleh())),
            // v3.34: koreksi & tambah absensi manual hanya untuk `karyawan.kelola`.
            'BolehKoreksi' => $bolehKoreksi,
            // D-180: karyawan yang gagal absen meminta manajer mencatat jamnya.
            'PermintaanKoreksi' => $bolehKoreksi ? $koreksi->Ambil($this->IdOutletBoleh()) : [],
        ]);
    }

    /** D-396: ekspor rekap absensi sesuai saringan, cari, dan urutan yang aktif (izin sama dengan daftar: `karyawan.lihat`). */
    public function Ekspor(Request $permintaan, DaftarAbsensi $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarAbsensi::KOLOM_URUT, DaftarAbsensi::URUT_BAWAAN, DaftarAbsensi::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->Ambil($t, $this->IdOutletBoleh()),
            'Rekap Absensi Karyawan',
            'absensi-karyawan',
            [
                new KolomLaporan('Tanggal', JenisKolom::Tanggal), new KolomLaporan('Karyawan', JenisKolom::Teks, 26),
                new KolomLaporan('Outlet', JenisKolom::Teks, 22), new KolomLaporan('Jam masuk', JenisKolom::Teks, 12),
                new KolomLaporan('Jam keluar', JenisKolom::Teks, 14), new KolomLaporan('Durasi (menit)', JenisKolom::Bilangan),
                new KolomLaporan('Jadwal', JenisKolom::Teks, 16), new KolomLaporan('Terlambat (menit)', JenisKolom::Bilangan, jumlahkan: true),
                new KolomLaporan('Pulang cepat (menit)', JenisKolom::Bilangan, jumlahkan: true), new KolomLaporan('Lembur (menit)', JenisKolom::Bilangan, jumlahkan: true),
                new KolomLaporan('Status', JenisKolom::Teks, 16), new KolomLaporan('Keterangan', JenisKolom::Teks, 44),
            ],
            function (array $b): array {
                $keterangan = array_filter([
                    $b['KeluarOtomatis'] ? 'Keluar otomatis, lupa absen keluar' : null,
                    $b['DiluarJadwal'] ? 'Di luar jadwal' : null,
                    $b['PerluDicek'] ? 'Perlu dicek'.($b['CatatanPeriksa'] === null ? '' : ": {$b['CatatanPeriksa']}") : null,
                    $b['Sumber'] === 'Manual' ? 'Dicatat manual' : ($b['Dikoreksi'] ? 'Dikoreksi' : null),
                    $b['AlasanKoreksi'],
                ], fn (?string $teks): bool => $teks !== null && $teks !== '');

                return [
                    $b['TanggalBisnis'], $b['NamaKaryawan'] ?? '', $b['NamaOutlet'] ?? '', $b['JamMasuk'],
                    $b['JamKeluar'] === null ? '' : $b['JamKeluar'].($b['KeluarBeda'] ? ' (+1 hari)' : ''), $b['DurasiMenit'],
                    $b['Jadwal'] ?? '', $b['TerlambatMenit'], $b['PulangCepatMenit'], $b['LemburMenit'],
                    $b['LabelStatus'], implode(' | ', $keterangan),
                ];
            },
        );
    }

    /** F-18 bagian 4 (D-37, K37): sebaran kemiripan wajah absensi web untuk kalibrasi ambang (`karyawan.kelola`). */
    public function KalibrasiWajah(KalibrasiWajah $kalibrasi): JsonResponse
    {
        return response()->json($kalibrasi->Ambil($this->IdOutletBoleh(), CarbonImmutable::now()));
    }

    /** D-458: shift karyawan pada tanggal yang dipilih di formulir absensi (`karyawan.kelola`), kosong bila tidak ada. */
    public function Shift(Request $permintaan, ShiftKaryawan $shift): JsonResponse
    {
        $valid = $permintaan->validate(['karyawan' => ['required', 'ulid'], 'tanggal' => ['required', 'date_format:Y-m-d']]);
        $karyawan = Karyawan::query()->where('Uuid', strtoupper((string) $valid['karyawan']))->firstOrFail();

        return response()->json(['Shift' => $shift->Ambil($karyawan->Id, (string) $valid['tanggal'], $this->IdOutletBoleh())]);
    }

    /** v3.34: catat absensi yang terlewat (karyawan lupa absen); `Sumber` = Manual. */
    public function Tambah(Request $permintaan, SimpanAbsensiManual $simpan, PetaUuidOutlet $outlet, TutupPermintaanKoreksiAbsensi $tutup): RedirectResponse
    {
        $valid = $permintaan->validate([...self::Aturan(), 'Karyawan' => ['required', 'ulid'], 'Outlet' => ['required', 'ulid'], 'UuidPermintaan' => ['nullable', 'ulid']]);
        $idOutlet = $outlet->AmbilIdDariUuid([strtoupper((string) $valid['Outlet'])])[strtoupper((string) $valid['Outlet'])] ?? null;
        $boleh = $this->IdOutletBoleh();
        abort_if($idOutlet === null || ($boleh !== null && ! in_array($idOutlet, $boleh, true)), 404);
        $karyawan = $this->PastikanKaryawanBerizin(Karyawan::query()->where('Uuid', strtoupper((string) $valid['Karyawan']))->firstOrFail());
        $simpan->Jalankan(null, $karyawan->Id, $idOutlet, ...self::AmbilJam($valid), idPengguna: $this->Pelaku()->Id);

        // D-180: absensi ini jawaban atas permintaan koreksi karyawan, jadi permintaannya ikut ditutup.
        if (is_string($valid['UuidPermintaan'] ?? null)) {
            $minta = PermintaanKoreksiAbsensi::query()->where('Uuid', strtoupper($valid['UuidPermintaan']))->where('IdKaryawan', $karyawan->Id)->first();

            if ($minta !== null) {
                $tutup->Jalankan($minta, StatusPermintaanKoreksi::Selesai, $this->Pelaku()->Id);
            }
        }

        return back()->with('Kilat', "Absensi {$karyawan->Nama} dicatat.");
    }

    /** v3.34: koreksi jam masuk/keluar absensi (dari kasir atau manual). */
    public function Koreksi(Request $permintaan, string $absensi, SimpanAbsensiManual $simpan): RedirectResponse
    {
        $a = Absensi::query()->where('Uuid', strtoupper($absensi))->firstOrFail();
        $boleh = $this->IdOutletBoleh();
        abort_if($boleh !== null && ! in_array($a->IdOutlet, $boleh, true), 404);
        $valid = $permintaan->validate(self::Aturan());
        $simpan->Jalankan($a, $a->IdKaryawan, $a->IdOutlet, ...self::AmbilJam($valid), idPengguna: $this->Pelaku()->Id);

        return back()->with('Kilat', 'Absensi dikoreksi.');
    }

    /** D-180: lokasi absensi yang janggal sudah diperiksa pengelola. */
    public function TandaiDicek(string $absensi, TandaiAbsensiSudahDicek $tandai): RedirectResponse
    {
        $a = Absensi::query()->where('Uuid', strtoupper($absensi))->firstOrFail();
        $boleh = $this->IdOutletBoleh();
        abort_if($boleh !== null && ! in_array($a->IdOutlet, $boleh, true), 404);
        $tandai->Jalankan($a, $this->Pelaku()->Id);

        return back()->with('Kilat', 'Absensi ditandai sudah dicek.');
    }

    /** D-180: tutup permintaan koreksi dari karyawan (`Selesai` atau `Ditolak`). */
    public function TutupPermintaan(Request $permintaan, string $koreksi, TutupPermintaanKoreksiAbsensi $tutup): RedirectResponse
    {
        $valid = $permintaan->validate(['Status' => ['required', 'in:Selesai,Ditolak']]);
        $baris = PermintaanKoreksiAbsensi::query()->where('Uuid', strtoupper($koreksi))->firstOrFail();
        $boleh = $this->IdOutletBoleh();
        // Permintaan tanpa outlet mengikuti outlet karyawannya, bukan terbuka bagi semua pengguna yang dibatasi outlet.
        $idOutletMinta = $baris->IdOutlet ?? Karyawan::query()->whereKey($baris->IdKaryawan)->value('IdOutlet');
        abort_if($boleh !== null && ($idOutletMinta === null || ! in_array((int) $idOutletMinta, $boleh, true)), 404);
        $status = StatusPermintaanKoreksi::from((string) $valid['Status']);
        $tutup->Jalankan($baris, $status, $this->Pelaku()->Id);

        return back()->with('Kilat', $status === StatusPermintaanKoreksi::Selesai ? 'Permintaan koreksi ditutup.' : 'Permintaan koreksi ditolak.');
    }

    /** @return array<string, list<string>> */
    private static function Aturan(): array
    {
        return [
            'Tanggal' => ['required', 'date_format:Y-m-d'],
            'JamMasuk' => ['required', 'date_format:H:i'],
            'JamKeluar' => ['nullable', 'date_format:H:i'],
            'KeluarHariBerikutnya' => ['sometimes', 'boolean'],
            'Alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $valid
     * @return array{tanggal: string, jamMasuk: string, jamKeluar: string|null, keluarHariBerikutnya: bool, alasan: string}
     */
    private static function AmbilJam(array $valid): array
    {
        return [
            'tanggal' => (string) $valid['Tanggal'],
            'jamMasuk' => (string) $valid['JamMasuk'],
            'jamKeluar' => is_string($valid['JamKeluar'] ?? null) ? $valid['JamKeluar'] : null,
            'keluarHariBerikutnya' => (bool) ($valid['KeluarHariBerikutnya'] ?? false),
            'alasan' => (string) $valid['Alasan'],
        ];
    }

    public function Swafoto(string $absensi, string $jenis, PenyimpanSwafoto $penyimpan): StreamedResponse
    {
        $a = Absensi::query()->where('Uuid', $absensi)->firstOrFail();
        $boleh = $this->IdOutletBoleh();
        abort_if($boleh !== null && ! in_array($a->IdOutlet, $boleh, true), 404);

        return $penyimpan->Unduh($jenis === 'masuk' ? $a->PathSwafotoMasuk : $a->PathSwafotoKeluar);
    }
}
