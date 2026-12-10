import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:inti/Inti.dart';
import 'package:kasir/Domain/Perangkat/NotifikasiBank.dart';
import 'package:kasir/Tampilan/Pengaturan/KategoriPengaturan.dart';
import 'package:kasir/Tampilan/RuangKerja/RuangKerja.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Pendukung/KatalogUji.dart';
import '../Pendukung/LingkunganUji.dart';
import '../Pendukung/PasangAplikasi.dart';

/// BR-08.9 (D-355): QRIS statis tercentang otomatis saat aplikasi bank di perangkat kasir memberi notifikasi dana
/// masuk bernominal sama. Dua dana bernominal sama tidak dipilih otomatis.
void main() {
  Future<(LingkunganUji, SumberNotifikasiBankTiruan)> Masuk(
    WidgetTester tester, {
    SumberNotifikasiBankTiruan? sumber,
  }) async {
    final u = LingkunganUji.Buat();
    final notifikasi = sumber ?? SumberNotifikasiBankTiruan();
    final awal = DataAwalUji();
    awal['MetodePembayaran'] = [
      for (final m in awal['MetodePembayaran']! as List<Object?>)
        if ((m! as Map<String, Object?>)['Jenis'] == 'QrisStatis')
          {...(m as Map<String, Object?>), 'AdaGambarQris': false}
        else
          m,
    ];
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
    await PasangAplikasi(tester, u, ukuran: const Size(1280, 900), notifikasiBank: notifikasi);
    await Tunggu(tester, const Duration(milliseconds: 600));
    await PilihKasir(tester, 'Rina Wulandari');
    await tester.pump();
    await KetikPin(tester, KasusPin(0)['Pin']! as String);
    await Tunggu(tester);
    expect(find.byType(RuangKerja), findsOneWidget);
    return (u, notifikasi);
  }

  Future<(LingkunganUji, SumberNotifikasiBankTiruan)> MasukBayarQris(WidgetTester tester) async {
    final (u, notifikasi) = await Masuk(tester);
    await Ketuk(tester, find.byWidgetPredicate((w) => w is UbinProduk && w.nama == 'Americano Panas'));
    await tester.sendKeyEvent(LogicalKeyboardKey.f8);
    await Tunggu(tester);
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'QRIS'));
    return (u, notifikasi);
  }

  /// Nominal yang terisi otomatis (sisa tagihan) di kolom jumlah pembayaran.
  String AmbilNominal(WidgetTester tester) => tester
      .widgetList<TextField>(find.byType(TextField))
      .map((t) => t.controller?.text ?? '')
      .firstWhere((teks) => RegExp(r'^[0-9.]+$').hasMatch(teks));

  NotifikasiBank Dana(String nominal, {int detik = 1}) => NotifikasiBank(
    paket: 'id.bank.merchant',
    judul: 'Dana masuk',
    teks: 'Pembayaran QRIS Rp $nominal diterima',
    waktu: DateTime.now().add(Duration(seconds: detik)),
  );

  testWidgets('dana masuk bernominal sama: tercentang otomatis dan pembayaran tersimpan', (tester) async {
    final (u, notifikasi) = await MasukBayarQris(tester);
    final nominal = AmbilNominal(tester);

    notifikasi.Kirim(Dana('999.999'));
    await Tunggu(tester);
    expect(find.byKey(const ValueKey('DanaQrisTerdeteksi')), findsNothing, reason: 'Nominal berbeda tidak cocok.');

    notifikasi.Kirim(Dana(nominal));
    await Tunggu(tester);
    expect(find.byKey(const ValueKey('DanaQrisTerdeteksi')), findsOneWidget);
    expect(find.textContaining('Terdeteksi otomatis: dana Rp'), findsOneWidget);

    await Ketuk(tester, find.widgetWithText(FilledButton, 'Selesaikan pembayaran'));
    await Tunggu(tester);
    expect(find.text('Pastikan dana QRIS sudah masuk, lalu centang konfirmasi.'), findsNothing);
    expect(find.text('Pembayaran berhasil'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('Pengaturan: izin belum ada ditandai, aplikasi bank dipilih tersimpan', (tester) async {
    final sumber = SumberNotifikasiBankTiruan(izin: false)
      ..terbaru = const [AplikasiNotifikasi(paket: 'id.bank.merchant', nama: 'QRIS Merchant')];
    final (u, _) = await Masuk(tester, sumber: sumber);
    await Ketuk(tester, NavPengaturan().last);
    await BukaKategoriPengaturan(tester, KategoriPengaturan.qris);
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('AplikasiBank-id.bank.merchant')),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pump();
    expect(find.text('Akses notifikasi belum diizinkan.'), findsOneWidget);
    expect(find.byKey(const ValueKey('BukaIzinNotifikasi')), findsOneWidget);

    await Ketuk(tester, find.byKey(const ValueKey('AplikasiBank-id.bank.merchant')));
    expect(sumber.dipilih, {'id.bank.merchant'});
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('dua dana bernominal sama: tidak dipilih otomatis, kasir mencentang sendiri', (tester) async {
    final (u, notifikasi) = await MasukBayarQris(tester);
    final nominal = AmbilNominal(tester);

    notifikasi
      ..Kirim(Dana(nominal))
      ..Kirim(Dana(nominal, detik: 2));
    await Tunggu(tester);
    expect(find.textContaining('Ada 2 dana masuk'), findsOneWidget);

    await Ketuk(tester, find.widgetWithText(FilledButton, 'Selesaikan pembayaran'));
    await Tunggu(tester);
    expect(find.text('Pastikan dana QRIS sudah masuk, lalu centang konfirmasi.'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-391 Pengaturan: izin tercentang tapi pembaca terputus ditandai, Sambungkan ulang menyambungkan', (
    tester,
  ) async {
    final sumber = SumberNotifikasiBankTiruan(tersambung: false)
      ..terbaru = const [AplikasiNotifikasi(paket: 'id.bank.merchant', nama: 'QRIS Merchant')];
    final (u, _) = await Masuk(tester, sumber: sumber);
    await Ketuk(tester, NavPengaturan().last);
    await BukaKategoriPengaturan(tester, KategoriPengaturan.qris);
    expect(find.textContaining('terputus dari Android'), findsOneWidget);
    expect(find.byKey(const ValueKey('BukaPengaturanBaterai')), findsOneWidget);

    await Ketuk(tester, find.byKey(const ValueKey('SambungkanUlangNotifikasi')));
    expect(sumber.jumlahSambungUlang, 1);
    expect(find.text('Akses notifikasi diizinkan dan tersambung.'), findsOneWidget);
    expect(find.byKey(const ValueKey('SambungkanUlangNotifikasi')), findsNothing);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-391 Bayar QRIS: deteksi diatur tapi terputus → kasir diberi tahu & bisa menyambungkan ulang', (
    tester,
  ) async {
    final sumber = SumberNotifikasiBankTiruan(tersambung: false)..dipilih = {'id.bank.merchant'};
    final (u, _) = await Masuk(tester, sumber: sumber);
    await Ketuk(tester, find.byWidgetPredicate((w) => w is UbinProduk && w.nama == 'Americano Panas'));
    await tester.sendKeyEvent(LogicalKeyboardKey.f8);
    await Tunggu(tester);
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'QRIS'));
    expect(find.byKey(const ValueKey('DeteksiQrisMacet')), findsOneWidget);
    expect(find.textContaining('Deteksi otomatis terputus'), findsOneWidget);

    await Ketuk(tester, find.byKey(const ValueKey('SambungkanDeteksiQris')));
    expect(sumber.jumlahSambungUlang, 1);
    expect(find.byKey(const ValueKey('DeteksiQrisMacet')), findsNothing);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-391 Bayar QRIS: deteksi tersambung atau tidak diatur → tanpa peringatan', (tester) async {
    final (u, _) = await MasukBayarQris(tester);
    expect(find.byKey(const ValueKey('DeteksiQrisMacet')), findsNothing);
    await Lepas(tester, u);
  });
}

Future<void> Ketuk(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pump();
  await tester.tap(finder);
  await Tunggu(tester);
}
