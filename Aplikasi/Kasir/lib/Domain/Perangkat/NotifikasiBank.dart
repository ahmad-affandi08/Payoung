import 'package:inti/Inti.dart';

/// Aplikasi yang memunculkan notifikasi di perangkat kasir, untuk dipilih sebagai aplikasi bank (BR-08.9, D-355).
class AplikasiNotifikasi {
  const AplikasiNotifikasi({required this.paket, required this.nama});

  final String paket;
  final String nama;
}

/// Sumber notifikasi aplikasi bank di perangkat kasir (BR-08.9, D-355). Hanya Android yang bisa membaca notifikasi
/// aplikasi lain; di platform lain [CekDidukung] false dan semua yang lain tidak berbuat apa-apa.
abstract interface class SumberNotifikasiBank {
  bool CekDidukung();

  /// Notifikasi dari aplikasi pilihan yang datang selama aplikasi kasir terbuka.
  Stream<NotifikasiBank> AmbilAliran();

  /// Notifikasi aplikasi pilihan yang sudah datang sebelum aliran didengarkan (masih di memori perangkat).
  Future<List<NotifikasiBank>> AmbilAntrean();

  Future<bool> CekIzin();
  Future<void> BukaPengaturanIzin();
  Future<List<AplikasiNotifikasi>> AmbilAplikasiTerbaru();
  Future<List<AplikasiNotifikasi>> AmbilDipilih();
  Future<void> AturDipilih(Set<String> paket);
}
