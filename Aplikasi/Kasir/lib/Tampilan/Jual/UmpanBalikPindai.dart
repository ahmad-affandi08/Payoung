import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// K-15 (§17.2.7 prinsip 4): umpan balik pindai, bunyi pendek + getar. Berhasil = beep pendek seperti pemindai kasir
/// (`assets/suara/PindaiBerhasil.wav`) + getar ringan; gagal = dua beep rendah (`PindaiGagal.wav`) + getar kuat. Bunyi
/// diputar sendiri lewat pemutar aplikasi, tidak memakai klik sistem yang diam bila "suara sentuh" HP mati. Platform
/// tanpa bunyi/getar (desktop) mengabaikannya tanpa galat. Diganti di test untuk mencatat panggilan.
class UmpanBalikPindai {
  const UmpanBalikPindai();

  static AudioPlayer? _pemutarBerhasil;
  static AudioPlayer? _pemutarGagal;

  Future<void> Berhasil() async {
    await _Bunyi('suara/PindaiBerhasil.wav', berhasil: true);
    await HapticFeedback.lightImpact();
  }

  Future<void> Gagal() async {
    await _Bunyi('suara/PindaiGagal.wav', berhasil: false);
    await HapticFeedback.heavyImpact();
  }

  Future<void> _Bunyi(String berkas, {required bool berhasil}) async {
    try {
      final pemutar = berhasil
          ? (_pemutarBerhasil ??= AudioPlayer(playerId: 'pindai-berhasil'))
          : (_pemutarGagal ??= AudioPlayer(playerId: 'pindai-gagal'));
      await pemutar.stop();
      await pemutar.play(AssetSource(berkas), mode: PlayerMode.lowLatency);
    } catch (_) {
      // Bunyi hanya pelengkap; perangkat tanpa keluaran suara atau berkas hilang tidak boleh mengganggu pemindaian.
    }
  }
}

final penyediaUmpanBalikPindai = Provider<UmpanBalikPindai>((ref) => const UmpanBalikPindai());
