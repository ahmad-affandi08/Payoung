/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.15+29` = versi 1.0.15, build 29); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.15';
  static const int build = 29;

  /// Contoh `1.0.15+29`.
  static const String lengkap = '$versi+$build';
}
