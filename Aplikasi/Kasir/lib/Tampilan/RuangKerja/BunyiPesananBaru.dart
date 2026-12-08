import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// D-374: tanda pesanan baru dari meja, kios, atau toko online yang masuk saat kasir sedang di layar mana pun. Dua kali
/// dua nada naik (`assets/suara/PesananBaru.wav`, beda dari beep pindai) + getar sedang. Diputar lewat pemutar aplikasi
/// sendiri supaya tetap berbunyi walau "suara sentuh" HP mati. Platform tanpa bunyi/getar mengabaikannya tanpa galat.
/// Diganti di test untuk mencatat panggilan.
class BunyiPesananBaru {
  const BunyiPesananBaru();

  static AudioPlayer? _pemutar;

  Future<void> Putar() async {
    try {
      final pemutar = _pemutar ??= AudioPlayer(playerId: 'pesanan-baru');
      await pemutar.stop();
      await pemutar.play(AssetSource('suara/PesananBaru.wav'));
    } catch (_) {
      // Bunyi hanya pelengkap; pengumuman di layar tetap tampil.
    }
    try {
      await HapticFeedback.mediumImpact();
    } catch (_) {
      // Perangkat tanpa getar.
    }
  }
}

final penyediaBunyiPesananBaru = Provider<BunyiPesananBaru>((ref) => const BunyiPesananBaru());
