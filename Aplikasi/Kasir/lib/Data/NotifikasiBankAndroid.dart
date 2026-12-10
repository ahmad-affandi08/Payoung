import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:inti/Inti.dart';

import '../Domain/Perangkat/NotifikasiBank.dart';

/// Notifikasi aplikasi bank lewat `KanalNotifikasiBank.kt` + `PendengarNotifikasiBank.kt` (BR-08.9, D-355).
class NotifikasiBankAndroid implements SumberNotifikasiBank {
  NotifikasiBankAndroid({
    this.kanal = const MethodChannel('id.payoung.kasir/notifikasi-bank'),
    this.peristiwa = const EventChannel('id.payoung.kasir/notifikasi-bank/peristiwa'),
  });

  final MethodChannel kanal;
  final EventChannel peristiwa;

  @override
  bool CekDidukung() => !kIsWeb && Platform.isAndroid;

  static NotifikasiBank _Urai(Object? mentah) {
    final peta = (mentah! as Map).cast<String, Object?>();
    return NotifikasiBank(
      paket: peta['Paket']! as String,
      judul: peta['Judul'] as String? ?? '',
      teks: peta['Teks'] as String? ?? '',
      waktu: DateTime.fromMillisecondsSinceEpoch((peta['Waktu']! as num).toInt()),
    );
  }

  static AplikasiNotifikasi _UraiAplikasi(Object? mentah) {
    final peta = (mentah! as Map).cast<String, Object?>();
    final paket = peta['Paket']! as String;
    return AplikasiNotifikasi(paket: paket, nama: peta['Nama'] as String? ?? paket);
  }

  Future<T?> _Panggil<T>(String metode, [Object? argumen]) async {
    if (!CekDidukung()) {
      return null;
    }
    try {
      return await kanal.invokeMethod<T>(metode, argumen);
    } on PlatformException {
      return null;
    } on MissingPluginException {
      return null;
    }
  }

  @override
  Stream<NotifikasiBank> AmbilAliran() =>
      CekDidukung() ? peristiwa.receiveBroadcastStream().map(_Urai) : const Stream.empty();

  @override
  Future<List<NotifikasiBank>> AmbilAntrean() async => [
    for (final n in await _Panggil<List<Object?>>('AmbilAntrean') ?? const []) _Urai(n),
  ];

  @override
  Future<bool> CekIzin() async => await _Panggil<bool>('CekIzin') ?? false;

  @override
  Future<void> BukaPengaturanIzin() => _Panggil<bool>('BukaPengaturanIzin');

  @override
  Future<bool> CekTersambung() async => await _Panggil<bool>('CekTersambung') ?? false;

  @override
  Future<bool> SambungkanUlang() async => await _Panggil<bool>('SambungkanUlang') ?? false;

  @override
  Future<void> BukaPengaturanBaterai() => _Panggil<bool>('BukaPengaturanBaterai');

  @override
  Future<List<AplikasiNotifikasi>> AmbilAplikasiTerbaru() async => [
    for (final a in await _Panggil<List<Object?>>('AmbilAplikasiTerbaru') ?? const []) _UraiAplikasi(a),
  ];

  @override
  Future<List<AplikasiNotifikasi>> AmbilDipilih() async => [
    for (final a in await _Panggil<List<Object?>>('AmbilDipilih') ?? const []) _UraiAplikasi(a),
  ];

  @override
  Future<void> AturDipilih(Set<String> paket) => _Panggil<bool>('AturDipilih', {'Paket': paket.toList()});
}
