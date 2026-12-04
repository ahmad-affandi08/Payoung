/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.20+34` = versi 1.0.20, build 34); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.20';
  static const int build = 34;

  /// Contoh `1.0.20+34`.
  static const String lengkap = '$versi+$build';
}
