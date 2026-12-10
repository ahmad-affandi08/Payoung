import 'dart:convert';
import 'dart:typed_data';

import 'package:qr/qr.dart';

import 'DokumenStruk.dart';
import 'TataLetakStruk.dart';

/// Perintah ESC/POS yang dipakai (subset yang didukung hampir semua printer thermal 58/80 mm).
abstract final class PerintahEscPos {
  static const List<int> inisialisasi = [0x1B, 0x40];
  static const List<int> rataKiri = [0x1B, 0x61, 0x00];
  static const List<int> rataTengah = [0x1B, 0x61, 0x01];
  static const List<int> tebalNyala = [0x1B, 0x45, 0x01];
  static const List<int> tebalMati = [0x1B, 0x45, 0x00];
  static const List<int> ukuranNormal = [0x1D, 0x21, 0x00];
  static const List<int> ukuranGanda = [0x1D, 0x21, 0x11];

  /// `GS ! 0x01`: tinggi ganda, lebar biasa (D-362).
  static const List<int> ukuranTinggi = [0x1D, 0x21, 0x01];

  /// `ESC p 0 t1 t2`: pulsa laci kas di pin 2, 120 ms nyala, 240 ms jeda (D-390). Dulu 50 ms: terlalu singkat untuk
  /// pengunci laci murah, sehingga laci kadang terbuka kadang tidak.
  static const List<int> bukaLaci = [0x1B, 0x70, 0x00, 0x3C, 0x78];

  /// `DLE DC4 1 0 1`: pulsa laci seketika (pin 2, 100 ms). Perintah waktu-nyata dijalankan begitu diterima, tanpa
  /// menunggu isi cetakan, jadi tombol "Buka laci" tanpa cetak tetap jalan di printer yang menahan `ESC p` di buffer.
  /// Printer yang tidak mengenalnya mengabaikannya (semua bytenya karakter kendali).
  static const List<int> bukaLaciSeketika = [0x10, 0x14, 0x01, 0x00, 0x01];

  /// Baris kosong bawaan sebelum potong/sobek. Dulu 4 baris, terlalu panjang: `GS V 66 0` sendiri sudah mendorong
  /// kertas ke posisi pisau, jadi umpan tambahan hanya menambah kertas kosong.
  static const int umpanAkhirBawaan = 2;

  /// Umpan terbanyak yang bisa diatur (baris).
  static const int umpanAkhirMaksimal = 8;

  /// `ESC d n` (n baris kosong; dilewati bila 0) lalu `GS V 66 0`: dorong kertas ke pisau, potong sebagian.
  static List<int> PotongKertas([int umpan = umpanAkhirBawaan]) => [
    if (umpan > 0) ...[0x1B, 0x64, umpan.clamp(0, umpanAkhirMaksimal)],
    0x1D,
    0x56,
    0x42,
    0x00,
  ];

  static List<int> get potongKertas => PotongKertas();
  static const int barisBaru = 0x0A;
}

/// Mengubah [DokumenStruk] menjadi byte ESC/POS. Teks melewati [TataLetakStruk] (sudah ASCII & selebar kertas).
abstract final class PengodeEscPos {
  static Uint8List Kodekan(
    DokumenStruk dokumen,
    LebarKertas lebar, {
    int umpanAkhir = PerintahEscPos.umpanAkhirBawaan,
  }) {
    final keluaran = BytesBuilder(copy: false)..add(PerintahEscPos.inisialisasi);
    for (final baris in TataLetakStruk.Susun(dokumen, lebar)) {
      switch (baris) {
        case BarisCetakTeks(:final teks, :final tebal, :final besar, :final tinggi):
          final ukuran = besar ? PerintahEscPos.ukuranGanda : (tinggi ? PerintahEscPos.ukuranTinggi : null);
          if (tebal) keluaran.add(PerintahEscPos.tebalNyala);
          if (ukuran != null) keluaran.add(ukuran);
          keluaran
            ..add(ascii.encode(teks))
            ..addByte(PerintahEscPos.barisBaru);
          if (ukuran != null) keluaran.add(PerintahEscPos.ukuranNormal);
          if (tebal) keluaran.add(PerintahEscPos.tebalMati);
        case BarisCetakQr(:final data, :final ukuranModul):
          // Raster, bukan perintah QR bawaan `GS ( k`: printer thermal murah tidak mengenal perintah itu dan mencetak
          // isi QR sebagai teks (tautan struk digital tampil sebagai tulisan, bukan kode QR).
          keluaran
            ..add(PerintahEscPos.rataKiri)
            ..add(KodekanQrRaster(data, ukuranModul, lebar))
            ..addByte(PerintahEscPos.barisBaru);
        case BarisCetakGambar(:final gambar):
          keluaran
            ..add(PerintahEscPos.rataTengah)
            ..add(KodekanGambar(gambar, lebar))
            ..add(PerintahEscPos.rataKiri);
      }
    }
    if (dokumen.potong) {
      keluaran.add(PerintahEscPos.PotongKertas(umpanAkhir));
    }
    // D-390: laci dibuka setelah cetak selesai, bukan di awal. Di awal, pulsa laci berebut daya dengan kepala cetak
    // yang mulai mencetak logo & QR, jadi laci sering tidak terbuka pada printer beradaptor pas-pasan.
    if (dokumen.bukaLaci) {
      keluaran.add(PerintahEscPos.bukaLaci);
    }
    return keluaran.takeBytes();
  }

  /// Hanya pulsa laci (tombol "Buka laci" tanpa mencetak, D-390): pulsa seketika lalu `ESC p` untuk printer yang tidak
  /// mengenal perintah waktu-nyata. Tanpa `ESC @` di depan: reset printer bisa membuang perintah yang datang tepat
  /// sesudahnya. Printer yang mengenal keduanya membuka laci dua kali berturut-turut, tidak masalah.
  static Uint8List KodekanBukaLaci() =>
      Uint8List.fromList([...PerintahEscPos.bukaLaciSeketika, ...PerintahEscPos.bukaLaci]);

  /// QR sebagai gambar raster selebar kertas (QR di tengah, zona tenang 2 modul): jalan di semua printer ESC/POS
  /// yang bisa mencetak gambar `GS v 0`, termasuk yang tidak mengenal perintah QR bawaan. Ukuran modul mengecil
  /// otomatis bila QR terlalu lebar untuk kertas.
  static List<int> KodekanQrRaster(String data, int ukuranModul, LebarKertas lebar) {
    final qr = QrImage(QrCode.fromData(data: data, errorCorrectLevel: QrErrorCorrectLevel.M));
    final jumlah = qr.moduleCount;
    const zonaTenang = 2;
    final modulMaksimal = lebar.titik ~/ (jumlah + 2 * zonaTenang);
    final modulDiminta = ukuranModul.clamp(1, 16);
    final modul = modulMaksimal < 1 ? 1 : (modulDiminta > modulMaksimal ? modulMaksimal : modulDiminta);
    final sisi = (jumlah + 2 * zonaTenang) * modul;
    final lebarGambar = lebar.titik;
    final kiri = (lebarGambar - sisi) ~/ 2 < 0 ? 0 : (lebarGambar - sisi) ~/ 2;
    final titik = Uint8List(lebarGambar * sisi);
    for (var y = 0; y < sisi; y++) {
      final baris = y ~/ modul - zonaTenang;
      if (baris < 0 || baris >= jumlah) {
        continue;
      }
      for (var x = 0; x < sisi; x++) {
        final kolom = x ~/ modul - zonaTenang;
        if (kolom >= 0 && kolom < jumlah && qr.isDark(baris, kolom) && kiri + x < lebarGambar) {
          titik[y * lebarGambar + kiri + x] = 1;
        }
      }
    }
    return KodekanGambar(GambarMonokrom(lebarGambar, sisi, titik), lebar);
  }

  /// QR model 2, koreksi galat M: `GS ( k` fungsi 165 (model), 167 (ukuran), 169 (koreksi), 180 (simpan), 181 (cetak).
  static List<int> KodekanQr(String data, int ukuranModul) {
    final isi = utf8.encode(data);
    final panjang = isi.length + 3;
    return [
      ...[0x1D, 0x28, 0x6B, 0x04, 0x00, 0x31, 0x41, 0x32, 0x00],
      ...[0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x43, ukuranModul],
      ...[0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x45, 0x31],
      ...[0x1D, 0x28, 0x6B, panjang & 0xFF, panjang >> 8, 0x31, 0x50, 0x30, ...isi],
      ...[0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x51, 0x30],
    ];
  }

  /// Tinggi paling banyak (baris titik) dalam satu perintah `GS v 0`. Spesifikasi mengizinkan sampai 2047 baris lewat
  /// dua byte tinggi, tetapi banyak printer thermal murah hanya membaca byte rendah (atau menolak ≥ 256 baris): gambar
  /// jangkung seperti logo persegi 256 titik dianggap tinggi 0 dan seluruh datanya tercetak sebagai huruf acak di
  /// atas struk. Gambar lebih tinggi dipecah menjadi beberapa blok tersambung yang masing-masing aman di semua printer,
  /// dan blok yang kecil juga tidak membanjiri buffer printer.
  static const int barisMaksimalPerBlok = 120;

  /// Gambar raster `GS v 0` (mode normal): 1 bit per titik, bit tertinggi = titik paling kiri. Dipotong ke lebar kertas
  /// dan dipecah per [barisMaksimalPerBlok] baris (tinggi selalu muat satu byte, byte tinggi atas = 0).
  static List<int> KodekanGambar(GambarMonokrom gambar, LebarKertas lebar) {
    final lebarTitik = gambar.lebar > lebar.titik ? lebar.titik : gambar.lebar;
    final lebarByte = (lebarTitik + 7) ~/ 8;
    final keluaran = <int>[];
    for (var awal = 0; awal < gambar.tinggi; awal += barisMaksimalPerBlok) {
      final tinggiBlok = gambar.tinggi - awal < barisMaksimalPerBlok ? gambar.tinggi - awal : barisMaksimalPerBlok;
      final data = Uint8List(lebarByte * tinggiBlok);
      for (var y = 0; y < tinggiBlok; y++) {
        for (var x = 0; x < lebarTitik; x++) {
          if (gambar.titik[(awal + y) * gambar.lebar + x] == 1) {
            data[y * lebarByte + (x >> 3)] |= 0x80 >> (x & 7);
          }
        }
      }
      keluaran
        ..addAll([0x1D, 0x76, 0x30, 0x00])
        ..addAll([lebarByte & 0xFF, lebarByte >> 8, tinggiBlok & 0xFF, tinggiBlok >> 8])
        ..addAll(data);
    }
    return keluaran;
  }
}
