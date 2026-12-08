import 'dart:io';

import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Data/BasisData/BasisDataKasir.dart';
import 'package:kasir/Data/BasisData/EnkripsiBasisData.dart';
import 'package:kasir/Data/PenyimpanRahasia.dart';
import 'package:kasir/Data/RepositoriKasir.dart';
import 'package:path/path.dart' as jalur;
import 'package:sqlite3/sqlite3.dart';

/// K-7 (§17.2.6): basis data lokal kasir terenkripsi dengan kunci di secure storage; berkas lama yang polos dienkripsi
/// di tempat tanpa kehilangan data; kunci tidak ikut terhapus saat perangkat dicabut.
void main() {
  late Directory folder;
  late File berkas;

  setUp(() {
    folder = Directory.systemTemp.createTempSync('KasirEnkripsi');
    berkas = File(jalur.join(folder.path, 'Kasir.sqlite'));
  });

  tearDown(() => folder.deleteSync(recursive: true));

  Future<String?> BacaPengaturan(String kunci) async {
    final db = BasisDataKasir(EnkripsiBasisData.Buka(berkas, kunci));
    try {
      return await RepositoriKasir(db).AmbilPengaturan('NamaOutlet');
    } finally {
      await db.close();
    }
  }

  test('pustaka SQLite yang termuat mendukung enkripsi (sqlite3mc)', () {
    final db = sqlite3.openInMemory();
    addTearDown(db.close);
    expect(() => EnkripsiBasisData.PastikanPustakaEnkripsi(db), returnsNormally);
  });

  test('basis data baru terenkripsi: header bukan SQLite polos, kunci benar terbaca, kunci salah ditolak', () async {
    final kunci = EnkripsiBasisData.BuatKunci();
    final db = BasisDataKasir(EnkripsiBasisData.Buka(berkas, kunci));
    await RepositoriKasir(db).SimpanPengaturan('NamaOutlet', 'Kopi Senja Solo Baru');
    await db.close();

    expect(EnkripsiBasisData.CekPolos(berkas), isFalse);
    expect(String.fromCharCodes(berkas.readAsBytesSync()).contains('Kopi Senja Solo Baru'), isFalse);
    expect(await BacaPengaturan(kunci), 'Kopi Senja Solo Baru');
    await expectLater(BacaPengaturan(EnkripsiBasisData.BuatKunci()), throwsA(anything));
  });

  test('sandi dikunci chacha20: berkas dari versi aplikasi sebelumnya (sandi bawaan pustaka) tetap terbaca', () async {
    final kunci = EnkripsiBasisData.BuatKunci();
    // Cara versi lama membuat basis data: hanya PRAGMA key, sandi mengikuti bawaan pustaka.
    final lama = sqlite3.open(berkas.path)
      ..execute("PRAGMA key = '$kunci'")
      ..execute('CREATE TABLE "Pengaturan" ("Kunci" TEXT NOT NULL, "Nilai" TEXT NOT NULL, PRIMARY KEY ("Kunci"))')
      ..execute("INSERT INTO Pengaturan VALUES ('NamaOutlet', 'Kedai Kopi Senja')");
    expect(lama.select('PRAGMA cipher').single.values.single, EnkripsiBasisData.sandi);
    lama.close();

    expect(await BacaPengaturan(kunci), 'Kedai Kopi Senja');
  });

  test('berkas lama polos dienkripsi di tempat. Outbox & pengaturan tetap utuh', () async {
    final polos = BasisDataKasir(NativeDatabase(berkas));
    final repositori = RepositoriKasir(polos);
    await repositori.SimpanPengaturan('NamaOutlet', 'Toko Sembako Berkah Jaya');
    await polos
        .into(polos.outbox)
        .insert(
          OutboxCompanion.insert(
            Uuid: '01JABCDEF0000000000000000',
            Jenis: 'Penjualan.Buat',
            Data: '{"Nomor":"INV/SLO/261002/K01-0001"}',
            Status: 'Tertunda',
            DibuatPada: DateTime.utc(2026, 10, 2, 3),
            BerikutnyaPada: DateTime.utc(2026, 10, 2, 3),
          ),
        );
    await polos.close();
    expect(EnkripsiBasisData.CekPolos(berkas), isTrue);

    final kunci = EnkripsiBasisData.BuatKunci();
    final db = BasisDataKasir(EnkripsiBasisData.Buka(berkas, kunci));
    final outbox = await db.select(db.outbox).get();
    expect(outbox.single.Data, '{"Nomor":"INV/SLO/261002/K01-0001"}');
    expect(await RepositoriKasir(db).AmbilPengaturan('NamaOutlet'), 'Toko Sembako Berkah Jaya');
    await db.close();
    expect(EnkripsiBasisData.CekPolos(berkas), isFalse);
  });

  test('kunci dibuat sekali (256 bit acak) dan tidak ikut terhapus saat perangkat dicabut', () async {
    final rahasia = PenyimpanRahasiaMemori();
    final kunci = await EnkripsiBasisData.AmbilAtauBuatKunci(rahasia);
    expect(kunci, matches(RegExp(r'^[0-9a-f]{64}$')));
    expect(await EnkripsiBasisData.AmbilAtauBuatKunci(rahasia), kunci);

    await rahasia.Tulis(PenyimpanRahasia.kunciToken, 'token-perangkat');
    await rahasia.HapusSemua();
    expect(await rahasia.Baca(PenyimpanRahasia.kunciToken), isNull);
    expect(await rahasia.Baca(PenyimpanRahasia.kunciBasisData), kunci);
  });

  group('D-346: kunci basis data hilang dari secure storage', () {
    test('kunci masih ada: dipakai apa adanya, berkas tidak disentuh', () async {
      final rahasia = PenyimpanRahasiaMemori();
      final kunci = EnkripsiBasisData.BuatKunci();
      await rahasia.Tulis(PenyimpanRahasia.kunciBasisData, kunci);
      final db = BasisDataKasir(EnkripsiBasisData.Buka(berkas, kunci));
      await RepositoriKasir(db).SimpanPengaturan('NamaOutlet', 'Kopi Senja');
      await db.close();

      final hasil = await EnkripsiBasisData.SiapkanKunci(rahasia, berkas);
      expect(hasil.kunci, kunci);
      expect(hasil.disisihkan, isFalse);
      expect(await BacaPengaturan(kunci), 'Kopi Senja');
    });

    test('kunci hilang, berkas terenkripsi: berkas disisihkan (tidak dihapus) dan kunci baru dibuat', () async {
      final kunciLama = EnkripsiBasisData.BuatKunci();
      final db = BasisDataKasir(EnkripsiBasisData.Buka(berkas, kunciLama));
      await RepositoriKasir(db).SimpanPengaturan('NamaOutlet', 'Kopi Senja');
      await db.close();
      final rahasia = PenyimpanRahasiaMemori();

      final hasil = await EnkripsiBasisData.SiapkanKunci(rahasia, berkas, sekarang: DateTime.utc(2026, 12, 2));

      expect(hasil.disisihkan, isTrue);
      expect(hasil.kunci, isNot(kunciLama));
      expect(await rahasia.Baca(PenyimpanRahasia.kunciBasisData), hasil.kunci);
      expect(berkas.existsSync(), isFalse);
      final disisihkan = File('${berkas.path}.tanpa-kunci-${DateTime.utc(2026, 12, 2).millisecondsSinceEpoch}');
      expect(disisihkan.existsSync(), isTrue, reason: 'Berkas lama disimpan, bukan dihapus.');
      // Aplikasi bisa jalan lagi dengan basis data baru dan kunci baru.
      expect(await BacaPengaturan(hasil.kunci), isNull);
    });

    test('kunci hilang, berkas masih polos atau belum ada: tidak ada yang disisihkan', () async {
      final tanpaBerkas = await EnkripsiBasisData.SiapkanKunci(PenyimpanRahasiaMemori(), berkas);
      expect(tanpaBerkas.disisihkan, isFalse);

      final polos = BasisDataKasir(NativeDatabase(berkas));
      await RepositoriKasir(polos).SimpanPengaturan('NamaOutlet', 'Toko Lama');
      await polos.close();
      final hasil = await EnkripsiBasisData.SiapkanKunci(PenyimpanRahasiaMemori(), berkas);
      expect(hasil.disisihkan, isFalse);
      expect(berkas.existsSync(), isTrue, reason: 'Berkas polos akan dienkripsi di tempat oleh Buka().');
    });
  });
}
