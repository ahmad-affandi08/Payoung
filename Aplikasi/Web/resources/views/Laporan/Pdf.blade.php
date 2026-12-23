<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $NamaBerkas }}</title>
<style>
    @page { margin: 14mm 12mm 16mm 12mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #1f2933; }
    table { border-collapse: collapse; width: 100%; }
    .kop td { vertical-align: top; padding: 0 0 6px 0; border-bottom: 2px solid #1d4b4f; }
    h1 { font-size: 15pt; margin: 0; color: #1d4b4f; }
    .usaha { text-align: right; }
    .usaha b { font-size: 10.5pt; }
    .muted { color: #5b6770; }
    .info td { padding: 1px 0; vertical-align: top; }
    .info .label { width: 26%; color: #5b6770; font-weight: bold; }
    .ringkasan .nilai { text-align: right; font-weight: bold; }
    .ringkasan .label { text-align: right; color: #5b6770; font-weight: bold; padding-right: 8px; }
    .peringatan { border: 1px solid #b7791f; padding: 4px 6px; margin-top: 8px; color: #8a5a00; }
    .jejak { text-align: right; font-size: 7.5pt; color: #5b6770; margin: 6px 0 0 0; }
</style>
</head>
<body>
<table class="kop"><tr>
    <td><h1>{{ $Judul }}</h1></td>
    <td class="usaha">
        <b>{{ $NamaUsaha }}</b><br><span class="muted">{{ $Cakupan }}</span>
    </td>
    @if ($Logo)
        <td style="width: 60px; text-align: right"><img src="{{ $Logo }}" style="max-height: 40px; max-width: 80px"></td>
    @endif
</tr></table>

<table style="margin-top: 8px"><tr>
    <td style="width: 55%; vertical-align: top">
        <table class="info">
            @foreach ($Saringan as $s)
                <tr><td class="label">{{ $s['Label'] }}</td><td>{{ $s['Nilai'] }}</td></tr>
            @endforeach
        </table>
    </td>
    <td style="vertical-align: top">
        <table class="ringkasan">
            @foreach ($Ringkasan as $r)
                <tr><td class="label">{{ $r['Label'] }}</td><td class="nilai">{{ $r['Nilai'] }}</td></tr>
            @endforeach
        </table>
    </td>
</tr></table>

<p class="jejak">Dibuat {{ $DibuatPada }}@if ($DataTerakhir) | Data terakhir diperbarui {{ $DataTerakhir }}@endif</p>

@if ($Terpotong)
    <p class="peringatan">Menampilkan {{ number_format($MaksBaris, 0, ',', '.') }} baris pertama. Jumlah di kaki tetap menghitung semua baris. Untuk seluruh baris, unduh Excel atau CSV.</p>
@endif

{{-- Tabel datanya digambar langsung oleh PenulisPdfLaporan mulai dari penanda ini. --}}
<div class="mulai-tabel"></div>
</body>
</html>
