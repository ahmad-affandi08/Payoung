import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../Aplikasi/KunciAplikasi.dart';
import '../Aplikasi/Penyedia.dart';
import '../Data/NotifikasiPush.dart';
import 'Komponen/KomponenModern.dart';
import 'LayarBeranda.dart';
import 'LayarLainnya.dart';
import 'LayarLaporan.dart';
import 'LayarNotifikasi.dart';
import 'LayarPerangkat.dart';
import 'LayarPersetujuan.dart';
import 'LayarShift.dart';

/// Bingkai Aplikasi Owner (D-231): empat tab Beranda | Laporan | Persetujuan (lencana jumlah menunggu) | Lainnya di
/// bilah navigasi kapsul yang mengambang (mode kepadatan Nyaman, §17.6). Tiap tab membawa judulnya sendiri. Shift,
/// perangkat, karyawan, insight, aksi cepat, bantuan, dan akun ada di tab Lainnya; pusat notifikasi dari lonceng
/// di Beranda.
class BingkaiPemilik extends ConsumerStatefulWidget {
  const BingkaiPemilik({super.key});

  @override
  ConsumerState<BingkaiPemilik> createState() => _BingkaiPemilikState();
}

class _BingkaiPemilikState extends ConsumerState<BingkaiPemilik> with WidgetsBindingObserver {
  Timer? _pantau;
  bool _diLatar = false;
  bool _mendaftarkanPush = false;
  final List<StreamSubscription<Object?>> _langgananPush = [];

  static const int _indeksPersetujuan = 2;

  static const _tujuan = [
    (Icons.home_outlined, Icons.home, 'Beranda'),
    (Icons.bar_chart_outlined, Icons.bar_chart, 'Laporan'),
    (Icons.approval_outlined, Icons.approval, 'Persetujuan'),
    (Icons.menu, Icons.menu, 'Lainnya'),
  ];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _MulaiPantau();
    unawaited(_SiapkanPush());
  }

  void _MulaiPantau() {
    final selang = ref.read(penyediaSelangPantauPersetujuan);
    if (selang != null) {
      _pantau = Timer.periodic(selang, (_) => _SegarkanPersetujuan());
    }
  }

  void _SegarkanPersetujuan() => ref
    ..invalidate(penyediaPersetujuan)
    ..invalidate(penyediaDokumenPersetujuan);

  /// Antrean tidak dipantau di latar belakang: kabar mendesak datang lewat push. Kembali ke depan langsung menyegarkan,
  /// kecuali terkunci (Bingkai segera digantikan layar kunci dan dimuat segar setelah dibuka).
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.hidden || state == AppLifecycleState.paused) {
      _diLatar = true;
      _pantau?.cancel();
      return;
    }
    if (state != AppLifecycleState.resumed || !_diLatar || ref.read(penyediaKunci).tahap == TahapKunci.Terkunci) {
      return;
    }
    _diLatar = false;
    _SegarkanPersetujuan();
    _MulaiPantau();
    unawaited(_DaftarkanPush());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _pantau?.cancel();
    for (final langganan in _langgananPush) {
      unawaited(langganan.cancel());
    }
    super.dispose();
  }

  Future<void> _SiapkanPush() async {
    final push = ref.read(penyediaNotifikasiPush);
    _langgananPush
      ..add(push.tokenBerubah.listen((token) => unawaited(_DaftarkanPush(token))))
      ..add(
        push.pesanMasuk.listen((pesan) {
          ref.invalidate(penyediaNotifikasi);
          _SegarkanPersetujuan();
          if (mounted && pesan.judul != null) {
            ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(pesan.judul!)));
          }
        }),
      )
      ..add(push.pesanDibuka.listen(_BukaPesan));

    await _DaftarkanPush();
    try {
      final awal = await push.AmbilPesanAwal();
      if (awal != null) _BukaPesan(awal);
    } on Object {
      // Push tidak menghalangi fungsi utama aplikasi saat layanan belum tersedia.
    }
  }

  /// Mendaftarkan token push sekali per sesi. Gagal (offline) dibiarkan belum tercatat, lalu dicoba lagi saat koneksi
  /// pulih atau aplikasi kembali ke depan. [tokenBaru] dari Firebase selalu didaftarkan.
  Future<void> _DaftarkanPush([String? tokenBaru]) async {
    if (!mounted || (tokenBaru == null && (_mendaftarkanPush || ref.read(penyediaTokenPushTerdaftar) != null))) {
      return;
    }
    _mendaftarkanPush = true;
    final catat = ref.read(penyediaTokenPushTerdaftar.notifier);
    try {
      final token = tokenBaru ?? await ref.read(penyediaNotifikasiPush).AmbilToken();
      if (token == null || !mounted) {
        return;
      }
      await ref
          .read(penyediaKlien)
          .DaftarkanTokenNotifikasi(
            token: token,
            platform: defaultTargetPlatform == TargetPlatform.iOS ? 'Ios' : 'Android',
            namaPerangkat: PengaturSesi.namaPerangkat,
          );
      if (mounted) {
        catat.Catat(token);
      }
    } on Object {
      // Push tidak menghalangi fungsi utama aplikasi.
    } finally {
      _mendaftarkanPush = false;
    }
  }

  void _BukaPesan(PesanPush pesan) {
    if (!mounted) return;
    ref.invalidate(penyediaNotifikasi);
    _SegarkanPersetujuan();
    if (pesan.data['Tautan'] == 'notifikasi') {
      _BukaNotifikasi();
      return;
    }
    // D-183: usaha tanpa kasir tidak punya daftar perangkat; tautan itu dibiarkan di tab sekarang.
    final tanpaKasir = ref.read(penyediaKonfigurasiAplikasi).value?.hanyaPerusahaan ?? false;
    switch (pesan.data['Tautan']) {
      case 'persetujuan':
        ref.read(penyediaTab.notifier).Pilih(_indeksPersetujuan);
      case 'perangkat' when !tanpaKasir:
        unawaited(BukaHalaman(context, judul: 'Perangkat kasir', isi: const LayarPerangkat()));
      // D-366: shift ditutup dengan selisih kas di luar toleransi.
      case 'shift' when !tanpaKasir:
        unawaited(BukaHalaman(context, judul: 'Shift', isi: const LayarShift()));
    }
  }

  void _BukaNotifikasi() => unawaited(BukaNotifikasi(context));

  @override
  Widget build(BuildContext context) {
    final menunggu =
        (ref.watch(penyediaPersetujuan).value?.length ?? 0) +
        (ref.watch(penyediaDokumenPersetujuan).value?.where((d) => d.bisaDisetujui).length ?? 0);
    // Koneksi pulih: pendaftaran push yang gagal saat offline dicoba lagi.
    ref.listen(penyediaPersetujuan, (lama, baru) {
      if ((lama?.hasError ?? false) && baru.hasValue && !baru.hasError) {
        unawaited(_DaftarkanPush());
      }
    });
    final indeks = ref.watch(penyediaTab);
    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: IndexedStack(
          index: indeks,
          children: const [LayarBeranda(), LayarLaporan(), LayarPersetujuan(), LayarLainnya()],
        ),
      ),
      bottomNavigationBar: BilahNavigasiMengambang(
        indeks: indeks,
        butir: [
          for (final (i, (ikon, ikonAktif, label)) in _tujuan.indexed)
            ButirNavigasi(
              ikon: ikon,
              ikonAktif: ikonAktif,
              label: label,
              lencana: i == _indeksPersetujuan ? menunggu : 0,
            ),
        ],
        saatPilih: (i) {
          if (i == _indeksPersetujuan) {
            _SegarkanPersetujuan();
          }
          ref.read(penyediaTab.notifier).Pilih(i);
        },
      ),
    );
  }
}
