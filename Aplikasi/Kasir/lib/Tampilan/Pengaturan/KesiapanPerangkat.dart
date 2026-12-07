import 'package:flutter/material.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../../Aplikasi/Penyedia.dart';
import '../LayarStatusSinkron.dart';
import 'BarisPengaturan.dart';

/// Satu butir daftar periksa kesiapan perangkat: [nada] Sukses = beres, Peringatan = perlu dicek, Netral = belum
/// diketahui.
typedef ButirKesiapan = ({String judul, String keterangan, NadaStatus nada});

/// Server dianggap lambat bila pemeriksaan konfigurasi memakan lebih dari ini (milidetik).
const int batasResponsLambatMs = 2000;

/// Ringkasan kesiapan perangkat untuk Pengaturan › Perangkat ini, kotak "perlu dicek", dan lencana kategori (D-301, D-367). Murni: semua masukan
/// diberikan pemanggil sehingga mudah diuji tanpa basis data.
List<ButirKesiapan> SusunKesiapanPerangkat({
  required StatusKoneksi koneksi,
  required int tertunda,
  required StatusPrinter printer,
  required int? selisihJamDetik,
  required DateTime? dataDiperbarui,
  required DateTime sekarang,
  int? responsServerMs,
}) {
  return [
    switch (koneksi) {
      StatusKoneksi.Online => (judul: 'Tersambung ke server', keterangan: 'Online', nada: NadaStatus.Sukses),
      StatusKoneksi.Offline => (
        judul: 'Tidak tersambung ke server',
        keterangan: 'Data aman di perangkat dan dikirim otomatis saat online.',
        nada: NadaStatus.Peringatan,
      ),
      StatusKoneksi.BelumDiketahui => (
        judul: 'Koneksi belum diperiksa',
        keterangan: 'Status muncul setelah perangkat mencoba menghubungi server.',
        nada: NadaStatus.Netral,
      ),
    },
    if (koneksi == StatusKoneksi.Online && responsServerMs != null)
      responsServerMs > batasResponsLambatMs
          ? (
              judul: 'Server lambat menjawab',
              keterangan:
                  'Menjawab dalam ${(responsServerMs / 1000).toStringAsFixed(1).replaceAll('.', ',')} detik. Cek sinyal atau Wi-Fi.',
              nada: NadaStatus.Peringatan,
            )
          : (
              judul: 'Server cepat menjawab',
              keterangan: 'Menjawab dalam $responsServerMs ms.',
              nada: NadaStatus.Sukses,
            ),
    tertunda == 0
        ? (judul: 'Semua data sudah terkirim', keterangan: 'Tidak ada transaksi tertunda.', nada: NadaStatus.Sukses)
        : (
            judul: '$tertunda data belum terkirim',
            keterangan: 'Dikirim otomatis saat online. Lihat menu Sinkron.',
            nada: NadaStatus.Peringatan,
          ),
    switch (printer.keadaan) {
      KeadaanPrinter.BelumDiatur => (
        judul: 'Printer struk belum diatur',
        keterangan: 'Atur di kategori Printer & struk.',
        nada: NadaStatus.Peringatan,
      ),
      KeadaanPrinter.Gagal => (
        judul: 'Printer struk bermasalah',
        keterangan: printer.pesan ?? 'Cetak terakhir gagal. Periksa sambungan printer.',
        nada: NadaStatus.Peringatan,
      ),
      KeadaanPrinter.Mencetak || KeadaanPrinter.Siap => (
        judul: 'Printer struk siap',
        keterangan: printer.profil?.nama ?? 'Printer kasir',
        nada: NadaStatus.Sukses,
      ),
    },
    if (selisihJamDetik != null && selisihJamDetik.abs() > LayarStatusSinkron.batasSelisihJamDetik)
      (
        judul: 'Jam perangkat tidak tepat',
        keterangan:
            'Jam ${selisihJamDetik > 0 ? 'lebih cepat' : 'lebih lambat'} ${(selisihJamDetik.abs() / 60).round()} menit dari server.',
        nada: NadaStatus.Peringatan,
      )
    else if (selisihJamDetik != null)
      (
        judul: 'Jam perangkat tepat',
        keterangan: 'Selisih ${selisihJamDetik.abs()} detik dari server.',
        nada: NadaStatus.Sukses,
      ),
    if (dataDiperbarui != null && sekarang.difference(dataDiperbarui) > LayarStatusSinkron.batasDataLama)
      (
        judul: 'Data kasir sudah lama',
        keterangan: 'Perbarui data kasir agar harga dan promo terbaru dipakai.',
        nada: NadaStatus.Peringatan,
      ),
  ];
}

/// Kelompok Kesiapan di Pengaturan › Perangkat ini (D-367, dulu panel kanan D-301): satu baris per butir daftar
/// periksa, ikon dan teks status selalu tampil bersama.
class KelompokKesiapanPerangkat extends StatelessWidget {
  const KelompokKesiapanPerangkat({super.key, required this.butir});

  final List<ButirKesiapan> butir;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    return KelompokPengaturan(
      judul: 'Kesiapan',
      anak: [
        for (final b in butir)
          BarisPengaturan(
            judul: b.judul,
            keterangan: b.keterangan,
            kontrol: Icon(
              switch (b.nada) {
                NadaStatus.Sukses => Icons.check_circle,
                NadaStatus.Peringatan => Icons.error,
                _ => Icons.radio_button_unchecked,
              },
              color: switch (b.nada) {
                NadaStatus.Sukses => warna.sukses,
                NadaStatus.Peringatan => warna.peringatan,
                _ => warna.teksSekunder,
              },
            ),
          ),
      ],
    );
  }
}
