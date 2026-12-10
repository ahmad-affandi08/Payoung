<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Pembelian;

use App\Domain\Bersama\Laporan\JenisKolom;
use App\Domain\Bersama\Laporan\KolomLaporan;
use App\Domain\Bersama\Tabel\Data\DataPermintaanTabel;
use App\Domain\Pembelian\Aksi\HapusPemasok;
use App\Domain\Pembelian\Aksi\SimpanPemasok;
use App\Domain\Pembelian\Aksi\UbahStatusPemasok;
use App\Domain\Pembelian\Kueri\DaftarPemasok;
use App\Http\Permintaan\Kelola\Pembelian\SimpanPemasokPermintaan;
use App\Http\Respons\ResponsTabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Master pemasok (F-04 fase 1, `/kelola/pembelian/pemasok`, izin `pembelian.kelola`). */
final class PemasokKontroler extends DasarPembelianKontroler
{
    public function Daftar(Request $permintaan, DaftarPemasok $daftar): Response|JsonResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarPemasok::KOLOM_URUT, DaftarPemasok::URUT_BAWAAN, DaftarPemasok::KOLOM_SARING);

        return ResponsTabel::Kirim($permintaan, 'Kelola/Pembelian/Pemasok/Daftar', 'Pemasok', fn (): array => $daftar->AmbilTabel($tabel), fn (): array => [
            'Izin' => $this->AmbilIzinPembelian(),
        ]);
    }

    /** D-396: ekspor daftar pemasok sesuai filter & cari yang aktif (maks. batas ekspor laporan). */
    public function Ekspor(Request $permintaan, DaftarPemasok $daftar): SymfonyResponse
    {
        $tabel = DataPermintaanTabel::Dari($permintaan->query(), DaftarPemasok::KOLOM_URUT, DaftarPemasok::URUT_BAWAAN, DaftarPemasok::KOLOM_SARING);

        return $this->SajikanDaftarTabel(
            $permintaan,
            $tabel,
            fn (DataPermintaanTabel $t): array => $daftar->AmbilTabel($t),
            'Daftar Pemasok',
            'pemasok',
            [
                new KolomLaporan('Kode', JenisKolom::Teks, 16), new KolomLaporan('Nama pemasok', JenisKolom::Teks, 30), new KolomLaporan('Nama kontak', JenisKolom::Teks, 24),
                new KolomLaporan('No. HP', JenisKolom::Teks, 18), new KolomLaporan('Email', JenisKolom::Teks, 28), new KolomLaporan('Termin (hari)', JenisKolom::Bilangan),
                new KolomLaporan('PKP', JenisKolom::Teks, 12), new KolomLaporan('NPWP', JenisKolom::Teks, 24), new KolomLaporan('Status', JenisKolom::Teks, 14),
            ],
            fn (array $b): array => [$b['Kode'], $b['Nama'], $b['NamaKontak'] ?? '', $b['NoHp'] ?? '', $b['Email'] ?? '', $b['TerminHari'], $b['Pkp'] ? 'PKP' : 'Bukan PKP', $b['Npwp'] ?? '', $b['Aktif'] ? 'Aktif' : 'Nonaktif'],
        );
    }

    /** Halaman penuh "Tambah pemasok" (pola sama dengan Tambah produk); formulir tidak butuh opsi dari server. */
    public function Buat(): Response
    {
        return Inertia::render('Kelola/Pembelian/Pemasok/Buat');
    }

    public function Simpan(SimpanPemasokPermintaan $permintaan, SimpanPemasok $simpan): RedirectResponse
    {
        $pemasok = $simpan->Jalankan($permintaan->AmbilData($this->Pelaku()->Id));

        // "Simpan & tambah lagi": kembali ke formulir kosong untuk memasukkan pemasok berikutnya.
        $tujuan = $permintaan->boolean('TambahLagi') ? 'kelola.pembelian.pemasok.buat' : 'kelola.pembelian.pemasok.daftar';

        return to_route($tujuan)->with('Kilat', "Pemasok {$pemasok->Nama} ditambahkan.");
    }

    /**
     * Tambah pemasok dari dalam formulir lain (PO, belanja stok, konsinyasi), tanpa meninggalkan halaman. Aturan isian dan
     * Aksi sama dengan `Simpan`, hanya jawabannya JSON berisi pilihan pemasok untuk dipakai langsung di dropdown.
     */
    public function SimpanCepat(SimpanPemasokPermintaan $permintaan, SimpanPemasok $simpan): JsonResponse
    {
        $pemasok = $simpan->Jalankan($permintaan->AmbilData($this->Pelaku()->Id));

        return response()->json(['Data' => [
            'Uuid' => $pemasok->Uuid,
            'Kode' => $pemasok->Kode,
            'Nama' => $pemasok->Nama,
            'Pkp' => (bool) $pemasok->Pkp,
            'TerminHari' => (int) $pemasok->TerminHari,
            'Aktif' => true,
        ]], 201);
    }

    public function Perbarui(SimpanPemasokPermintaan $permintaan, string $pemasok, SimpanPemasok $simpan): RedirectResponse
    {
        $hasil = $simpan->Jalankan($permintaan->AmbilData($this->Pelaku()->Id), $this->CariPemasok($pemasok));

        return back()->with('Kilat', "Pemasok {$hasil->Nama} disimpan.");
    }

    public function UbahStatus(Request $permintaan, string $pemasok, UbahStatusPemasok $ubah): RedirectResponse
    {
        $aktif = $permintaan->boolean('Aktif');
        $hasil = $ubah->Jalankan($this->CariPemasok($pemasok), $aktif, $this->Pelaku()->Id);

        return back()->with('Kilat', $aktif ? "Pemasok {$hasil->Nama} diaktifkan." : "Pemasok {$hasil->Nama} dinonaktifkan. Tidak bisa dipilih di dokumen baru.");
    }

    public function Hapus(string $pemasok, HapusPemasok $hapus): RedirectResponse
    {
        $data = $this->CariPemasok($pemasok);
        $hapus->Jalankan($data, $this->Pelaku()->Id);

        return back()->with('Kilat', "Pemasok {$data->Nama} dihapus.");
    }
}
