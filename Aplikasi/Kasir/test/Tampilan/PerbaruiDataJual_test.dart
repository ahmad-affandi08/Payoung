import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:inti/Inti.dart';
import 'package:sistem_desain/SistemDesain.dart';
import 'package:kasir/Tampilan/Pengaturan/KategoriPengaturan.dart';
import 'package:kasir/Tampilan/RuangKerja/RuangKerja.dart';

import '../Pendukung/KatalogUji.dart';
import '../Pendukung/LingkunganUji.dart';
import '../Pendukung/PasangAplikasi.dart';

/// D-354: tombol perbarui di layar Jual dan "Perbarui data kasir" di Pengaturan sama-sama menarik data awal, jadi metode
/// bayar yang baru ditambah di back-office muncul di layar Bayar tanpa kasir keluar dulu.
void main() {
  Future<(LingkunganUji, Map<String, Object?>)> Masuk(WidgetTester tester) async {
    final u = LingkunganUji.Buat();
    final awal = DataAwalUji();
    await tester.runAsync(() async {
      await u.SiapkanAktif(dataAwal: awal);
      await u.shift.BukaShift(kasir: await u.Staf('Rina Wulandari'), kasAwal: Uang.DariBulat(500000));
    });
    u.server.penangan = (p) async {
      final jalur = p.url.path;
      if (jalur.endsWith('/data-awal')) return JsonUji(awal);
      if (jalur.endsWith('/katalog')) return JsonUji(KatalogUji());
      if (jalur.endsWith('/konfigurasi-aplikasi')) return JsonUji(<String, Object?>{});
      if (jalur.endsWith('/produk-habis')) return JsonUji({'Produk': <Object?>[]});
      if (jalur.endsWith('/sinkron/kirim')) {
        final item = ((jsonDecode(p.body) as Map<String, Object?>)['Item']! as List<Object?>)
            .cast<Map<String, Object?>>();
        return JsonUji({
          'Hasil': [
            for (final i in item) {'Uuid': i['Uuid'], 'Jenis': i['Jenis'], 'Status': 'Diterima', 'Galat': null},
          ],
          'WaktuServer': u.jam.toUtc().toIso8601String(),
          'PerangkatDicabut': false,
          'PerluTinjauan': <Object?>[],
        });
      }
      throw http.ClientException('offline');
    };
    await PasangAplikasi(tester, u, ukuran: const Size(1280, 900));
    await Tunggu(tester, const Duration(milliseconds: 600));
    await PilihKasir(tester, 'Rina Wulandari');
    await tester.pump();
    await KetikPin(tester, KasusPin(0)['Pin']! as String);
    await Tunggu(tester, const Duration(milliseconds: 600));
    expect(find.byType(RuangKerja), findsOneWidget);
    return (u, awal);
  }

  void Tambah(Map<String, Object?> awal) => (awal['MetodePembayaran']! as List<Object?>).add({
    'Uuid': '01K5MTD0000000000000000077',
    'Jenis': 'QrisStatis',
    'Nama': 'QRIS Baru',
    'AdaGambarQris': false,
    'Urutan': 7,
  });

  Future<void> BukaBayar(WidgetTester tester) async {
    final ubin = find.byWidgetPredicate((w) => w is UbinProduk && w.nama == 'Americano Panas');
    await tester.ensureVisible(ubin);
    await tester.tap(ubin);
    await Tunggu(tester);
    await tester.sendKeyEvent(LogicalKeyboardKey.f8);
    await Tunggu(tester);
  }

  testWidgets('tombol perbarui di layar Jual: metode bayar baru dari back-office muncul di layar Bayar', (
    tester,
  ) async {
    final (u, awal) = await Masuk(tester);
    Tambah(awal);
    expect(find.byTooltip('Perbarui katalog'), findsNothing);
    await tester.tap(find.byKey(const ValueKey('MenuLainnyaJual')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Perbarui data kasir'));
    await Tunggu(tester);
    expect(find.text('Data kasir sudah diperbarui.'), findsOneWidget);
    await BukaBayar(tester);

    expect(find.widgetWithText(ChoiceChip, 'QRIS Baru'), findsOneWidget);
    await Lepas(tester, u);
  });

  testWidgets('Perbarui data kasir di Pengaturan: metode bayar baru muncul di layar Bayar', (tester) async {
    final (u, awal) = await Masuk(tester);
    Tambah(awal);
    await tester.tap(NavPengaturan().last);
    await Tunggu(tester);
    await BukaKategoriPengaturan(tester, KategoriPengaturan.perangkat);
    await tester.scrollUntilVisible(find.text('Perbarui data kasir'), 200, scrollable: find.byType(Scrollable).first);
    await tester.runAsync<void>(
      () => Scrollable.ensureVisible(tester.element(find.text('Perbarui data kasir')), alignment: 0.5),
    );
    await tester.pump();
    await tester.tap(find.text('Perbarui data kasir'));
    await Tunggu(tester);
    expect(find.text('Data kasir sudah diperbarui.'), findsOneWidget);
    await tester.tap(find.text('Jual').last);
    await Tunggu(tester);
    await BukaBayar(tester);

    expect(find.widgetWithText(ChoiceChip, 'QRIS Baru'), findsOneWidget);
    await Lepas(tester, u);
  });
}
