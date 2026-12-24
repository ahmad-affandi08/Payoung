import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:klien_api/KlienApi.dart' show KonfigurasiAplikasi;
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/KunciAplikasi.dart';
import '../Aplikasi/Penyedia.dart';
import 'BingkaiPemilik.dart';
import 'LayarKunci.dart';
import 'LayarMasuk.dart';
import 'LayarPilihTenant.dart';
import 'LayarWajibPerbarui.dart';

/// Menentukan layar menurut sesi: masuk (+ 2FA) → pilih usaha → kunci PIN (OWN-01) → bingkai Owner. Di bawah versi
/// minimal (P-10 PGL-18) bingkai Owner diganti layar "Perbarui aplikasi"; konfigurasi yang belum/gagal dimuat tidak
/// mengunci aplikasi. Kunci PIN menutup layar saat aplikasi dibuka dingin dan setelah di latar lebih dari semenit,
/// termasuk halaman dan dialog yang sedang terbuka di atas Gerbang (isian yang belum disimpan tetap ada setelah dibuka).
class GerbangPemilik extends ConsumerStatefulWidget {
  const GerbangPemilik({super.key});

  @override
  ConsumerState<GerbangPemilik> createState() => _GerbangPemilikState();
}

class _GerbangPemilikState extends ConsumerState<GerbangPemilik> with WidgetsBindingObserver {
  /// Layar kunci di atas halaman lain yang sedang terbuka. Null bila tidak ada halaman lain: kuncinya tampil di sini.
  Route<void>? _ruteKunci;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final kunci = ref.read(penyediaKunci.notifier);
    switch (state) {
      case AppLifecycleState.paused:
      case AppLifecycleState.hidden:
        kunci.CatatLatar();
      case AppLifecycleState.resumed:
        kunci.CatatDepan();
        unawaited(ref.read(penyediaSesi.notifier).CabutTertunda());
      case AppLifecycleState.inactive:
      case AppLifecycleState.detached:
        break;
    }
  }

  void _SaatKunciBerubah(TahapKunci? lama, TahapKunci baru) {
    final navigator = Navigator.of(context);
    if (baru == TahapKunci.Terkunci && _ruteKunci == null && navigator.canPop()) {
      final rute = PageRouteBuilder<void>(
        transitionDuration: Duration.zero,
        reverseTransitionDuration: Duration.zero,
        pageBuilder: (_, _, _) => const PopScope(canPop: false, child: LayarKunci()),
      );
      _ruteKunci = rute;
      unawaited(navigator.push(rute));
    } else if (baru != TahapKunci.Terkunci && _ruteKunci != null) {
      navigator.removeRoute(_ruteKunci!);
      _ruteKunci = null;
    }
  }

  /// Sesi berakhir (keluar, PIN salah lima kali, token dicabut): halaman yang masih terbuka ikut ditutup.
  void _SaatSesiBerubah(TahapSesi? lama, TahapSesi baru) {
    if (baru == TahapSesi.Keluar) {
      _ruteKunci = null;
      Navigator.of(context).popUntil((rute) => rute.isFirst);
    }
  }

  @override
  Widget build(BuildContext context) {
    ref
      ..listen(penyediaSesi.select((s) => s.tahap), _SaatSesiBerubah)
      ..listen(penyediaKunci.select((k) => k.tahap), _SaatKunciBerubah);
    return _BuatLayar();
  }

  Widget _BuatLayar() => switch (ref.watch(penyediaSesi).tahap) {
    TahapSesi.Memuat => const Scaffold(body: Center(child: TandaMuat(ukuran: 72))),
    TahapSesi.Keluar || TahapSesi.DuaFaktor => const LayarMasuk(),
    TahapSesi.PilihTenant => const LayarPilihTenant(),
    TahapSesi.Masuk => switch (ref.watch(penyediaKunci).tahap) {
      TahapKunci.Memuat => const Scaffold(body: Center(child: TandaMuat(ukuran: 72))),
      TahapKunci.Terkunci => _ruteKunci == null ? const LayarKunci() : const Scaffold(),
      TahapKunci.TidakAktif || TahapKunci.Terbuka => _GerbangVersi(ref.watch(penyediaKonfigurasiAplikasi).value),
    },
  };
}

Widget _GerbangVersi(KonfigurasiAplikasi? konfigurasi) => konfigurasi != null && konfigurasi.wajibPembaruan
    ? LayarWajibPerbarui(konfigurasi: konfigurasi)
    : const BingkaiPemilik();
