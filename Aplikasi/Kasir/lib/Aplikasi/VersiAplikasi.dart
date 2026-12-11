/// Versi aplikasi Kasir yang tampil di Pengaturan › Perangkat dan dikirim ke server (`X-Versi-Aplikasi`). Satu sumber
/// dengan `version:` di `pubspec.yaml` (`1.0.39+53` = versi 1.0.39, build 53); test `VersiAplikasi_test` menjaganya
/// supaya keduanya tidak menyimpang.
abstract final class VersiAplikasi {
  static const String versi = '1.0.39';
  static const int build = 53;

  /// Contoh `1.0.27+41`.
  static const String lengkap = '$versi+$build';
}
