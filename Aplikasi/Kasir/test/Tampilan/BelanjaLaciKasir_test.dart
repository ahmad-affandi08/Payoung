import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:inti/Inti.dart';
import 'package:kasir/Tampilan/RuangKerja/RuangKerja.dart';

import '../Pendukung/KatalogUji.dart';
import '../Pendukung/LingkunganUji.dart';
import '../Pendukung/PasangAplikasi.dart';

/// D-381: kas keluar "Belanja stok dari uang laci" bisa sekaligus mencatat barang yang dibeli (offline). Barang ikut di
/// item outbox `MutasiKas.Catat` yang sama, total barang tidak boleh melebihi uang yang keluar. Biaya parkir/bensin dari
/// uang yang sama jadi kas keluar berkategori biaya tersendiri (masuk beban, bukan stok). Diuji di 360/800/1280 dp.
void main() {
  Future<void> Ketuk(WidgetTester tester, Finder finder) async {
    await tester.ensureVisible(finder);
    await Tunggu(tester, const Duration(milliseconds: 60));
    await tester.ensureVisible(finder);
    await tester.pump();
    await tester.tap(finder);
    await Tunggu(tester);
  }

  Future<LingkunganUji> BukaKasKeluarBelanjaLaci(
    WidgetTester tester,
    Size ukuran, {
    Map<String, Object?>? katalog,
  }) async {
    final u = LingkunganUji.Buat();
    await tester.runAsync(() async {
      await u.SiapkanAktif();
      await u.shift.BukaShift(kasir: await u.Staf('Rina Wulandari'), kasAwal: Uang.DariBulat(500000));
    });
    u.server.penangan = (p) async {
      if (p.url.path.endsWith('/data-awal')) {
        final data = DataAwalUji();
        data['KategoriKas'] = [
          ...data['KategoriKas']! as List,
          {'Uuid': '01K5KATEGORI0000000BELANJA1', 'Nama': 'Belanja stok dari uang laci', 'Jenis': 'Keluar'},
          {'Uuid': '01K5KATEGORI00000000PARK1R', 'Nama': 'Parkir', 'Jenis': 'Keluar'},
        ];
        return JsonUji(data);
      }
      if (p.url.path.endsWith('/katalog')) {
        return JsonUji(katalog ?? KatalogUji());
      }
      throw http.ClientException('offline');
    };
    await PasangAplikasi(tester, u, ukuran: ukuran);
    await Tunggu(tester, const Duration(milliseconds: 600));
    await PilihKasir(tester, 'Rina Wulandari');
    await tester.pump();
    await KetikPin(tester, KasusPin(0)['Pin']! as String);
    await Tunggu(tester);
    await Ketuk(tester, find.text('Kas').last);
    await Ketuk(tester, find.widgetWithText(FilledButton, 'Kas keluar'));
    await Ketuk(tester, find.widgetWithText(ChoiceChip, 'Belanja stok'));
    return u;
  }

  testWidgets('D-387 barang diisi dulu: uang keluar dari laci terisi otomatis dari total barang + biaya (360 dp)', (
    tester,
  ) async {
    final u = await BukaKasKeluarBelanjaLaci(tester, const Size(360, 740));
    await Ketuk(tester, find.text('Tambah barang'));
    await tester.enterText(find.byKey(const ValueKey('CariBarangBelanja')), 'GA-01');
    await Tunggu(tester);
    await Ketuk(tester, find.text('Gula Aren Cair'));
    await tester.enterText(find.byKey(const ValueKey('JumlahBarangBelanja')), '3');
    await tester.enterText(find.widgetWithText(TextField, 'Total harga di nota'), '80000');
    await Ketuk(tester, find.text('Tambahkan'));

    final uang = find.widgetWithText(TextField, 'Uang keluar dari laci');
    expect(tester.widget<TextField>(uang).controller!.text, '80.000');
    expect(find.textContaining('Terisi otomatis dari total barang dan biaya'), findsOneWidget);
    expect(find.text('Barang Rp 80.000'), findsOneWidget, reason: 'Sisa Rp 0 tidak ditulis.');

    await Ketuk(tester, find.text('Tambah biaya'));
    await Ketuk(
      tester,
      find.descendant(of: find.byType(AlertDialog), matching: find.widgetWithText(ChoiceChip, 'Parkir')),
    );
    await tester.enterText(find.widgetWithText(TextField, 'Jumlah biaya'), '5000');
    await Ketuk(tester, find.text('Tambahkan'));
    expect(tester.widget<TextField>(uang).controller!.text, '85.000');

    await Ketuk(tester, find.text('Simpan kas keluar'));
    await Tunggu(tester, const Duration(milliseconds: 400));
    final outbox = await tester.runAsync(() => u.db.select(u.db.outbox).get());
    final kas = [
      for (final o in outbox!.where((o) => o.Jenis == 'MutasiKas.Catat')) jsonDecode(o.Data) as Map<String, dynamic>,
    ];
    expect(kas.singleWhere((d) => d['UuidKategori'] == '01K5KATEGORI0000000BELANJA1')['Jumlah'], '80000.00');
    expect(kas.singleWhere((d) => d['UuidKategori'] == '01K5KATEGORI00000000PARK1R')['Jumlah'], '5000.00');
    // D-457: akhiran "dari uang laci" tidak tampil di kasir, nama aslinya tetap tersimpan.
    expect(find.text('Belanja stok'), findsOneWidget);
    expect(find.textContaining('Belanja stok dari uang laci'), findsNothing);
    final mutasi = await tester.runAsync(() => u.db.select(u.db.mutasiKas).get());
    expect(mutasi!.map((m) => m.NamaKategori), contains('Belanja stok dari uang laci'));
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  testWidgets('jumlah yang jadi pecahan di satuan dasar ditolak di kasir (1,5 kg x 15 butir = 22,5 butir)', (
    tester,
  ) async {
    const kg = '01K5SAT000000000000KILO0001';
    final katalog = KatalogUji();
    katalog['Satuan'] = [
      ...(katalog['Satuan']! as List<Object?>),
      {'Uuid': kg, 'Nama': 'Kilogram', 'Simbol': 'kg', 'BolehDesimal': true},
    ];
    katalog['ProdukSatuan'] = [
      ...(katalog['ProdukSatuan']! as List<Object?>),
      SatuanProdukUji('01K5PS00000000000GULAPCS001', UuidUji.gulaAren, UuidUji.satuanPcs),
      SatuanProdukUji('01K5PS00000000000GULAKG0001', UuidUji.gulaAren, kg, konversi: '15', bawaan: false),
    ];
    final u = await BukaKasKeluarBelanjaLaci(tester, const Size(360, 740), katalog: katalog);
    await Ketuk(tester, find.text('Tambah barang'));
    await tester.enterText(find.byKey(const ValueKey('CariBarangBelanja')), 'GA-01');
    await Tunggu(tester);
    await Ketuk(tester, find.text('Gula Aren Cair'));
    await Ketuk(tester, find.byType(DropdownButtonFormField<String>));
    await Ketuk(tester, find.text('Kilogram').last);
    await tester.enterText(find.byKey(const ValueKey('JumlahBarangBelanja')), '1,5');
    await tester.enterText(find.widgetWithText(TextField, 'Total harga di nota'), '50000');
    await Ketuk(tester, find.text('Tambahkan'));
    expect(find.textContaining('1,5 Kilogram = 22,5 Pcs'), findsOneWidget);
    expect(
      find.text('Tambahkan'),
      findsOneWidget,
      reason: 'Dialog tetap terbuka sampai jumlahnya bulat di satuan dasar.',
    );

    // "1.000" tidak ditebak menjadi 1.
    await tester.enterText(find.byKey(const ValueKey('JumlahBarangBelanja')), '1.000');
    await Ketuk(tester, find.text('Tambahkan'));
    expect(find.textContaining('Jangan pakai titik'), findsOneWidget);

    await tester.enterText(find.byKey(const ValueKey('JumlahBarangBelanja')), '2');
    await Ketuk(tester, find.text('Tambahkan'));
    expect(find.text('Tambahkan'), findsNothing);
    expect(find.textContaining('Barang Rp 50.000'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });

  for (final ukuran in const [Size(1280, 900), Size(800, 1000), Size(360, 740)]) {
    testWidgets('kas keluar belanja laci + barang masuk outbox yang sama (${ukuran.width.toInt()} dp)', (tester) async {
      final u = LingkunganUji.Buat();
      await tester.runAsync(() async {
        await u.SiapkanAktif();
        await u.shift.BukaShift(kasir: await u.Staf('Rina Wulandari'), kasAwal: Uang.DariBulat(500000));
      });
      u.server.penangan = (p) async {
        if (p.url.path.endsWith('/data-awal')) {
          final data = DataAwalUji();
          data['KategoriKas'] = [
            ...data['KategoriKas']! as List,
            {'Uuid': '01K5KATEGORI0000000BELANJA1', 'Nama': 'Belanja stok dari uang laci', 'Jenis': 'Keluar'},
            {'Uuid': '01K5KATEGORI00000000PARK1R', 'Nama': 'Parkir', 'Jenis': 'Keluar'},
            {'Uuid': '01K5KATEGORI0000000HUTANG01', 'Nama': 'Bayar hutang pemasok dari uang laci', 'Jenis': 'Keluar'},
          ];
          return JsonUji(data);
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

      await Ketuk(tester, find.text('Kas').last);
      await Ketuk(tester, find.widgetWithText(FilledButton, 'Kas keluar'));
      await Ketuk(tester, find.widgetWithText(ChoiceChip, 'Belanja stok'));
      expect(find.byKey(const ValueKey('BarangBelanjaLaci')), findsOneWidget);
      await tester.enterText(find.widgetWithText(TextField, 'Uang keluar dari laci'), '50000');

      // Tambah barang: produk menu (resep) tidak ditawarkan, bahan baku ditemukan lewat SKU.
      await Ketuk(tester, find.text('Tambah barang'));
      await tester.enterText(find.byKey(const ValueKey('CariBarangBelanja')), 'kopi susu');
      await Tunggu(tester);
      expect(find.text('Barang tidak ditemukan, atau bukan barang berstok.'), findsOneWidget);
      await tester.enterText(find.byKey(const ValueKey('CariBarangBelanja')), 'GA-01');
      await Tunggu(tester);
      await Ketuk(tester, find.text('Gula Aren Cair'));
      await tester.enterText(find.byKey(const ValueKey('JumlahBarangBelanja')), '3');
      await Ketuk(tester, find.text('Tambahkan'));
      expect(find.text('Isi total harga dari nota.'), findsOneWidget);
      await tester.enterText(find.widgetWithText(TextField, 'Total harga di nota'), '80000');
      await Ketuk(tester, find.text('Tambahkan'));

      // Melebihi uang yang keluar: ringkasan memperingatkan dan simpan ditolak.
      expect(find.textContaining('Melebihi uang yang keluar'), findsOneWidget);
      await Ketuk(tester, find.text('Simpan kas keluar'));
      expect(find.textContaining('melebihi uang yang keluar'), findsWidgets);

      await tester.enterText(find.widgetWithText(TextField, 'Uang keluar dari laci'), '100000');
      await Tunggu(tester);
      expect(find.text('Barang Rp 80.000 | Sisa uang Rp 20.000'), findsOneWidget);

      // Biaya parkir dari uang yang sama: kategori uang laci tidak ditawarkan sebagai biaya.
      await Ketuk(tester, find.text('Tambah biaya'));
      expect(find.widgetWithText(ChoiceChip, 'Belanja stok'), findsOneWidget, reason: 'Hanya di lembar.');
      expect(find.widgetWithText(ChoiceChip, 'Bayar hutang pemasok'), findsOneWidget, reason: 'Hanya di lembar.');
      await Ketuk(tester, find.text('Tambahkan'));
      expect(find.text('Pilih jenis biaya.'), findsOneWidget);
      await Ketuk(
        tester,
        find.descendant(of: find.byType(AlertDialog), matching: find.widgetWithText(ChoiceChip, 'Parkir')),
      );
      await tester.enterText(find.widgetWithText(TextField, 'Jumlah biaya'), '5000');
      await Ketuk(tester, find.text('Tambahkan'));
      expect(find.text('Barang Rp 80.000 | Biaya Rp 5.000 | Sisa uang Rp 15.000'), findsOneWidget);
      await Ketuk(tester, find.text('Simpan kas keluar'));
      await Tunggu(tester, const Duration(milliseconds: 400));

      // Dua kas keluar dari satu simpan: belanja (uang dikurangi biaya, membawa barang) dan Parkir.
      final outbox = await tester.runAsync(() => u.db.select(u.db.outbox).get());
      final kas = [
        for (final o in outbox!.where((o) => o.Jenis == 'MutasiKas.Catat')) jsonDecode(o.Data) as Map<String, dynamic>,
      ];
      expect(kas, hasLength(2));
      final belanja = kas.singleWhere((d) => d['UuidKategori'] == '01K5KATEGORI0000000BELANJA1');
      final parkir = kas.singleWhere((d) => d['UuidKategori'] == '01K5KATEGORI00000000PARK1R');
      expect(belanja['Jumlah'], '95000.00');
      expect(belanja['Barang'], [
        {'UuidProduk': UuidUji.gulaAren, 'Jumlah': '3.0000', 'Total': '80000.00'},
      ]);
      expect(parkir['Jumlah'], '5000.00');
      expect(parkir.containsKey('Barang'), isFalse);
      expect(tester.takeException(), isNull);
      await Lepas(tester, u);
    });
  }
}
