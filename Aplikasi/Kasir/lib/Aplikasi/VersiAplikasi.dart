/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.23+37` = versi 1.0.21, build 35); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.23';
  static const int build = 37;

  /// Contoh `1.0.23+37`.
  static const String lengkap = '$versi+$build';
}
