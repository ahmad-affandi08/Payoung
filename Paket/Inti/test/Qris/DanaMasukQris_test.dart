import 'package:inti/Inti.dart';
import 'package:test/test.dart';

/// BR-08.9, D-355: dana masuk QRIS statis dikenali dari notifikasi aplikasi bank di perangkat kasir.
void main() {
  group('PengenalDanaMasuk.UraiNominal', () {
    test('format rupiah umum dikenali sebagai dana masuk', () {
      expect(PengenalDanaMasuk.UraiNominal('Dana masuk', 'Pembayaran QRIS Rp 25.000 diterima')?.KeString(), '25000.00');
      expect(PengenalDanaMasuk.UraiNominal('QRIS', 'Anda menerima Rp25.000,00 dari BUDI')?.KeString(), '25000.00');
      expect(PengenalDanaMasuk.UraiNominal('Transaksi berhasil', 'IDR 1,250,500.00')?.KeString(), '1250500.00');
      expect(PengenalDanaMasuk.UraiNominal('Pembayaran berhasil', 'Rp. 1.250.500,-')?.KeString(), '1250500.00');
    });

    test('uang keluar, gagal, atau tanpa kata dana masuk bukan dana masuk', () {
      expect(PengenalDanaMasuk.UraiNominal('Transfer ke BUDI', 'Rp 25.000 berhasil'), isNull);
      expect(PengenalDanaMasuk.UraiNominal('Pembayaran gagal', 'QRIS Rp 25.000'), isNull);
      expect(PengenalDanaMasuk.UraiNominal('Promo', 'Diskon Rp 25.000 untuk Anda'), isNull);
      expect(PengenalDanaMasuk.UraiNominal('Dana masuk', 'Cek saldo Anda'), isNull);
    });
  });

  group('PengenalDanaMasuk.Cocokkan', () {
    final qrisTampil = DateTime(2026, 12, 4, 10);
    NotifikasiBank Notif(String teks, DateTime waktu) =>
        NotifikasiBank(paket: 'id.bank.merchant', judul: 'Dana masuk', teks: teks, waktu: waktu);

    test('hanya nominal persis yang datang sejak QRIS ditampilkan dan belum terpakai', () {
      final cocok = Notif('QRIS Rp 25.000 diterima', qrisTampil.add(const Duration(seconds: 20)));
      final lama = Notif('QRIS Rp 25.000 diterima', qrisTampil.subtract(const Duration(minutes: 3)));
      final beda = Notif('QRIS Rp 25.500 diterima', qrisTampil.add(const Duration(seconds: 30)));
      final daftar = [lama, cocok, beda];

      expect(PengenalDanaMasuk.Cocokkan(nominal: Uang.DariBulat(25000), sejak: qrisTampil, daftar: daftar), [cocok]);
      expect(
        PengenalDanaMasuk.Cocokkan(
          nominal: Uang.DariBulat(25000),
          sejak: qrisTampil,
          daftar: daftar,
          terpakai: {cocok.kunci},
        ),
        isEmpty,
      );
    });

    test('dua dana bernominal sama: keduanya kandidat, yang terbaru di depan', () {
      final pertama = Notif('QRIS Rp 25.000 diterima', qrisTampil.add(const Duration(seconds: 10)));
      final kedua = Notif('QRIS Rp 25.000 diterima', qrisTampil.add(const Duration(seconds: 40)));

      expect(PengenalDanaMasuk.Cocokkan(nominal: Uang.DariBulat(25000), sejak: qrisTampil, daftar: [pertama, kedua]), [
        kedua,
        pertama,
      ]);
    });
  });
}
