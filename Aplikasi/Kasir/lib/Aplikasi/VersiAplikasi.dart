/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.35+49` = versi 1.0.35, build 49); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.35';
  static const int build = 49;

  /// Contoh `1.0.27+41`.
  static const String lengkap = '$versi+$build';
}
