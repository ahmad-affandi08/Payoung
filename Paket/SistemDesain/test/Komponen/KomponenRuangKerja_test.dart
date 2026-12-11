import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sistem_desain/SistemDesain.dart';

void main() {
  Future<void> Pasang(WidgetTester tester, Widget anak, {double lebar = 360}) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = Size(lebar, 200);
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: BuatTema(),
        home: Scaffold(
          body: Align(alignment: Alignment.bottomCenter, child: anak),
        ),
      ),
    );
  }

  testWidgets('BilahStatus: status selalu berteks, warna ikon dari token nada, bisa diketuk', (tester) async {
    var diketuk = 0;
    await Pasang(
      tester,
      BilahStatus(
        saatDiketuk: () => diketuk++,
        item: const [
          ItemBilahStatus(ikon: Icons.wifi_off, teks: 'Offline', nada: NadaStatus.Peringatan),
          ItemBilahStatus(ikon: Icons.cloud_upload_outlined, teks: '12 belum terkirim', nada: NadaStatus.Peringatan),
          ItemBilahStatus(ikon: Icons.print_disabled_outlined, teks: 'Printer belum diatur'),
          ItemBilahStatus(ikon: Icons.schedule, teks: 'Shift 08.00'),
        ],
      ),
    );

    expect(tester.takeException(), isNull, reason: 'Tidak meluap di lebar 360dp. Teks panjang dipotong.');
    expect(find.text('Offline'), findsOneWidget);
    final ikon = tester.widget<Icon>(find.byIcon(Icons.wifi_off));
    expect(ikon.color, TokenWarna.bawaan.peringatan);
    expect(tester.getSize(find.byType(BilahStatus)).height, greaterThanOrEqualTo(TokenJarak.targetSentuh));

    await tester.tap(find.byType(BilahStatus));
    expect(diketuk, 1);
  });

  testWidgets('PanelTugas: judul, tombol Tutup & Esc menutup. Samping selebar 400, lembar selebar layar', (
    tester,
  ) async {
    var ditutup = 0;
    await Pasang(
      tester,
      PanelTugas(judul: 'Kas masuk', saatTutup: () => ditutup++, anak: const TextField(autofocus: true)),
      lebar: 1280,
    );
    expect(find.text('Kas masuk'), findsOneWidget);
    expect(tester.getSize(find.byType(PanelTugas)).width, PanelTugas.lebarSamping);

    await tester.tap(find.byTooltip('Tutup'));
    expect(ditutup, 1);

    await tester.pump();
    await tester.sendKeyEvent(LogicalKeyboardKey.escape);
    expect(ditutup, 2);

    await Pasang(
      tester,
      PanelTugas(
        judul: 'Setoran',
        saatTutup: () {},
        tataLetak: TataLetakPanel.Lembar,
        anak: const SizedBox(height: 100),
      ),
    );
    expect(tester.getSize(find.byType(PanelTugas)).width, 360);
  });

  testWidgets(
    'PanelTugas Dialog (D-402): jendela di tengah selebar maks. 720, isi mengatur gulir dan kakinya sendiri',
    (tester) async {
      await Pasang(
        tester,
        Center(
          child: PanelTugas(
            judul: 'Kas keluar',
            saatTutup: () {},
            tataLetak: TataLetakPanel.Dialog,
            anak: Column(
              children: [
                Expanded(child: SingleChildScrollView(child: Container(height: 2000))),
                const KakiPanelTugas(anak: Text('Simpan')),
              ],
            ),
          ),
        ),
        lebar: 1280,
      );
      final kotak = tester.getRect(find.byType(PanelTugas));
      expect(kotak.width, PanelTugas.lebarDialog);
      expect(kotak.height, lessThanOrEqualTo(PanelTugas.tinggiDialogMaks));
      expect(kotak.center.dx, closeTo(640, 1), reason: 'Berada di tengah layar.');
      expect(find.text('Simpan'), findsOneWidget, reason: 'Kaki tetap terlihat walau isi 2000dp.');
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('PanelTugas Layar (D-402): memenuhi seluruh area, tanpa bentuk lembar', (tester) async {
    await Pasang(
      tester,
      PanelTugas(
        judul: 'Es Kopi Susu Aren',
        saatTutup: () {},
        tataLetak: TataLetakPanel.Layar,
        anak: Column(
          children: [
            const Expanded(child: SizedBox.shrink()),
            const KakiPanelTugas(anak: Text('Tambah')),
          ],
        ),
      ),
    );
    final layar = tester.view.physicalSize / tester.view.devicePixelRatio;
    expect(tester.getSize(find.byType(PanelTugas)), layar);
    expect(find.text('Tambah'), findsOneWidget);
  });
}
