/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.21+35` = versi 1.0.21, build 35); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.21';
  static const int build = 35;

  /// Contoh `1.0.21+35`.
  static const String lengkap = '$versi+$build';
}
