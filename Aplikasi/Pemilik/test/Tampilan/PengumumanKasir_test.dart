import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:pemilik/Data/PenyimpanSesi.dart';

import '../Pendukung/PasangPemilik.dart';

/// D-391: pemilik mengirim pengumuman ke layar kasir semua outlet dari tab Lainnya, melihat yang aktif, dan mencabutnya.
void main() {
  late ServerTiruan server;
  late PenyimpanSesiMemori sesi;
  late List<Map<String, Object?>> aktif;

  setUp(() {
    server = ServerTiruan();
    sesi = PenyimpanSesiMemori()
      ..isi[PenyimpanSesi.kunciToken] = '5|rahasia'
      ..isi[PenyimpanSesi.kunciTenant] = 'T1';
    aktif = [];
  });

  Future<http.Response> Penangan(http.Request p) async {
    final jalur = p.url.path.replaceFirst('/api/pemilik/v1/', '');
    if (jalur == 'pengumuman-kasir' && p.method == 'POST') {
      final isi = jsonDecode(p.body) as Map<String, Object?>;
      final baru = {
        'Uuid': 'N${aktif.length + 1}',
        'Judul': isi['Judul'],
        'Isi': isi['Isi'],
        'TampilSampai': '2026-09-27T03:00:00Z',
      };
      aktif.add(baru);
      return JsonUji({'Pengumuman': baru}, 201);
    }
    if (jalur.startsWith('pengumuman-kasir/') && p.method == 'DELETE') {
      aktif.removeWhere((a) => a['Uuid'] == jalur.split('/').last);
      return JsonUji({'Dicabut': true});
    }
    return switch (jalur) {
      'profil' => JsonUji({
        'Pengguna': {'Nama': 'Bu Sari'},
        'Tenant': [
          {'Uuid': 'T1', 'Nama': 'Kopi Senja', 'Pemilik': true},
        ],
      }),
      'dasbor' => JsonUji(DasborUji()),
      'pengumuman-kasir' => JsonUji({'Pengumuman': aktif}),
      _ => JsonUji({}, 404),
    };
  }

  testWidgets('kirim pengumuman ke kasir lalu cabut', (tester) async {
    server.penangan = Penangan;
    await PasangPemilik(tester, server: server, sesi: sesi);
    await tester.tap(find.text('Lainnya'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Pengumuman ke kasir'), 200);
    await tester.tap(find.text('Pengumuman ke kasir'));
    await tester.pumpAndSettle();

    expect(find.text('Belum ada pengumuman aktif.'), findsOneWidget);
    expect(
      tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Kirim ke semua kasir')).onPressed,
      isNull,
      reason: 'Judul dan isi wajib diisi.',
    );

    await tester.enterText(find.widgetWithText(TextField, 'Judul'), 'Rapat jam 3');
    await tester.enterText(find.widgetWithText(TextField, 'Isi pesan'), 'Kumpul di outlet utama.');
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'Kirim ke semua kasir'));
    await tester.pumpAndSettle();

    final kirim = server.permintaan.lastWhere((p) => p.method == 'POST' && p.url.path.endsWith('/pengumuman-kasir'));
    expect(jsonDecode(kirim.body), {'Judul': 'Rapat jam 3', 'Isi': 'Kumpul di outlet utama.', 'LamaHari': 1});
    expect(find.text('Pengumuman dikirim ke kasir.'), findsOneWidget);
    expect(find.text('Rapat jam 3'), findsOneWidget);

    await tester.tap(find.byTooltip('Cabut pengumuman'));
    await tester.pumpAndSettle();
    expect(find.text('Cabut "Rapat jam 3"?'), findsOneWidget);
    await tester.tap(find.widgetWithText(FilledButton, 'Ya, cabut'));
    await tester.pumpAndSettle();

    expect(aktif, isEmpty);
    expect(find.text('Belum ada pengumuman aktif.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
