import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Data/PenyimpanRahasia.dart';

/// D-346: secure storage tidak menghapus rahasia saat satu pembacaan gagal, dan pembacaan yang gagal sesaat diulang.
class _PenyimpanPalsu extends FlutterSecureStorage {
  _PenyimpanPalsu({required this.gagalSebanyak, this.nilai});

  int gagalSebanyak;
  final String? nilai;
  int panggilan = 0;

  @override
  Future<String?> read({
    required String key,
    AppleOptions? iOptions,
    AndroidOptions? aOptions,
    LinuxOptions? lOptions,
    WebOptions? webOptions,
    AppleOptions? mOptions,
    WindowsOptions? wOptions,
  }) async {
    panggilan++;
    if (gagalSebanyak > 0) {
      gagalSebanyak--;
      throw PlatformException(code: 'Keystore', message: 'Keystore sibuk');
    }
    return nilai;
  }
}

void main() {
  test('pembacaan yang gagal sesaat diulang sampai berhasil, token tetap terbaca', () async {
    final palsu = _PenyimpanPalsu(gagalSebanyak: 2, nilai: '12|rahasia');
    final rahasia = PenyimpanRahasiaAman(palsu, Duration.zero);

    expect(await rahasia.Baca(PenyimpanRahasia.kunciToken), '12|rahasia');
    expect(palsu.panggilan, 3);
  });

  test('gagal terus: dilempar setelah tiga percobaan, bukan diam-diam dianggap kosong', () async {
    final palsu = _PenyimpanPalsu(gagalSebanyak: 99);
    final rahasia = PenyimpanRahasiaAman(palsu, Duration.zero);

    await expectLater(rahasia.Baca(PenyimpanRahasia.kunciToken), throwsA(isA<PlatformException>()));
    expect(palsu.panggilan, PenyimpanRahasiaAman.percobaanBaca);
  });

  test('rahasia yang memang belum ada dibaca sebagai null tanpa percobaan ulang', () async {
    final palsu = _PenyimpanPalsu(gagalSebanyak: 0);
    final rahasia = PenyimpanRahasiaAman(palsu, Duration.zero);

    expect(await rahasia.Baca(PenyimpanRahasia.kunciToken), isNull);
    expect(palsu.panggilan, 1);
  });
}
