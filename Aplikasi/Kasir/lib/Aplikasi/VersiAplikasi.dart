/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.34+48` = versi 1.0.34, build 48); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.34';
  static const int build = 48;

  /// Contoh `1.0.27+41`.
  static const String lengkap = '$versi+$build';
}
