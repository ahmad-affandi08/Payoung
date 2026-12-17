@extends('Surel.TataLetak')

@section('Judul', 'Kode masuk portal mitra')
@section('Pratinjau', 'Kode masuk Anda berlaku '.$Menit.' menit.')

@section('Isi')
    <p style="margin:0 0 16px 0; font-family:'Lato',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif; font-size:16px; line-height:24px; color:#4f6567;">Halo {{ $Nama }},</p>

    <p style="margin:0 0 20px 0; font-family:'Lato',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif; font-size:16px; line-height:24px; color:#4f6567;">Masukkan kode ini di halaman masuk portal mitra Payoung.</p>

    @include('Surel.Komponen.Rincian', ['Baris' => [
        'Kode masuk' => $Kode,
        'Berlaku' => $Menit.' menit',
    ]])
@endsection

@section('CatatanKaki', 'Jangan berikan kode ini kepada siapa pun. Bila Anda tidak memintanya, abaikan email ini.')
