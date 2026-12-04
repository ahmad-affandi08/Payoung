import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:inti/Inti.dart';
import 'package:kasir/Domain/Penjualan/KonteksPenjualan.dart';
import 'package:kasir/Tampilan/Jual/PanelBayar.dart';
import 'package:kasir/Tampilan/RuangKerja/RuangKerja.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Pendukung/KatalogUji.dart';
import '../Pendukung/LingkunganUji.dart';
import '../Pendukung/PasangAplikasi.dart';

/// D-353 (F-08): QRIS yang dibayar lewat mesin EDC punya jenis sendiri, terpisah dari Kartu (EDC). Nomor approval kartu
/// tidak diminta (struk QRIS EDC tidak punya approval), nomor referensi boleh kosong.
void main() {
  const uuidQrisEdc = '01K5MTD0000000000000000099';

  Future<LingkunganUji> MasukBayar(WidgetTester tester) async {
    final u = LingkunganUji.Buat();
    final awal = DataAwalUji();
    (awal['MetodePembayaran']! as List<Object?>).add({
      'Uuid': uuidQrisEdc,
      'Jenis': 'QrisEdc',
      'Nama': 'QRIS EDC BCA',
      'AdaGambarQris': false,
      'Urutan': 9,
    });
    await tester.runAsync(() async {
      await u.SiapkanAktif(dataAwal: awal);
      await u.shift.BukaShift(kasir: await u.Staf('Rina Wulandari'), kasAwal: Uang.DariBulat(500000));
    });
    u.server.penangan = (p) async {
      if (p.url.path.endsWith('/data-awal')) {
        return JsonUji(awal);
      }
      if (p.url.path.endsWith('/katalog')) {
        return JsonUji(KatalogUji());
      }
      throw http.ClientException('offline');
    };
    await PasangAplikasi(tester, u, ukuran: const Size(1280, 900));
    await Tunggu(tester, const Duration(milliseconds: 600));
    await PilihKasir(tester, 'Rina Wulandari');
    await tester.pump();
    await KetikPin(tester, KasusPin(0)['Pin']! as String);
    await Tunggu(tester);
    expect(find.byType(RuangKerja), findsOneWidget);
    await Ketuk(tester, find.byWidgetPredicate((w) => w is UbinProduk && w.nama == 'Americano Panas'));
    await tester.sendKeyEvent(LogicalKeyboardKey.f8);
    await Tunggu(tester);
    return u;
  }

  test('jenis QRIS EDC dikenali kasir: label, kelompok nontunai, boleh uang muka dan isi deposit', () {
    expect(JenisMetodeBayar.fase1, contains(JenisMetodeBayar.qrisEdc));
    expect(AmbilLabelJenisMetode(JenisMetodeBayar.qrisEdc), 'QRIS (EDC)');
    expect(AmbilLabelJenisMetode(JenisMetodeBayar.edc), 'Kartu (EDC)');
    expect(AmbilKeteranganMetode(JenisMetodeBayar.qrisEdc), 'Scan di mesin EDC');
    expect(AmbilKelompokMetode(JenisMetodeBayar.qrisEdc), 1);
    expect(JenisMetodeBayar.bolehUangMuka, contains(JenisMetodeBayar.qrisEdc));
    expect(JenisMetodeBayar.bolehIsiDeposit, contains(JenisMetodeBayar.qrisEdc));
  });

  testWidgets(
    'bayar QRIS EDC: tanpa kolom approval/bank kartu, nomor referensi opsional, tersimpan sebagai pembayaran',
    (tester) async {
      final u = await MasukBayar(tester);

      await Ketuk(tester, find.widgetWithText(ChoiceChip, 'QRIS EDC BCA'));
      expect(find.text('Scan di mesin EDC'), findsOneWidget);
      expect(find.textContaining('Pelanggan memindai QRIS di mesin EDC'), findsOneWidget);
      expect(find.widgetWithText(TextField, 'Nomor referensi di struk EDC (opsional)'), findsOneWidget);
      expect(find.widgetWithText(TextField, 'Nomor approval (di struk EDC)'), findsNothing);
      expect(find.widgetWithText(TextField, 'Bank penerbit kartu (opsional)'), findsNothing);

      await Ketuk(tester, find.widgetWithText(FilledButton, 'Selesaikan pembayaran'));
      await Tunggu(tester);
      expect(find.text('Isi nomor approval dari struk EDC.'), findsNothing);
      expect(find.text('Pembayaran berhasil'), findsOneWidget);

      final baris = await tester.runAsync(() => u.db.select(u.db.outbox).get());
      final penjualan = jsonDecode(baris!.firstWhere((b) => b.Jenis == 'Penjualan.Buat').Data) as Map<String, Object?>;
      final bayar = (penjualan['Pembayaran']! as List<Object?>).cast<Map<String, Object?>>().single;
      expect(bayar['UuidMetodePembayaran'], uuidQrisEdc);
      expect(bayar['Referensi'], isNull);
      expect(tester.takeException(), isNull);
      await Lepas(tester, u);
    },
  );
}

Future<void> Ketuk(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pump();
  await tester.tap(finder);
  await Tunggu(tester);
}
