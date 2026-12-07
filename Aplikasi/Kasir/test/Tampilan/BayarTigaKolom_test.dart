import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:inti/Inti.dart';
import 'package:kasir/Tampilan/RuangKerja/RuangKerja.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Pendukung/KatalogUji.dart';
import '../Pendukung/LingkunganUji.dart';
import '../Pendukung/PasangAplikasi.dart';

/// D-345 (F-07, F-08): layar Bayar tiga kolom (Pesanan | Cara bayar | rincian) di layar lebar, ubin metode ber-ikon
/// berkelompok, dan kembalian yang menonjol. Layar yang lebih sempit tetap memakai tata letak lama dengan ubin yang sama.
void main() {
  Future<LingkunganUji> MasukJual(WidgetTester tester, Size ukuran) async {
    final u = LingkunganUji.Buat();
    final awal = DataAwalUji(whatsapp: true);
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
    await PasangAplikasi(tester, u, ukuran: ukuran);
    await Tunggu(tester, const Duration(milliseconds: 600));
    await PilihKasir(tester, 'Rina Wulandari');
    await tester.pump();
    await KetikPin(tester, KasusPin(0)['Pin']! as String);
    await Tunggu(tester);
    expect(find.byType(RuangKerja), findsOneWidget);
    return u;
  }

  Future<void> Ketuk(WidgetTester tester, Finder finder) async {
    await tester.ensureVisible(finder);
    await tester.pump();
    await tester.tap(finder);
    await Tunggu(tester);
  }

  Finder CariUbin(String nama) => find.byWidgetPredicate((w) => w is UbinProduk && w.nama == nama);

  Future<void> BukaBayar(WidgetTester tester) async {
    await Ketuk(tester, CariUbin('Americano Panas'));
    await tester.sendKeyEvent(LogicalKeyboardKey.f8);
    await Tunggu(tester);
    expect(find.byKey(const ValueKey('PanelPesananBayar')), findsOneWidget);
  }

  testWidgets('D-345: 1280dp memakai tiga kolom sejajar, metode berkelompok, ubin selebar kolom', (tester) async {
    final u = await MasukJual(tester, const Size(1280, 900));
    await BukaBayar(tester);

    final pesanan = find.byKey(const ValueKey('PanelPesananBayar'));
    final caraBayar = find.byKey(const ValueKey('PanelCaraBayar'));
    final rincian = find.byKey(const ValueKey('PanelPembayaranBayar'));
    expect(caraBayar, findsOneWidget);
    expect(tester.getTopLeft(pesanan).dx, lessThan(tester.getTopLeft(caraBayar).dx));
    expect(tester.getTopLeft(caraBayar).dx, lessThan(tester.getTopLeft(rincian).dx));
    expect(tester.getTopLeft(pesanan).dy, tester.getTopLeft(caraBayar).dy, reason: 'Tiga kolom sejajar di atas.');
    expect(tester.getTopLeft(caraBayar).dy, tester.getTopLeft(rincian).dy);

    // Kelompok Tunai | Nontunai dan keterangan tiap metode.
    expect(find.text('TUNAI'), findsWidgets);
    expect(find.text('NONTUNAI'), findsOneWidget);
    expect(find.text('Hitung kembalian'), findsOneWidget);

    // Ubin metode selebar kolom Cara bayar (bukan chip yang menyusut mengikuti isi).
    final lebarKolom = tester.getSize(caraBayar).width;
    final lebarUbin = tester.getSize(find.widgetWithText(ChoiceChip, 'EDC BCA')).width;
    expect(lebarUbin, greaterThan(lebarKolom - 40));

    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-345: tunai di tiga kolom, uang cepat tersorot dan kembalian besar muncul tanpa gulir', (tester) async {
    final u = await MasukJual(tester, const Size(1280, 900));
    await BukaBayar(tester);
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'Tunai'));

    expect(find.byKey(const ValueKey('KembalianBayar')), findsNothing, reason: 'Belum ada uang diterima.');
    await Ketuk(tester, find.widgetWithText(OutlinedButton, 'Rp 100.000'));
    expect(find.byKey(const ValueKey('KembalianBayar')), findsOneWidget);
    expect(find.text('Kembalian'), findsOneWidget);

    // Tombol "000" tidak terpecah menjadi dua baris di papan sempit.
    expect(tester.getSize(find.widgetWithText(OutlinedButton, '000')).height, lessThanOrEqualTo(60));
    final gulir = tester.state<ScrollableState>(
      find.descendant(of: find.byKey(const ValueKey('GulirPembayaranBayar')), matching: find.byType(Scrollable)).first,
    );
    expect(
      gulir.position.maxScrollExtent,
      0,
      reason: 'Rincian tunai muat satu layar: ${gulir.position.maxScrollExtent}',
    );

    // Tombol bayar ada di dasar kolom rincian, bukan bilah penuh di bawah layar.
    final bilah = find.byKey(const ValueKey('BilahAksiBayar'));
    final rincian = find.byKey(const ValueKey('PanelPembayaranBayar'));
    expect(find.descendant(of: rincian, matching: bilah), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-364: tablet 1240dp (area kerja 960 sampai 1039dp) juga tiga kolom, tanpa overflow', (tester) async {
    final u = await MasukJual(tester, const Size(1240, 800));
    await BukaBayar(tester);

    final pesanan = find.byKey(const ValueKey('PanelPesananBayar'));
    final caraBayar = find.byKey(const ValueKey('PanelCaraBayar'));
    final rincian = find.byKey(const ValueKey('PanelPembayaranBayar'));
    expect(caraBayar, findsOneWidget, reason: 'Cara bayar harus di kolom tengah di tablet 10 inci.');
    expect(tester.getTopLeft(pesanan).dx, lessThan(tester.getTopLeft(caraBayar).dx));
    expect(tester.getTopLeft(caraBayar).dx, lessThan(tester.getTopLeft(rincian).dx));
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'Tunai'));
    await Ketuk(tester, find.widgetWithText(OutlinedButton, 'Rp 100.000'));
    expect(find.byKey(const ValueKey('KembalianBayar')), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-345: 800dp tetap dua kolom tanpa kolom Cara bayar, ubin metode tetap ChoiceChip', (tester) async {
    final u = await MasukJual(tester, const Size(800, 1280));
    await BukaBayar(tester);

    expect(find.byKey(const ValueKey('PanelCaraBayar')), findsNothing);
    expect(find.widgetWithText(ChoiceChip, 'Tunai'), findsOneWidget);
    expect(find.widgetWithText(ChoiceChip, 'QRIS'), findsOneWidget);
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'Tunai'));
    await Ketuk(tester, find.widgetWithText(OutlinedButton, 'Rp 100.000'));
    expect(find.byKey(const ValueKey('KembalianBayar')), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('D-345: 360dp satu kolom, ubin dua per baris tanpa overflow', (tester) async {
    final u = await MasukJual(tester, const Size(360, 740));
    await BukaBayar(tester);

    expect(find.byKey(const ValueKey('PanelCaraBayar')), findsNothing);
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'Tunai'));
    await Ketuk(tester, find.widgetWithText(OutlinedButton, 'Rp 100.000'));
    expect(find.byKey(const ValueKey('KembalianBayar')), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });
}
