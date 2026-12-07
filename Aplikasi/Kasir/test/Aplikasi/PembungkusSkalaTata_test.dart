import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Aplikasi/PembungkusSkalaTata.dart';
import 'package:kasir/Domain/Perangkat/PengaturanPerangkat.dart';

/// D-364: ukuran tampilan Kecil dan Sangat kecil mengecilkan seluruh tata letak supaya layar sempit terasa lebih luas.
void main() {
  // Jendela uji 1000x600 supaya sama dengan `MediaQueryData` yang dipasang di tiap tes.
  void PasangJendela(WidgetTester tester) {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(1000, 600);
    addTearDown(tester.view.reset);
  }

  Future<Size> UkuranDilihatAnak(WidgetTester tester, double skala) async {
    PasangJendela(tester);
    Size? dilihat;
    await tester.pumpWidget(
      MediaQuery(
        data: const MediaQueryData(size: Size(1000, 600)),
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: PembungkusSkalaTata(
            skala: skala,
            child: Builder(
              builder: (context) {
                dilihat = MediaQuery.of(context).size;
                return const SizedBox.expand();
              },
            ),
          ),
        ),
      ),
    );
    return dilihat!;
  }

  testWidgets('skala 1 tidak mengubah ukuran yang dilihat anak', (tester) async {
    expect(await UkuranDilihatAnak(tester, 1), const Size(1000, 600));
  });

  testWidgets('skala 0,85 membuat anak melihat layar 17,6% lebih luas', (tester) async {
    final ukuran = await UkuranDilihatAnak(tester, 0.85);
    expect(ukuran.width, closeTo(1000 / 0.85, 0.001));
    expect(ukuran.height, closeTo(600 / 0.85, 0.001));
  });

  testWidgets('sentuhan tetap tepat di layar yang diperkecil', (tester) async {
    PasangJendela(tester);
    var diketuk = 0;
    await tester.pumpWidget(
      MediaQuery(
        data: const MediaQueryData(size: Size(1000, 600)),
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: PembungkusSkalaTata(
            skala: 0.75,
            child: Align(
              alignment: Alignment.topLeft,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => diketuk++,
                child: const SizedBox(key: ValueKey('Tombol'), width: 200, height: 100),
              ),
            ),
          ),
        ),
      ),
    );
    // Tombol 200x100 pada kanvas 1333x800 tampil 150x75 di layar 1000x600.
    final tombol = find.byKey(const ValueKey('Tombol'));
    final tampil = tester.getBottomRight(tombol) - tester.getTopLeft(tombol);
    expect(tampil.dx, closeTo(150, 0.001));
    expect(tampil.dy, closeTo(75, 0.001));
    await tester.tapAt(const Offset(140, 70));
    expect(diketuk, 1);
    await tester.tapAt(const Offset(160, 80));
    expect(diketuk, 1, reason: 'Di luar tombol yang sudah diperkecil.');
  });

  test('UkuranTampilan: Kecil dan Sangat kecil hanya memperkecil tata letak, Besar hanya memperbesar teks', () {
    expect(UkuranTampilan.Kecil.skalaTata, 0.85);
    expect(UkuranTampilan.SangatKecil.skalaTata, 0.75);
    expect(UkuranTampilan.Normal.skalaTata, 1);
    expect(UkuranTampilan.Besar.skalaTata, 1);
    expect(UkuranTampilan.Besar.skalaTeks, 1.15);
    expect(UkuranTampilan.Kecil.skalaTeks, 1);
  });
}
