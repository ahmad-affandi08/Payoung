import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:pemilik/Aplikasi/KunciAplikasi.dart';
import 'package:pemilik/Aplikasi/Penyedia.dart';
import 'package:pemilik/Data/KunciPerangkat.dart';
import 'package:pemilik/Data/NotifikasiPush.dart';
import 'package:pemilik/Data/PenyimpanSesi.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Pendukung/PasangPemilik.dart';

class PushTiruan implements NotifikasiPush {
  @override
  Future<String?> AmbilToken() async => 'fcm-1';

  @override
  Stream<String> get tokenBerubah => const Stream.empty();

  @override
  Stream<PesanPush> get pesanMasuk => const Stream.empty();

  @override
  Stream<PesanPush> get pesanDibuka => const Stream.empty();

  @override
  Future<PesanPush?> AmbilPesanAwal() async => null;
}

/// Sesi, pantauan antrean, dan pendaftaran push tetap benar saat jaringan bermasalah, aplikasi di latar, atau terkunci.
void main() {
  late ServerTiruan server;
  late PenyimpanSesiMemori sesi;
  late DateTime sekarang;
  late bool online;

  int Hitung(String jalur) => server.permintaan.where((p) => p.url.path == '/api/pemilik/v1/$jalur').length;

  setUp(() {
    server = ServerTiruan();
    sekarang = DateTime(2026, 9, 26, 15);
    online = true;
    sesi = PenyimpanSesiMemori()
      ..isi[PenyimpanSesi.kunciToken] = '5|rahasia'
      ..isi[PenyimpanSesi.kunciTenant] = 'T1';
    server.penangan = (p) async {
      if (!online) {
        throw http.ClientException('offline');
      }
      return switch (p.url.path.replaceFirst('/api/pemilik/v1/', '')) {
        'masuk' => JsonUji({
          'Token': '6|baru',
          'Pengguna': {'Nama': 'Bu Sari'},
          'Tenant': [
            {'Uuid': 'T1', 'Nama': 'Kopi Senja', 'Pemilik': true},
          ],
        }),
        'profil' => JsonUji({
          'Pengguna': {'Nama': 'Bu Sari'},
          'Tenant': [
            {'Uuid': 'T1', 'Nama': 'Kopi Senja', 'Pemilik': true},
          ],
        }),
        'dasbor' => JsonUji(DasborUji()),
        'persetujuan' => JsonUji({'Persetujuan': <Object?>[]}),
        'persetujuan-dokumen' => JsonUji({}),
        'token-notifikasi' || 'keluar' => http.Response('', 204),
        _ => JsonUji({}, 404),
      };
    };
  });

  Future<void> Pasang(WidgetTester tester, {bool pantau = false}) => PasangPemilik(
    tester,
    server: server,
    sesi: sesi,
    jam: () => sekarang,
    selangPantau: pantau ? const Duration(seconds: 15) : null,
    tambahan: [penyediaNotifikasiPush.overrideWithValue(PushTiruan())],
  );

  Future<void> KetukKeluar(WidgetTester tester) async {
    await tester.tap(find.text('Lainnya'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Keluar'), 200);
    // Bilah navigasi mengambang menutup bagian bawah daftar.
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -300));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Keluar'));
    await tester.pumpAndSettle();
  }

  /// Urutan keadaan seperti dikirim perangkat sungguhan.
  void KeLatar(WidgetTester tester) => [
    AppLifecycleState.inactive,
    AppLifecycleState.hidden,
    AppLifecycleState.paused,
  ].forEach(tester.binding.handleAppLifecycleStateChanged);

  void KeDepan(WidgetTester tester) => [
    AppLifecycleState.hidden,
    AppLifecycleState.inactive,
    AppLifecycleState.resumed,
  ].forEach(tester.binding.handleAppLifecycleStateChanged);

  testWidgets('antrean persetujuan dipantau tiap 15 detik, berhenti di latar, dan disegarkan saat kembali', (
    tester,
  ) async {
    await Pasang(tester, pantau: true);
    final awal = Hitung('persetujuan');
    await tester.pump(const Duration(seconds: 15));
    await tester.pumpAndSettle();
    expect(Hitung('persetujuan'), awal + 1);

    KeLatar(tester);
    await tester.pump(const Duration(minutes: 5));
    expect(Hitung('persetujuan'), awal + 1, reason: 'Di latar tidak ada permintaan.');

    KeDepan(tester);
    await tester.pumpAndSettle();
    expect(Hitung('persetujuan'), awal + 2);
    await tester.pump(const Duration(seconds: 15));
    await tester.pumpAndSettle();
    expect(Hitung('persetujuan'), awal + 3);
  });

  testWidgets('401 tanpa badan Galat (login wifi, WAF) tidak mengeluarkan pemilik', (tester) async {
    server.penangan = (p) async =>
        http.Response('<html>Login wifi</html>', 401, headers: {'content-type': 'text/html'});
    await Pasang(tester);

    expect(find.text('Masuk ke Payoung Owner'), findsNothing);
    expect(sesi.isi[PenyimpanSesi.kunciToken], '5|rahasia');
  });

  testWidgets('push gagal didaftarkan saat offline lalu didaftarkan ketika koneksi pulih, sekali saja', (tester) async {
    online = false;
    await Pasang(tester, pantau: true);
    expect(tester.takeException(), isNull);
    final gagal = Hitung('token-notifikasi');
    expect(gagal, 1);

    online = true;
    await tester.pump(const Duration(seconds: 15));
    await tester.pumpAndSettle();
    expect(Hitung('token-notifikasi'), gagal + 1);
    await tester.pump(const Duration(seconds: 30));
    await tester.pumpAndSettle();
    expect(Hitung('token-notifikasi'), gagal + 1);
  });

  testWidgets('kunci lalu buka: tab tetap di tempat dan push tidak didaftarkan ulang', (tester) async {
    final garam = SidikPin.BuatGaram();
    sesi.isi[KunciPenyimpan.garam] = garam;
    sesi.isi[KunciPenyimpan.sidik] = SidikPin.Hitung('246810', garam);
    Future<void> Buka() async {
      for (final angka in '246810'.split('')) {
        await tester.tap(find.descendant(of: find.byType(PapanPin), matching: find.text(angka)));
        await tester.pump();
      }
      await tester.pumpAndSettle();
    }

    await Pasang(tester);
    await Buka();
    await tester.tap(find.text('Persetujuan'));
    await tester.pumpAndSettle();
    expect(find.text('Tidak ada permintaan persetujuan.'), findsOneWidget);

    final sebelum = Hitung('persetujuan');
    KeLatar(tester);
    sekarang = sekarang.add(const Duration(minutes: 2));
    KeDepan(tester);
    await tester.pumpAndSettle();
    expect(find.text('Aplikasi terkunci'), findsOneWidget);
    expect(Hitung('persetujuan'), sebelum, reason: 'Terkunci tidak menarik data.');

    await Buka();
    expect(find.text('Tidak ada permintaan persetujuan.').hitTestable(), findsOneWidget);
    expect(Hitung('token-notifikasi'), 1);
  });

  testWidgets('keluar saat offline: token dicabut di server begitu aplikasi kembali online', (tester) async {
    await Pasang(tester);
    online = false;
    await KetukKeluar(tester);
    expect(find.text('Masuk ke Payoung Owner'), findsOneWidget);
    expect(sesi.isi[PenyimpanSesi.kunciToken], isNull);

    online = true;
    KeLatar(tester);
    KeDepan(tester);
    await tester.pumpAndSettle();
    final cabut = server.permintaan.last;
    expect(cabut.url.path, '/api/pemilik/v1/keluar');
    expect(cabut.headers['Authorization'], 'Bearer 5|rahasia');

    final jumlah = Hitung('keluar');
    KeLatar(tester);
    KeDepan(tester);
    await tester.pumpAndSettle();
    expect(Hitung('keluar'), jumlah, reason: 'Sudah tercabut, tidak diulang.');
  });

  testWidgets('jawaban profil yang terlambat tidak menghidupkan sesi yang sudah keluar', (tester) async {
    final profil = Completer<http.Response>();
    final biasa = server.penangan;
    server.penangan = (p) => p.url.path.endsWith('/profil') ? profil.future : biasa(p);
    await Pasang(tester);
    await KetukKeluar(tester);

    // Sudah masuk lagi dengan token baru ketika jawaban 401 untuk token lama tiba.
    await tester.enterText(find.widgetWithText(TextField, 'Email'), 'sari@contoh.id');
    await tester.enterText(find.widgetWithText(TextField, 'Kata sandi'), 'rahasia123');
    await tester.tap(find.widgetWithText(FilledButton, 'Masuk'));
    await tester.pumpAndSettle();
    profil.complete(
      JsonUji({
        'Galat': {'Kode': 'TokenTidakValid', 'Pesan': 'Sesi berakhir.'},
      }, 401),
    );
    await tester.pumpAndSettle();
    expect(sesi.isi[PenyimpanSesi.kunciToken], '6|baru');
    expect(find.text('Masuk ke Payoung Owner'), findsNothing);
  });

  testWidgets('Enter dua kali di kata sandi hanya mengirim satu permintaan masuk', (tester) async {
    sesi.isi.clear();
    await Pasang(tester);
    await tester.enterText(find.widgetWithText(TextField, 'Email'), 'sari@contoh.id');
    await tester.enterText(find.widgetWithText(TextField, 'Kata sandi'), 'rahasia123');
    final kirim = tester.widget<TextField>(find.widgetWithText(TextField, 'Kata sandi')).onSubmitted!;
    kirim('');
    kirim('');
    await tester.pumpAndSettle();
    expect(Hitung('masuk'), 1);
  });

  testWidgets('ganti tanggal Beranda tidak memuat ulang Laporan yang memakai rentang sendiri', (tester) async {
    await Pasang(tester);
    final laporan = Hitung('laporan/penjualan');
    final uangKas = Hitung('laporan/pemasukan-pengeluaran');
    final dasbor = Hitung('dasbor');
    expect(Hitung('konfigurasi-aplikasi'), 1, reason: 'Daftar usaha yang baru dimuat tidak mengulang konfigurasi.');

    await tester.tap(find.text('26 Sep 2026'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('10').last);
    await tester.pumpAndSettle();
    await tester.tap(find.byType(TextButton).last);
    await tester.pumpAndSettle();
    expect(Hitung('dasbor'), dasbor + 1);
    expect(Hitung('laporan/penjualan'), laporan);
    expect(Hitung('laporan/pemasukan-pengeluaran'), uangKas);
  });
}
