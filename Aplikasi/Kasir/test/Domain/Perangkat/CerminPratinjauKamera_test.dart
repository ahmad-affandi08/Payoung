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
}
