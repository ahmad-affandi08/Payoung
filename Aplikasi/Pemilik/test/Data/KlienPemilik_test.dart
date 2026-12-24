import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:klien_api/KlienApi.dart';
import 'package:pemilik/Data/KlienPemilik.dart';

/// Jawaban yang bukan dari server Payoung (login wifi, WAF, hosting) tidak boleh dianggap sesi berakhir atau berhasil,
/// dan klien berhenti menarik data selama diblokir (D-389).
void main() {
  late List<http.Request> permintaan;
  late http.Response jawaban;
  late DateTime sekarang;
  late KlienPemilik klien;

  setUp(() {
    permintaan = [];
    sekarang = DateTime(2026, 12, 25, 9);
    klien = KlienPemilik(
      alamatDasar: Uri.parse('https://contoh.test/'),
      versiAplikasi: '1.0.0',
      ambilToken: () => 'token',
      ambilTenant: () => 'T1',
      ambilWaktu: () => sekarang,
      klien: MockClient((p) async {
        permintaan.add(p);
        return jawaban;
      }),
    );
  });

  http.Response Html(int status, [Map<String, String> header = const {}]) =>
      http.Response('<html>Masuk ke wifi</html>', status, headers: {'content-type': 'text/html', ...header});

  test('401 berhalaman HTML = penolakan perantara. 401 berbadan Galat membawa kode server', () async {
    jawaban = Html(401);
    await expectLater(
      klien.AmbilPerangkat(),
      throwsA(isA<GalatApi>().having((g) => g.CekGalatPerantara(), 'perantara', isTrue)),
    );
    jawaban = http.Response('{"Galat":{"Kode":"TokenTidakValid","Pesan":"Sesi berakhir."}}', 401);
    await expectLater(
      klien.AmbilPerangkat(),
      throwsA(isA<GalatApi>().having((g) => g.CekGalatPerantara(), 'perantara', isFalse)),
    );
  });

  test('halaman HTML 200 dan pengalihan bukan keberhasilan. Badan kosong 204 tetap berhasil', () async {
    for (final status in [200, 302]) {
      jawaban = Html(status);
      await expectLater(klien.TandaiNotifikasiDibaca(semua: true), throwsA(isA<GalatJaringan>()));
    }
    jawaban = http.Response('', 204);
    await klien.TandaiNotifikasiDibaca(semua: true);
  });

  test('errors kosong tidak melempar StateError', () async {
    jawaban = http.Response('{"message":"Tidak valid","errors":{}}', 422);
    await expectLater(klien.AmbilPerangkat(), throwsA(isA<GalatApi>()));
  });

  test('403 HTML menahan pengambilan data 15 lalu 30 detik, aksi tetap dicoba, dan keberhasilan melepasnya', () async {
    Future<void> Tarik() => expectLater(klien.AmbilPerangkat(), throwsA(isA<GalatJaringan>()));

    jawaban = Html(403);
    await Tarik();
    await Tarik();
    expect(permintaan, hasLength(1), reason: 'Tarikan kedua ditahan tanpa menyentuh jaringan.');

    sekarang = sekarang.add(const Duration(seconds: 16));
    await Tarik();
    expect(permintaan, hasLength(2));
    sekarang = sekarang.add(const Duration(seconds: 16));
    await Tarik();
    expect(permintaan, hasLength(2), reason: 'Penolakan kedua menahan lebih lama.');

    jawaban = http.Response('', 204);
    await klien.TandaiNotifikasiDibaca(semua: true);
    jawaban = http.Response('{"Perangkat":[]}', 200);
    expect(await klien.AmbilPerangkat(), isEmpty);
  });

  test('Retry-After diikuti paling lama 10 menit. 403 izin dari Payoung tidak menahan', () async {
    jawaban = Html(429, {'retry-after': '86400'});
    await expectLater(klien.AmbilPerangkat(), throwsA(isA<GalatJaringan>()));
    jawaban = http.Response('{"Galat":{"Kode":"TanpaIzin","Pesan":"Tidak berizin."}}', 403);
    sekarang = sekarang.add(const Duration(minutes: 9));
    await expectLater(klien.AmbilPerangkat(), throwsA(isA<GalatJaringan>()));
    sekarang = sekarang.add(const Duration(minutes: 2));
    for (var i = 0; i < 2; i++) {
      await expectLater(klien.AmbilPerangkat(), throwsA(isA<GalatApi>()));
    }
    expect(permintaan, hasLength(3));
  });
}
