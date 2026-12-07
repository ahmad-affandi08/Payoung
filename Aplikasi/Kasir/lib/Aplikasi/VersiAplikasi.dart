/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.25+39` = versi 1.0.25, build 39); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.25';
  static const int build = 39;

  /// Contoh `1.0.25+39`.
  static const String lengkap = '$versi+$build';
}
