{{-- PDF slip gaji (D-450, bentuk D-460). Isi dan urutannya sama dengan `Komponen/Karyawan/LembarSlipGaji.tsx`: ubah keduanya bersama. --}}
@php
    use App\Domain\Bersama\Nilai\Uang;

    $rp = fn (string $nilai): string => Uang::Dari($nilai)->FormatRupiah();
    $ada = fn (string $nilai): bool => ! Uang::Dari($nilai)->BernilaiNol();
    $persen = fn (string $nilai): string => str_replace('.', ',', str_contains($nilai, '.') ? rtrim(rtrim($nilai, '0'), '.') : $nilai).'%';
    $durasi = fn (int $menit): string => trim((intdiv($menit, 60) > 0 ? intdiv($menit, 60).' jam ' : '').($menit % 60 > 0 ? ($menit % 60).' menit' : ''));
    $namaBpjs = ['Jht' => 'BPJS Jaminan Hari Tua', 'Jp' => 'BPJS Jaminan Pensiun'];
    $inisial = implode('', array_map(fn (string $k): string => mb_strtoupper(mb_substr($k, 0, 1)), array_slice(preg_split('/\s+/', trim((string) $Usaha['Nama']), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2)));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Slip gaji</title>
<style>
    @font-face { font-family: 'Lato'; font-weight: normal; src: url('{{ resource_path('fonts/Lato-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Lato'; font-weight: bold; src: url('{{ resource_path('fonts/Lato-Bold.ttf') }}') format('truetype'); }
    @page { margin: 56px 60px 116px 60px; }
    body { font-family: 'Lato', 'DejaVu Sans', sans-serif; font-size: 15px; line-height: 1.3; color: #111; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: middle; padding: 0; }
    p { margin: 0; }
    .slip + .slip { page-break-before: always; }
    .redup { color: #555; }
    .kecil { font-size: 12.5px; }
    .kanan { text-align: right; white-space: nowrap; }
    .tebal { font-weight: bold; }
    .tanda { border: 1.5px solid #111; text-align: center; font-weight: bold; padding: 6px; margin-bottom: 18px; }
    .kop td { border-bottom: 1.5px solid #111; padding-bottom: 20px; }
    .inisial { width: 44px; height: 44px; line-height: 28px; border-radius: 22px; background: #111; color: #fff; text-align: center; font-weight: bold; font-size: 17px; }
    .data { margin: 22px 0 26px 0; }
    .data td { padding: 3px 0; vertical-align: top; }
    .rincian { table-layout: fixed; }
    .rincian th { text-align: left; padding: 0 0 9px 0; border-bottom: 1.5px solid #111; }
    .rincian th.kanan { text-align: right; }
    .rincian td { height: 44px; padding: 6px 0; border-bottom: 1px solid #ddd; }
    .rincian .sela, .rincian .kosong { border-bottom: 0; }
    .rincian .akhir td { border-bottom: 1px solid #111; }
    .rincian .jumlah td, .rincian .akhir .sela { border-bottom: 0; }
    .rincian .jumlah td { font-weight: bold; height: 26px; }
    .bersih { margin: 22px 0 22px 0; }
    .bersih td { border-top: 1.5px solid #111; border-bottom: 1.5px solid #111; padding: 16px 0; }
    .lain td { padding: 4px 0; }
    .kaki { position: fixed; bottom: -68px; left: 0; right: 0; height: 50px; border-top: 1px solid #ccc; padding-top: 12px; font-size: 13px; color: #555; }
</style>
</head>
<body>
<div class="kaki">
    <p>Slip ini dibuat otomatis oleh sistem dan tidak memerlukan tanda tangan.</p>
    <p>Isi slip ini rahasia. Ada yang tidak sesuai? Hubungi pengelola usaha Anda.</p>
</div>
@foreach ($Baris as $b)
    @php
        $harian = $b['UpahHarian'] !== null && $b['HariMasuk'] !== null;
        $pendapatan = [[
            $harian ? 'Upah harian' : 'Gaji pokok',
            $harian ? "{$b['HariMasuk']} hari × {$rp($b['UpahHarian'])}" : ($b['HariProrata'] !== null ? "Prorata {$b['HariProrata']} hari" : ''),
            $rp($b['GajiPokok']),
        ]];
        foreach ($b['RincianTunjangan'] as $t) {
            $pendapatan[] = [$t['Nama'], match (true) {
                $t['Dasar'] === 'PerHariMasuk' => ($t['Hari'] ?? 0).' hari × '.$rp($t['Nilai']),
                $t['Hari'] !== null => "Prorata {$t['Hari']} hari",
                default => '',
            }, $rp($t['Jumlah'])];
        }
        if ($ada($b['Komisi'])) $pendapatan[] = ['Komisi', '', $rp($b['Komisi'])];
        if ($ada($b['Tambahan'])) $pendapatan[] = ['Tambahan', '', $rp($b['Tambahan'])];
        if ($ada($b['Lembur'])) $pendapatan[] = ['Lembur', $durasi($b['LemburMenit']), $rp($b['Lembur'])];

        $potongan = [];
        if ($ada($b['PotonganKasbon'])) $potongan[] = ['Cicilan kasbon', '', $rp($b['PotonganKasbon'])];
        if ($ada($b['PotonganTerlambat'])) $potongan[] = ['Terlambat', "{$b['TerlambatMenit']} menit", $rp($b['PotonganTerlambat'])];
        if ($ada($b['PotonganTidakMasuk'])) $potongan[] = ['Tidak masuk', "{$b['HariTidakMasuk']} hari", $rp($b['PotonganTidakMasuk'])];
        if ($ada($b['PotonganLain'])) $potongan[] = ['Potongan lain', '', $rp($b['PotonganLain'])];
        foreach ($b['RincianBpjs'] as $r) {
            if ($r['Program'] === 'DitanggungUsaha') {
                $potongan[] = ['Kekurangan BPJS', 'Ditanggung usaha', '− '.$rp($r['PemberiKerja'])];
            } elseif ($ada($r['Pekerja'])) {
                $potongan[] = [$namaBpjs[$r['Program']] ?? \App\Domain\Karyawan\Enum\ProgramBpjs::from($r['Program'])->AmbilLabel(), $persen($r['PersenPekerja']), $rp($r['Pekerja'])];
            }
        }
        if ($potongan === []) $potongan[] = ['Tidak ada potongan', '', ''];

        $kiri = array_filter([
            ['Nama', $b['Nama']],
            $b['Jabatan'] ? ['Jabatan', $b['Jabatan']] : null,
            $Rekap['TanggalBayar'] ? ['Tanggal bayar', \Carbon\CarbonImmutable::parse($Rekap['TanggalBayar'])->locale('id')->translatedFormat('j F Y')] : null,
        ]);
        $kanan = array_filter([
            $b['HariMasuk'] !== null ? ['Hari masuk', "{$b['HariMasuk']} hari"] : null,
            $b['LemburMenit'] > 0 ? ['Lembur', $durasi($b['LemburMenit'])] : null,
            $b['TerlambatMenit'] > 0 ? ['Terlambat', $durasi($b['TerlambatMenit'])] : null,
            $b['HariTidakMasuk'] > 0 ? ['Tidak masuk', "{$b['HariTidakMasuk']} hari"] : null,
        ]);
        $kop = $Kop[$b['UuidKaryawan']] ?? ['Alamat' => null, 'Logo' => null];
    @endphp
    <div class="slip">
        @if ($Rekap['Status'] !== 'Dibayar')
            <p class="tanda">{{ $Rekap['Status'] === 'Disetujui' ? 'DISETUJUI, BELUM DIBAYAR' : 'DRAF, BELUM DIBAYAR' }}</p>
        @endif
        <table class="kop"><tr>
            <td style="width: 1px; padding-right: 14px">
                @if ($kop['Logo'])
                    <img src="{{ $kop['Logo'] }}" alt="" style="max-height: 44px; max-width: 130px">
                @else
                    <div class="inisial">{{ $inisial }}</div>
                @endif
            </td>
            <td>
                <p class="tebal" style="font-size: 18px">{{ $Usaha['Nama'] }}</p>
                @if ($kop['Alamat'])<p class="redup kecil">{{ $kop['Alamat'] }}</p>@endif
                @if ($Usaha['Npwp'])<p class="redup kecil">NPWP {{ $Usaha['Npwp'] }}</p>@endif
            </td>
            <td class="kanan" style="padding-left: 24px">
                <p class="tebal" style="font-size: 28px; line-height: 1.1">Slip gaji</p>
                <p class="redup">Periode {{ $b['LabelPeriode'] }}</p>
            </td>
        </tr></table>

        <table class="data"><tr>
            @foreach ([$kiri, $kanan] as $i => $daftar)
                <td style="width: {{ $i === 0 ? '52.5%' : '47.5%' }}; padding: 0"><table>
                    @foreach ($daftar as [$label, $isi])
                        <tr><td class="redup" style="width: 116px">{{ $label }}</td><td class="tebal">{{ $isi }}</td></tr>
                    @endforeach
                </table></td>
            @endforeach
        </tr></table>

        <table class="rincian">
            <tr>
                <th style="width: 28.5%">Pendapatan</th><th class="kanan" style="width: 19%">Jumlah</th>
                <td class="sela" style="width: 5%; height: auto; padding: 0"></td>
                <th style="width: 28.5%">Potongan</th><th class="kanan" style="width: 19%">Jumlah</th>
            </tr>
            @for ($i = 0, $n = max(count($pendapatan), count($potongan)); $i < $n; $i++)
                <tr{!! $i === $n - 1 ? ' class="akhir"' : '' !!}>
                    @foreach ([$pendapatan[$i] ?? null, $potongan[$i] ?? null] as $sisi => $r)
                        @if ($sisi === 1)<td class="sela"></td>@endif
                        @if ($r === null)
                            <td class="kosong" colspan="2"></td>
                        @else
                            <td>{{ $r[0] }}@if ($r[1] !== '')<br><span class="redup kecil">{{ $r[1] }}</span>@endif</td>
                            <td class="kanan">{{ $r[2] }}</td>
                        @endif
                    @endforeach
                </tr>
            @endfor
            <tr class="jumlah">
                <td>Jumlah pendapatan</td><td class="kanan">{{ $rp($b['Kotor']) }}</td>
                <td class="sela"></td>
                <td>Jumlah potongan</td><td class="kanan">{{ Uang::Dari($b['Kotor'])->Kurangi(Uang::Dari($b['Bersih']))->FormatRupiah() }}</td>
            </tr>
        </table>

        <table class="bersih"><tr>
            <td>
                <p class="tebal" style="font-size: 17px">Gaji bersih diterima</p>
                <p class="redup" style="font-size: 14px">{{ \App\Domain\Bersama\Nilai\Terbilang::Rupiah(Uang::Dari($b['Bersih'])) }}</p>
            </td>
            <td class="kanan tebal" style="font-size: 32px; line-height: 1; padding-left: 16px">{{ $rp($b['Bersih']) }}</td>
        </tr></table>

        <table class="lain">
            @if ($ada($b['BpjsPemberiKerja']))<tr><td class="redup">Iuran BPJS yang dibayar usaha untuk Anda, di luar gaji</td><td class="kanan tebal">{{ $rp($b['BpjsPemberiKerja']) }}</td></tr>@endif
            @if ($ada($b['SisaKasbon']))<tr><td class="redup">Sisa kasbon saat slip dicetak</td><td class="kanan tebal">{{ $rp($b['SisaKasbon']) }}</td></tr>@endif
            @if ($b['Catatan'])<tr><td class="redup" colspan="2">Catatan: {{ $b['Catatan'] }}</td></tr>@endif
        </table>
    </div>
@endforeach
</body>
</html>
