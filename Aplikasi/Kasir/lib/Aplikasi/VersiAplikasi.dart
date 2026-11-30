/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.14+28` = versi 1.0.14, build 28); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.14';
  static const int build = 28;

  /// Contoh `1.0.14+28`.
  static const String lengkap = '$versi+$build';
}
