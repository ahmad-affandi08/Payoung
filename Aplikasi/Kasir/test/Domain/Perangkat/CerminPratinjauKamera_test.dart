import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Domain/Perangkat/PemindaiKamera.dart';

/// Pratinjau kamera depan dicerminkan seperti cermin supaya posisi kasir di layar sama dengan posisinya di depan
/// kamera. Hanya Android yang perlu: iOS sudah mencerminkannya sendiri, dan kamera belakang tidak pernah dicerminkan.
void main() {
  test('kamera depan Android dicerminkan', () {
    expect(PerluCerminkanPratinjau(arah: ArahKamera.Depan, android: true), isTrue);
  });

  test('kamera depan iOS tidak dicerminkan lagi karena sudah dicerminkan sistem', () {
    expect(PerluCerminkanPratinjau(arah: ArahKamera.Depan, android: false), isFalse);
  });

  test('kamera belakang tidak pernah dicerminkan', () {
    expect(PerluCerminkanPratinjau(arah: ArahKamera.Belakang, android: true), isFalse);
    expect(PerluCerminkanPratinjau(arah: ArahKamera.Belakang, android: false), isFalse);
  });

  testWidgets('D-356: berganti arah kamera tidak mencabut widget kamera (state tetap, kamera tidak dimulai ulang)', (
    tester,
  ) async {
    final cerminkan = ValueNotifier(false);
    addTearDown(cerminkan.dispose);
    await tester.pumpWidget(
      ValueListenableBuilder<bool>(
        valueListenable: cerminkan,
        builder: (_, nilai, kamera) => CerminkanPratinjau(cerminkan: nilai, child: kamera!),
        child: const _KameraTiruan(),
      ),
    );
    final awal = tester.state<_KameraTiruanState>(find.byType(_KameraTiruan));

    cerminkan.value = true;
    await tester.pump();
    cerminkan.value = false;
    await tester.pump();

    expect(tester.state<_KameraTiruanState>(find.byType(_KameraTiruan)), same(awal));
    expect(awal.dimulai, 1);
  });
}

/// Pengganti widget kamera: menghitung berapa kali dipasang (MobileScanner menyalakan kamera di initState).
class _KameraTiruan extends StatefulWidget {
  const _KameraTiruan();

  @override
  State<_KameraTiruan> createState() => _KameraTiruanState();
}

class _KameraTiruanState extends State<_KameraTiruan> {
  int dimulai = 0;

  @override
  void initState() {
    super.initState();
    dimulai++;
  }

  @override
  Widget build(BuildContext context) => const SizedBox();
}
