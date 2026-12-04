/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.17+31` = versi 1.0.17, build 31); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.17';
  static const int build = 31;

  /// Contoh `1.0.17+31`.
  static const String lengkap = '$versi+$build';
}
