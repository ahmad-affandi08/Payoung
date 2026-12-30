import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:inti/Inti.dart';
import 'package:kasir/Tampilan/RuangKerja/RuangKerja.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Pendukung/KatalogUji.dart';
import '../Pendukung/LingkunganUji.dart';
import '../Pendukung/PasangAplikasi.dart';

/// F-18 bagian 2 di layar Jual: kasir memilih staf yang melayani sekali di halaman Bayar (D-461); penjualan membawa `Baris.Staf`.
void main() {
  final dataAwal = DataAwalUji(
    karyawan: [
      {'Uuid': '01K5KRY0000000000000000001', 'Nama': 'Maya Senior', 'Jabatan': 'Barista'},
      {'Uuid': '01K5KRY0000000000000000002', 'Nama': 'Dewi Junior', 'Jabatan': null},
    ],
  );

  for (final (nama, ukuran) in [
    ('360', const Size(360, 740)),
    ('800', const Size(800, 1280)),
    ('1280', const Size(1280, 900)),
  ]) {
    testWidgets('pilih dua staf di halaman Bayar → outbox Baris.Staf ($nama dp)', (tester) async {
      final u = LingkunganUji.Buat();
      await tester.runAsync(() async {
        await u.SiapkanAktif(dataAwal: dataAwal);
        await u.shift.BukaShift(kasir: await u.Staf('Rina Wulandari'), kasAwal: Uang.DariBulat(500000));
      });
      u.server.penangan = (p) async {
        if (p.url.path.endsWith('/data-awal')) {
          return JsonUji(dataAwal);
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

      Future<void> Ketuk(Finder f) async {
        await tester.ensureVisible(f);
        await tester.pump();
        await tester.tap(f);
        await Tunggu(tester);
      }

      final americano = find.byWidgetPredicate((w) => w is UbinProduk && w.nama == 'Americano Panas');
      await Ketuk(americano);
      await Ketuk(americano);
      if (ukuran.width < 600) {
        await Ketuk(find.textContaining('Keranjang |').first);
      }
      // D-461: keranjang tidak lagi memuat pilihan staf, jadi tidak bisa tersenggol.
      expect(find.byType(BarisKeranjang), findsOneWidget);
      expect(find.text('Dilayani oleh'), findsNothing);
      expect(find.textContaining('Maya'), findsNothing);

      await Ketuk(find.widgetWithText(FilledButton, 'Bayar').last);
      // Halaman Bayar: satu baris, nama karyawan baru muncul setelah baris itu diketuk.
      final baris = find.byKey(const ValueKey('StafBayar'));
      expect(find.descendant(of: baris, matching: find.text('Belum dipilih')), findsOneWidget);
      expect(find.textContaining('Maya'), findsNothing);
      await Ketuk(baris);
      await Ketuk(find.byKey(const ValueKey('Staf-Maya Senior')));
      await Ketuk(find.widgetWithText(TextButton, 'Batal'));
      expect(find.descendant(of: baris, matching: find.text('Belum dipilih')), findsOneWidget);

      await Ketuk(baris);
      await Ketuk(find.byKey(const ValueKey('Staf-Maya Senior')));
      await Ketuk(find.byKey(const ValueKey('Staf-Dewi Junior')));
      await Ketuk(find.widgetWithText(FilledButton, 'Simpan'));
      expect(find.descendant(of: baris, matching: find.text('Maya Senior, Dewi Junior')), findsOneWidget);

      await Ketuk(find.widgetWithText(ChoiceChip, 'Tunai'));
      await Ketuk(find.widgetWithText(FilledButton, 'Uang pas'));
      expect(find.text('Pembayaran berhasil'), findsOneWidget);

      final outbox = await tester.runAsync(() => u.db.select(u.db.outbox).get());
      final data = jsonDecode(outbox!.firstWhere((o) => o.Jenis == 'Penjualan.Buat').Data) as Map<String, Object?>;
      final item = (data['Baris']! as List<Object?>).single! as Map<String, Object?>;
      expect(item['Staf'], ['01K5KRY0000000000000000001', '01K5KRY0000000000000000002']);
      expect(item['Jumlah'], '2.0000');
      expect(tester.takeException(), isNull);
      await Lepas(tester, u);
    });
  }

  testWidgets('D-461: toko tanpa aturan komisi (daftar karyawan kosong) tidak melihat "Dilayani oleh"', (tester) async {
    final tanpaKaryawan = DataAwalUji(karyawan: const []);
    final u = LingkunganUji.Buat();
    await tester.runAsync(() async {
      await u.SiapkanAktif(dataAwal: tanpaKaryawan);
      await u.shift.BukaShift(kasir: await u.Staf('Rina Wulandari'), kasAwal: Uang.DariBulat(500000));
    });
    u.server.penangan = (p) async => p.url.path.endsWith('/data-awal')
        ? JsonUji(tanpaKaryawan)
        : p.url.path.endsWith('/katalog')
        ? JsonUji(KatalogUji())
        : throw http.ClientException('offline');
    await PasangAplikasi(tester, u, ukuran: const Size(1280, 900));
    await Tunggu(tester, const Duration(milliseconds: 600));
    await PilihKasir(tester, 'Rina Wulandari');
    await tester.pump();
    await KetikPin(tester, KasusPin(0)['Pin']! as String);
    await Tunggu(tester);

    await tester.tap(find.byWidgetPredicate((w) => w is UbinProduk && w.nama == 'Americano Panas'));
    await Tunggu(tester);
    await tester.tap(find.widgetWithText(FilledButton, 'Bayar'));
    await Tunggu(tester);
    expect(find.byKey(const ValueKey('PelangganBayar')), findsOneWidget);
    expect(find.text('Dilayani oleh'), findsNothing);
    expect(tester.takeException(), isNull);
    await Lepas(tester, u);
  });
}
