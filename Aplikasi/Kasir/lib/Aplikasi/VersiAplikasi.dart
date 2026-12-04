/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.19+33` = versi 1.0.19, build 33); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.19';
  static const int build = 33;

  /// Contoh `1.0.19+33`.
  static const String lengkap = '$versi+$build';
}
