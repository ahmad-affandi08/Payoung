/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.22+36` = versi 1.0.21, build 35); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.22';
  static const int build = 36;

  /// Contoh `1.0.22+36`.
  static const String lengkap = '$versi+$build';
}
