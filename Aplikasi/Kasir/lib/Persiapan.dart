import 'dart:async';
import 'dart:io';
import 'dart:ui';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:path/path.dart' as jalur;
import 'package:path_provider/path_provider.dart';
import 'package:sistem_desain/SistemDesain.dart';

import 'Aplikasi/AplikasiKasir.dart';
import 'Aplikasi/Lingkungan.dart';
import 'Aplikasi/Penyedia.dart';
import 'Data/BasisData/BasisDataKasir.dart';
import 'Data/BasisData/EnkripsiBasisData.dart';
import 'Data/PenyimpanRahasia.dart';
import 'Domain/Diagnostik/LogLokal.dart';
import 'Domain/Perangkat/IsiAktivasi.dart';

/// Inisialisasi bersama semua flavor lalu menjalankan aplikasi (PRD §17.2.1): basis data lokal di folder data
/// aplikasi (bukan folder dokumen pengguna), terenkripsi dengan kunci di secure storage (K-7, §17.2.6), lalu
/// `ProviderScope`. K-21: galat Flutter & galat async yang tak tertangkap dicatat ke log lokal (tersaring dari data
/// pribadi) lalu dikirim ke server saat sinkron.
Future<void> JalankanAplikasi(Lingkungan lingkungan) async {
  WidgetsFlutterBinding.ensureInitialized();
  DaftarkanLisensiFont();
  final folder = await getApplicationSupportDirectory();
  final rahasia = PenyimpanRahasiaAman();
  final log = LogLokal(folder: folder);
  final berkasBasisData = File(jalur.join(folder.path, 'Kasir.sqlite'));
  final String kunci;
  final Uri? alamatServer;
  try {
    final siap = await EnkripsiBasisData.SiapkanKunci(rahasia, berkasBasisData);
    kunci = siap.kunci;
    if (siap.disisihkan) {
      unawaited(
        log.Catat(
          TingkatLog.galat,
          'Persiapan',
          'Kunci basis data hilang dari penyimpanan aman. Basis data lama disisihkan dan diganti yang baru.',
        ),
      );
    }
    // D-35: server toko sendiri (edisi Lisensi) yang tersimpan saat aktivasi sebelumnya.
    alamatServer = IsiAktivasi.NormalkanAlamat(await rahasia.Baca(PenyimpanRahasia.kunciAlamatServer) ?? '');
  } on PlatformException catch (galat) {
    // D-346: penyimpanan aman tidak terbaca (sudah dicoba ulang). Isinya tidak dibuang, jadi jangan membuat kunci baru.
    unawaited(log.Catat(TingkatLog.galat, 'Persiapan', 'Penyimpanan aman gagal dibaca saat aplikasi dibuka: $galat'));
    runApp(LayarPenyimpananGagal(saatUlang: () => JalankanAplikasi(lingkungan)));
    return;
  }
  final basisData = BasisDataKasir(EnkripsiBasisData.Buka(berkasBasisData, kunci));
  PasangPencatatGalat(log);

  runApp(
    ProviderScope(
      overrides: [
        penyediaBasisData.overrideWithValue(basisData),
        penyediaFolderAplikasi.overrideWithValue(folder),
        penyediaLogLokal.overrideWithValue(log),
        penyediaLingkungan.overrideWithValue(lingkungan),
        penyediaAlamatServerAwal.overrideWithValue(alamatServer),
        penyediaPlatform.overrideWithValue(AmbilPlatform()),
      ],
      child: AplikasiKasir(lingkungan: lingkungan),
    ),
  );
}

/// D-346: layar darurat bila secure storage tidak terbaca saat aplikasi dibuka. Tidak membuat kunci baru supaya basis
/// data dan token yang masih utuh tidak tertimpa.
class LayarPenyimpananGagal extends StatelessWidget {
  const LayarPenyimpananGagal({super.key, required this.saatUlang});

  final Future<void> Function() saatUlang;

  @override
  Widget build(BuildContext context) => MaterialApp(
    debugShowCheckedModeBanner: false,
    home: Scaffold(
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text(
                'Penyimpanan aman HP belum bisa dibaca.\nData dan aktivasi Anda masih tersimpan. Coba lagi, atau tutup '
                'aplikasi lalu buka lagi.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              FilledButton(onPressed: () => unawaited(saatUlang()), child: const Text('Coba lagi')),
            ],
          ),
        ),
      ),
    ),
  );
}

/// K-21: catat galat framework Flutter dan galat async tak tertangkap ke [log] (galat tetap ditampilkan seperti biasa
/// di mode debug).
void PasangPencatatGalat(LogLokal log) {
  final sebelumnya = FlutterError.onError;
  FlutterError.onError = (detail) {
    unawaited(log.Catat(TingkatLog.galat, 'Flutter', detail.exceptionAsString(), jejak: detail.stack));
    sebelumnya?.call(detail);
  };
  PlatformDispatcher.instance.onError = (galat, jejak) {
    unawaited(log.Catat(TingkatLog.galat, 'Async', galat, jejak: jejak));
    return true;
  };
}

/// Nama platform untuk aktivasi (`PlatformPerangkat` server).
String AmbilPlatform() {
  if (Platform.isIOS) {
    return 'Ios';
  }
  if (Platform.isWindows) {
    return 'Windows';
  }
  return 'Android';
}
