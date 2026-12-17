import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Domain/Sesi/StafLokal.dart';

StafLokal _Staf({bool pemilik = false, List<String> izin = const []}) =>
    StafLokal(uuid: 'U', nama: 'Staf', pemilik: pemilik, izin: izin);

void main() {
  test('D-404 pemilih kasir: hanya pemilik, kasir, pelayan, dan salesman yang dipilih saat masuk', () {
    expect(_Staf(pemilik: true).CekBolehPakaiKasir(), isTrue);
    expect(_Staf(izin: ['penjualan.buat']).CekBolehPakaiKasir(), isTrue);
    expect(_Staf(izin: ['pesanan.meja.catat']).CekBolehPakaiKasir(), isTrue);
    expect(_Staf(izin: ['salesman.kunjungan']).CekBolehPakaiKasir(), isTrue);
    // Staf pembelian, gudang, atau akuntan punya izin lain dan tidak muncul di layar pilih kasir.
    expect(_Staf(izin: ['pembelian.kelola', 'persediaan.lihat']).CekBolehPakaiKasir(), isFalse);
    expect(_Staf().CekBolehPakaiKasir(), isFalse);
  });
}
