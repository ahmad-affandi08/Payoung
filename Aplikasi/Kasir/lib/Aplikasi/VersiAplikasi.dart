/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.24+38` = versi 1.0.24, build 38); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.24';
  static const int build = 38;

  /// Contoh `1.0.24+38`.
  static const String lengkap = '$versi+$build';
}
