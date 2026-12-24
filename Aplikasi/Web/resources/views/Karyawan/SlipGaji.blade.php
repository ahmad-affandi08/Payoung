{{-- PDF slip gaji (D-450). Isi dan urutannya sama dengan `Komponen/Karyawan/LembarSlipGaji.tsx`: ubah keduanya bersama. --}}
@php
    $rp = fn (string $nilai): string => \App\Domain\Bersama\Nilai\Uang::Dari($nilai)->FormatRupiah();
    $ada = fn (string $nilai): bool => ! \App\Domain\Bersama\Nilai\Uang::Dari($nilai)->BernilaiNol();
    $persen = fn (string $nilai): string => str_replace('.', ',', str_contains($nilai, '.') ? rtrim(rtrim($nilai, '0'), '.') : $nilai).'%';
    $durasi = fn (int $menit): string => trim((intdiv($menit, 60) > 0 ? intdiv($menit, 60).' jam ' : '').($menit % 60 > 0 ? ($menit % 60).' menit' : ''));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Slip gaji</title>
<style>
    @page { margin: 16mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1f2933; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: top; padding: 0; }
    p { margin: 0; }
    .slip + .slip { page-break-before: always; }
    .tanda { border: 1.5px solid #8a5a00; color: #8a5a00; text-align: center; font-weight: bold; padding: 6px; margin-bottom: 14px; }
    .kop td { border-bottom: 2px solid #1d4b4f; padding-bottom: 10px; }
    .besar { font-size: 13pt; font-weight: bold; color: #1d4b4f; }
    .redup { color: #5b6770; }
    .kanan { text-align: right; }
    .orang { margin: 14px 0; }
    .rincian td { padding: 3px 0; }
    .rincian .nilai { text-align: right; white-space: nowrap; }
    .rincian .judul { font-weight: bold; color: #5b6770; }
    .rincian .jumlah td { border-top: 1px solid #d9dee2; font-weight: bold; }
    .bersih { margin: 16px 0 10px 0; }
    .bersih td { border-top: 1.5px solid #1f2933; border-bottom: 1.5px solid #1f2933; padding: 8px 0; font-size: 12pt; font-weight: bold; }
    .ttd { margin-top: 30px; text-align: center; }
    .ttd .garis { border-top: 1px solid #5b6770; padding-top: 4px; }
</style>
</head>
<body>
@foreach ($Baris as $b)
    @php
        $pendapatan = [[
            $b['UpahHarian'] !== null && $b['HariMasuk'] !== null
                ? "Upah harian ({$b['HariMasuk']} hari × {$rp($b['UpahHarian'])})"
                : ($b['HariProrata'] !== null ? "Gaji pokok (prorata {$b['HariProrata']} hari)" : 'Gaji pokok'),
            $rp($b['GajiPokok']),
        ]];
        foreach ($b['RincianTunjangan'] as $t) {
            $pendapatan[] = [$t['Nama'].match (true) {
                $t['Dasar'] === 'PerHariMasuk' => ' ('.($t['Hari'] ?? 0).' hari × '.$rp($t['Nilai']).')',
                $t['Hari'] !== null => " (prorata {$t['Hari']} hari)",
                default => '',
            }, $rp($t['Jumlah'])];
        }
        if ($ada($b['Komisi'])) $pendapatan[] = ['Komisi', $rp($b['Komisi'])];
        if ($ada($b['Tambahan'])) $pendapatan[] = ['Tambahan (tunjangan)', $rp($b['Tambahan'])];
        if ($ada($b['Lembur'])) $pendapatan[] = ['Lembur'.($b['LemburMenit'] > 0 ? " ({$durasi($b['LemburMenit'])})" : ''), $rp($b['Lembur'])];

        $potongan = [['Potongan kasbon', '− '.$rp($b['PotonganKasbon'])]];
        if ($ada($b['PotonganTerlambat'])) $potongan[] = ["Terlambat ({$b['TerlambatMenit']} menit)", '− '.$rp($b['PotonganTerlambat'])];
        if ($ada($b['PotonganTidakMasuk'])) $potongan[] = ["Tidak masuk ({$b['HariTidakMasuk']} hari)", '− '.$rp($b['PotonganTidakMasuk'])];
        if ($ada($b['PotonganLain'])) $potongan[] = ['Potongan lain', '− '.$rp($b['PotonganLain'])];
        foreach ($b['RincianBpjs'] as $r) {
            if ($r['Program'] === 'DitanggungUsaha') {
                $potongan[] = ['Kekurangan BPJS ditanggung usaha', $rp($r['PemberiKerja'])];
            } elseif ($ada($r['Pekerja'])) {
                $potongan[] = [\App\Domain\Karyawan\Enum\ProgramBpjs::from($r['Program'])->AmbilLabel().' ('.$persen($r['PersenPekerja']).')', '− '.$rp($r['Pekerja'])];
            }
        }
    @endphp
    <div class="slip">
        @if ($Rekap['Status'] !== 'Dibayar')
            <p class="tanda">{{ $Rekap['Status'] === 'Disetujui' ? 'DISETUJUI, BELUM DIBAYAR' : 'DRAF, BELUM DIBAYAR' }}</p>
        @endif
        <table class="kop"><tr>
            <td>
                <p class="besar">{{ $Usaha['Nama'] }}</p>
                @if ($Usaha['Npwp'])<p class="redup">NPWP {{ $Usaha['Npwp'] }}</p>@endif
            </td>
            <td class="kanan">
                <p class="besar">Slip Gaji</p>
                <p>Periode {{ $b['LabelPeriode'] }}</p>
                @if ($Rekap['TanggalBayar'])<p>Dibayar {{ \App\Domain\Bersama\Laporan\NamaBerkasUnduhan::Tanggal(\Carbon\CarbonImmutable::parse($Rekap['TanggalBayar'])) }}</p>@endif
            </td>
        </tr></table>

        <div class="orang">
            <p><b>{{ $b['Nama'] }}</b></p>
            @if ($b['Jabatan'])<p class="redup">{{ $b['Jabatan'] }}</p>@endif
            @if ($b['HariMasuk'] !== null)<p class="redup">Hari masuk: {{ $b['HariMasuk'] }} hari</p>@endif
        </div>

        <table><tr>
            <td style="width: 48%">
                <table class="rincian">
                    <tr><td class="judul" colspan="2">Pendapatan</td></tr>
                    @foreach ($pendapatan as [$label, $nilai])
                        <tr><td>{{ $label }}</td><td class="nilai">{{ $nilai }}</td></tr>
                    @endforeach
                    <tr class="jumlah"><td>Gaji kotor</td><td class="nilai">{{ $rp($b['Kotor']) }}</td></tr>
                </table>
            </td>
            <td style="width: 4%"></td>
            <td style="width: 48%">
                <table class="rincian">
                    <tr><td class="judul" colspan="2">Potongan</td></tr>
                    @foreach ($potongan as [$label, $nilai])
                        <tr><td>{{ $label }}</td><td class="nilai">{{ $nilai }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr></table>

        <table class="bersih"><tr><td>Gaji bersih diterima</td><td class="kanan">{{ $rp($b['Bersih']) }}</td></tr></table>

        @if ($ada($b['BpjsPemberiKerja']))<p class="redup">Iuran BPJS yang dibayar usaha untuk Anda: {{ $rp($b['BpjsPemberiKerja']) }}</p>@endif
        @if ($b['Catatan'])<p class="redup">Catatan: {{ $b['Catatan'] }}</p>@endif
        @if ($ada($b['SisaKasbon']))<p class="redup">Sisa kasbon saat slip dicetak: {{ $rp($b['SisaKasbon']) }}</p>@endif

        <table class="ttd">
            <tr><td style="width: 45%; height: 70px">Dibayar oleh</td><td style="width: 10%"></td><td style="width: 45%">Diterima oleh</td></tr>
            <tr><td class="garis">&nbsp;</td><td></td><td class="garis">{{ $b['Nama'] }}</td></tr>
        </table>
    </div>
@endforeach
</body>
</html>
