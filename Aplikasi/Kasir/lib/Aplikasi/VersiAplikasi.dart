/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.18+32` = versi 1.0.18, build 32); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.18';
  static const int build = 32;

  /// Contoh `1.0.18+32`.
  static const String lengkap = '$versi+$build';
}
