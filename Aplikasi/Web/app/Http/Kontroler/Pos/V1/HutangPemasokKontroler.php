<?php

declare(strict_types=1);

namespace App\Http\Kontroler\Pos\V1;

use App\Domain\Pembelian\Kueri\HutangPemasokOutlet;
use App\Http\Kontroler\Kontroler;
use App\Http\Perantara\AutentikasiPerangkat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * D-422: `GET /api/pos/v1/hutang-pemasok` mengembalikan `{Pemasok: [{Uuid, Nama, SisaHutang}]}`, pemasok yang masih
 * berhutang di outlet perangkat, untuk pilihan pemasok pada kas keluar "Bayar hutang pemasok dari uang laci".
 */
final class HutangPemasokKontroler extends Kontroler
{
    public function Ambil(Request $permintaan, HutangPemasokOutlet $kueri): JsonResponse
    {
        $perangkat = AutentikasiPerangkat::AmbilPerangkat($permintaan);

        return response()->json(['Pemasok' => $kueri->Ambil($perangkat->IdOutlet)]);
    }
}
