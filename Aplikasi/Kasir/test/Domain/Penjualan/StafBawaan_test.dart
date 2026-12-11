import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Domain/Penjualan/Keranjang.dart';

import '../../Pendukung/KatalogUji.dart';
import '../../Pendukung/LingkunganUji.dart';

/// F-18 (D-402): "Dilayani oleh" dipilih sekali untuk seluruh keranjang. Baris yang ada ikut staf itu, baris yang
/// ditambah sesudahnya ikut juga, baris yang sama tetap menyatu, dan pilihan tersimpan bersama draf keranjang.
void main() {
  late LingkunganUji u;

  setUp(() async {
    u = LingkunganUji.Buat();
    await u.SiapkanAktif();
    await u.SiapkanKatalog(KatalogUji());
  });

  tearDown(() => u.Tutup());

  const maya = '01K5KRY0000000000000000001';
  const dewi = '01K5KRY0000000000000000002';

  test(
    'AturStafSemua: semua baris ikut, baris baru sesudahnya ikut, produk sama menyatu dan tidak jadi baris ganda',
    () async {
      final katalog = await u.MuatKatalog();
      final k = await u.MuatKonteks();
      final americano = katalog.CariProduk(UuidUji.americano)!;

      var keranjang = u.penjualan.TambahBaris(
        Keranjang.kosong,
        u.penjualan.BuatBaris(katalog, k, americano),
        katalog,
        k,
      );
      expect(keranjang.baris.single.staf, isEmpty);

      keranjang = u.penjualan.AturStafSemua(keranjang, [maya, dewi]);
      expect(keranjang.stafBawaan, [maya, dewi]);
      expect(keranjang.baris.single.staf, [maya, dewi]);

      // Produk yang sama ditambah lagi: menyatu dengan baris yang ada (jumlah 2), bukan baris kedua.
      keranjang = u.penjualan.TambahBaris(keranjang, u.penjualan.BuatBaris(katalog, k, americano), katalog, k);
      expect(keranjang.baris, hasLength(1));
      expect(keranjang.baris.single.jumlah.KeString(), '2.0000');
      expect(keranjang.baris.single.staf, [maya, dewi]);
    },
  );

  test('baris baru memakai staf bawaan yang dipilih lebih dulu, dan melepas staf mengosongkan semua baris', () async {
    final katalog = await u.MuatKatalog();
    final k = await u.MuatKonteks();
    final americano = katalog.CariProduk(UuidUji.americano)!;

    var keranjang = u.penjualan.AturStafSemua(Keranjang.kosong, [maya]);
    keranjang = u.penjualan.TambahBaris(keranjang, u.penjualan.BuatBaris(katalog, k, americano), katalog, k);
    expect(keranjang.baris.single.staf, [maya]);

    keranjang = u.penjualan.AturStafSemua(keranjang, const []);
    expect(keranjang.stafBawaan, isEmpty);
    expect(keranjang.baris.single.staf, isEmpty);
  });

  test('staf yang berbeda tidak menyatu: baris dengan staf lain tetap terpisah', () async {
    final katalog = await u.MuatKatalog();
    final k = await u.MuatKonteks();
    final americano = katalog.CariProduk(UuidUji.americano)!;

    var keranjang = u.penjualan.TambahBaris(Keranjang.kosong, u.penjualan.BuatBaris(katalog, k, americano), katalog, k);
    keranjang = u.penjualan.AturStafSemua(keranjang, [maya]);
    // Baris yang sengaja berstaf lain (misal dimuat dari pesanan tertahan) tidak boleh menyatu diam-diam.
    final lain = u.penjualan.BuatBaris(katalog, k, americano).Salin(staf: [dewi]);
    keranjang = u.penjualan.TambahBaris(keranjang, lain, katalog, k);
    expect(keranjang.baris.map((b) => b.staf), [
      [maya],
      [dewi],
    ]);
  });

  test(
    'staf bawaan ikut tersimpan dan pulih dari draf keranjang; draf lama tanpa kunci ini memakai staf bersama barisnya',
    () async {
      final katalog = await u.MuatKatalog();
      final k = await u.MuatKonteks();
      final americano = katalog.CariProduk(UuidUji.americano)!;
      var keranjang = u.penjualan.TambahBaris(
        Keranjang.kosong,
        u.penjualan.BuatBaris(katalog, k, americano),
        katalog,
        k,
      );
      keranjang = u.penjualan.AturStafSemua(keranjang, [maya, dewi]);

      final pulih = Keranjang.DariJson(jsonDecode(jsonEncode(keranjang.KeJson())) as Map<String, Object?>);
      expect(pulih.stafBawaan, [maya, dewi]);
      expect(pulih.baris.single.staf, [maya, dewi]);

      final lama = Map<String, Object?>.of(keranjang.KeJson())..remove('StafBawaan');
      // Draf lama: staf bersama semua baris dijadikan bawaan, supaya baris "Dilayani oleh" tidak tampil kosong.
      expect(Keranjang.DariJson(jsonDecode(jsonEncode(lama)) as Map<String, Object?>).stafBawaan, [maya, dewi]);
      expect(
        Keranjang.DariJson(jsonDecode(jsonEncode(Keranjang.kosong.KeJson())) as Map<String, Object?>).stafBawaan,
        isEmpty,
      );
    },
  );

  test(
    'draf keranjang lama (tanpa StafBawaan) yang semua barisnya berstaf sama memakai staf itu sebagai bawaan',
    () async {
      final katalog = await u.MuatKatalog();
      final k = await u.MuatKonteks();
      final americano = katalog.CariProduk(UuidUji.americano)!;
      final baris = u.penjualan.BuatBaris(katalog, k, americano).Salin(staf: [maya]);
      final lama = Map<String, Object?>.of(Keranjang(baris: [baris]).KeJson())..remove('StafBawaan');
      expect(Keranjang.DariJson(jsonDecode(jsonEncode(lama)) as Map<String, Object?>).stafBawaan, [maya]);

      // Staf berbeda antar baris = tidak ada staf bawaan tunggal.
      final beda = Map<String, Object?>.of(
        Keranjang(
          baris: [
            baris,
            baris.Salin(staf: [dewi]),
          ],
        ).KeJson(),
      )..remove('StafBawaan');
      expect(Keranjang.DariJson(jsonDecode(jsonEncode(beda)) as Map<String, Object?>).stafBawaan, isEmpty);
    },
  );
}
