<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Kelola\Karyawan;

use App\Domain\Karyawan\Aksi\SimpanAturanGaji;
use App\Domain\Karyawan\Enum\TingkatRisikoJkk;
use App\Domain\Karyawan\Kueri\AturanGajiTenant;
use App\Domain\Karyawan\Kueri\TarifBpjsBerlaku;
use App\Http\Kontroler\Kelola\DasarKelolaKontroler;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aturan gaji usaha (D-380, `/kelola/karyawan/aturan-gaji`, izin `karyawan.gaji.kelola`): iuran BPJS Kesehatan &
 * Ketenagakerjaan di rekap gaji bulanan. Halaman menampilkan tarif yang berlaku hari ini supaya pemilik tahu angkanya.
 */
final class AturanGajiKontroler extends DasarKelolaKontroler
{
    public function Tampil(AturanGajiTenant $aturan, TarifBpjsBerlaku $tarif): Response
    {
        $nilai = $aturan->Ambil();

        return Inertia::render('Kelola/Karyawan/AturanGaji', [
            'Aturan' => $nilai,
            'OpsiRisiko' => array_map(fn (TingkatRisikoJkk $r): array => ['Nilai' => $r->value, 'Label' => $r->AmbilLabel()], TingkatRisikoJkk::cases()),
            'Tarif' => array_map(
                fn (TingkatRisikoJkk $r): array => ['Risiko' => $r->value, 'Tarif' => $tarif->Ambil(CarbonImmutable::now('Asia/Jakarta')->toDateString(), $r)],
                TingkatRisikoJkk::cases(),
            ),
        ]);
    }

    public function Simpan(Request $permintaan, SimpanAturanGaji $simpan): RedirectResponse
    {
        $data = $permintaan->validate([
            'BpjsKesehatanAktif' => ['required', 'boolean'],
            'BpjsKetenagakerjaanAktif' => ['required', 'boolean'],
            'IkutJht' => ['required', 'boolean'],
            'IkutJp' => ['required', 'boolean'],
            'TingkatRisikoJkk' => ['required', 'string', Rule::enum(TingkatRisikoJkk::class)],
        ], ['TingkatRisikoJkk.*' => 'Pilih tingkat risiko kerja untuk JKK.']);
        $simpan->Jalankan(
            (bool) $data['BpjsKesehatanAktif'],
            (bool) $data['BpjsKetenagakerjaanAktif'],
            (bool) $data['IkutJht'],
            (bool) $data['IkutJp'],
            TingkatRisikoJkk::from($data['TingkatRisikoJkk']),
            $this->Pelaku()->Id,
        );

        return back()->with('Kilat', 'Aturan gaji disimpan. Berlaku untuk draf rekap gaji berikutnya.');
    }
}
