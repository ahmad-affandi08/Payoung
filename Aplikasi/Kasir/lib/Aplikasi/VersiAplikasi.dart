/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.28+42` = versi 1.0.28, build 42); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.28';
  static const int build = 42;

  /// Contoh `1.0.27+41`.
  static const String lengkap = '$versi+$build';
}
