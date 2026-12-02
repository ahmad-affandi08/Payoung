import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Rahasia perangkat (token perangkat, kunci PIN offline) di secure storage: Android Keystore, iOS Keychain, Windows
/// DPAPI (PRD §17.2.6, §25.2 no. 3). Tidak pernah ditulis ke basis data lokal atau log.
abstract class PenyimpanRahasia {
  static const String kunciToken = 'TokenPerangkat';
  static const String kunciPin = 'KunciPinOffline';

  /// K-7: kunci enkripsi basis data lokal. Tidak ikut [HapusSemua]: perangkat yang dicabut tetap menyimpan outbox yang
  /// belum terkirim untuk dikirim setelah aktivasi ulang, dan tanpa kunci ini outbox itu tidak terbaca lagi.
  static const String kunciBasisData = 'KunciBasisData';

  /// D-35 edisi Lisensi: alamat server toko sendiri (kosong = alamat bawaan build). Tidak ikut [HapusSemua]: outbox
  /// perangkat yang dicabut tetap harus terkirim ke server yang sama setelah aktivasi ulang.
  static const String kunciAlamatServer = 'AlamatServer';

  /// Kunci yang bertahan saat [HapusSemua].
  static const Set<String> kunciBertahan = {kunciBasisData, kunciAlamatServer};

  Future<String?> Baca(String kunci);

  Future<void> Tulis(String kunci, String nilai);

  /// Hapus semua rahasia kecuali [kunciBertahan].
  Future<void> HapusSemua();
}

class PenyimpanRahasiaAman implements PenyimpanRahasia {
  /// D-346: `resetOnError: false`. Bawaan pustaka menghapus SEMUA rahasia (token perangkat, kunci PIN, kunci basis
  /// data) begitu satu pembacaan Keystore gagal, padahal gagal sesaat itu biasa di HP Android murah (baru menyala,
  /// Keystore sibuk). Kini pembacaan yang gagal hanya melempar galat dan diulang, isinya tidak dibuang.
  PenyimpanRahasiaAman([FlutterSecureStorage? penyimpan, this.jedaUlang = const Duration(milliseconds: 300)])
    : _penyimpan = penyimpan ?? const FlutterSecureStorage(aOptions: AndroidOptions(resetOnError: false));

  final FlutterSecureStorage _penyimpan;

  /// Jeda dasar antar percobaan baca (dikali nomor percobaan).
  final Duration jedaUlang;

  static const int percobaanBaca = 3;

  @override
  Future<String?> Baca(String kunci) async {
    for (var percobaan = 1; ; percobaan++) {
      try {
        return await _penyimpan.read(key: kunci);
      } on PlatformException {
        if (percobaan >= percobaanBaca) {
          rethrow;
        }
        await Future<void>.delayed(jedaUlang * percobaan);
      }
    }
  }

  @override
  Future<void> Tulis(String kunci, String nilai) => _penyimpan.write(key: kunci, value: nilai);

  @override
  Future<void> HapusSemua() async {
    for (final kunci in (await _penyimpan.readAll()).keys) {
      if (!PenyimpanRahasia.kunciBertahan.contains(kunci)) {
        await _penyimpan.delete(key: kunci);
      }
    }
  }
}

/// Untuk test & pratinjau: rahasia di memori.
class PenyimpanRahasiaMemori implements PenyimpanRahasia {
  final Map<String, String> isi = {};

  @override
  Future<String?> Baca(String kunci) async => isi[kunci];

  @override
  Future<void> Tulis(String kunci, String nilai) async => isi[kunci] = nilai;

  @override
  Future<void> HapusSemua() async => isi.removeWhere((kunci, _) => !PenyimpanRahasia.kunciBertahan.contains(kunci));
}
