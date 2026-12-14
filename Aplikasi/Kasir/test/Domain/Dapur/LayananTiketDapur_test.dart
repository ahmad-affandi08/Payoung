import 'dart:convert';

import 'package:adaptor_perangkat/AdaptorPerangkat.dart';
import 'package:drift/drift.dart' show Value;
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Data/BasisData/BasisDataKasir.dart';
import 'package:kasir/Data/PesananMeja.dart';
import 'package:kasir/Domain/Dapur/LayananTiketDapur.dart';
import 'package:kasir/Domain/Katalog/KatalogLokal.dart';
import 'package:kasir/Domain/Penjualan/Keranjang.dart';
import 'package:kasir/Domain/Penjualan/KonteksPenjualan.dart';
import 'package:kasir/Domain/Penjualan/LayananPenjualan.dart';
import 'package:kasir/Domain/Sesi/StafLokal.dart';
import 'package:kasir/Domain/Struk/LayananStruk.dart';
import 'package:kasir/Domain/Struk/ProfilPrinter.dart';
import 'package:mesin_kasir/MesinKasir.dart';

import '../../Pendukung/KatalogUji.dart';
import '../../Pendukung/LingkunganUji.dart';

/// Cetak struk bagian 4c: tiket dapur per stasiun di printer saat pesanan meja dikirim ke dapur. Perutean sama dengan
/// server (kategori → stasiun, warisan induk, stasiun bawaan), hanya stasiun berprinter di perangkat ini, tanpa harga.
void main() {
  late LingkunganUji u;
  late KatalogLokal katalog;
  late KonteksPenjualan k;
  late StafLokal rina;
  late LayananTiketDapur layanan;

  const bar = '01K5STAS1VN000000000BAR001';
  const dapur = '01K5STAS1VN000000000DAPUR1';
  const mejaD01 = '01K5MEJA0000000000000D0101';

  setUp(() => u = LingkunganUji.Buat());
  tearDown(() => u.Tutup());

  Future<void> Siapkan() async {
    await u.SiapkanAktif();
    await u.SiapkanKatalog();
    await u.SiapkanMeja();
    katalog = await u.MuatKatalog();
    k = await u.MuatKonteks();
    rina = await u.Staf('Rina Wulandari');
    layanan = LayananTiketDapur(repositori: u.repositori, struk: u.struk, penjualan: u.repositoriPenjualan);
    await const ProfilPrinter(alamat: '192.168.1.50').Simpan(u.repositori);
  }

  /// Pesanan meja D-01 dengan 2× Es Kopi Susu Aren (kurang manis, catatan) + 1× Croissant, dikirim ke dapur.
  Future<PesananMeja> KirimPesanan() async {
    final gula = [PilihanTerpilih(uuid: UuidUji.gulaKurang, nama: 'Kurang manis', harga: Uang.Nol())];
    final draf = [
      u.penjualan.BuatBaris(
        katalog,
        k,
        katalog.CariProduk(UuidUji.kopiSusu)!,
        pilihan: gula,
        jumlah: Kuantitas.DariBulat(2),
        catatan: 'Es dipisah',
      ),
      u.penjualan.BuatBaris(katalog, k, katalog.CariProduk(UuidUji.croissant)!),
    ];
    final pesanan = await u.pesananMeja.Buka(kasir: rina, k: k, meja: (await u.repositoriMeja.CariMeja(mejaD01))!);
    return u.pesananMeja.SimpanBaris(uuidPesanan: pesanan.uuid, draf: draf, kasir: rina, kirimDapur: true);
  }

  Iterable<String> Semua(PesananMeja p) => p.baris.map((b) => b.uuid);

  test('rute: kategori langsung, warisan induk, kategori tanpa stasiun → bawaan, stasiun tak dikenal → bawaan', () {
    const rute = RuteDapur(
      stasiun: [StasiunDapurLokal(bar, 'Bar'), StasiunDapurLokal(dapur, 'Dapur')],
      uuidBawaan: dapur,
      kategori: {'KOPI': bar, 'LAMA': '01K5STASIUNDIARSIPKAN00001'},
    );
    const induk = {'KOPI-SUSU': 'KOPI', 'KOPI': null, 'LAMA': null};
    expect(rute.AmbilStasiun('KOPI', induk)?.nama, 'Bar');
    expect(rute.AmbilStasiun('KOPI-SUSU', induk)?.nama, 'Bar');
    expect(rute.AmbilStasiun('MAKANAN', induk)?.nama, 'Dapur');
    expect(rute.AmbilStasiun(null, induk)?.nama, 'Dapur');
    expect(rute.AmbilStasiun('LAMA', induk)?.nama, 'Dapur');
    expect(const RuteDapur().AmbilStasiun('KOPI', induk), isNull);
  });

  test('D-310 rute: menu menimpa kategori, varian ikut induknya, checker tidak pernah jadi tujuan', () {
    const checker = '01K5STAS1VN00000000CHECK01';
    const rute = RuteDapur(
      stasiun: [
        StasiunDapurLokal(bar, 'Bar'),
        StasiunDapurLokal(dapur, 'Dapur'),
        StasiunDapurLokal(checker, 'Checker', salinan: true),
      ],
      uuidBawaan: dapur,
      kategori: {'KOPI': bar},
      produk: {'ES-TEH': dapur, 'PRODUK-CHECKER': checker, 'INDUK-X': bar},
    );
    const induk = {'KOPI': null};
    expect(rute.AmbilStasiun('KOPI', induk, uuidProduk: 'ES-TEH')?.nama, 'Dapur', reason: 'menu menimpa kategori');
    expect(rute.AmbilStasiun('KOPI', induk, uuidProduk: 'KOPI-LAIN')?.nama, 'Bar', reason: 'tanpa aturan menu');
    expect(
      rute.AmbilStasiun('MAKANAN', induk, uuidProduk: 'VARIAN-1', uuidIndukProduk: 'INDUK-X')?.nama,
      'Bar',
      reason: 'varian ikut produk induknya',
    );
    expect(
      rute.AmbilStasiun('KOPI', induk, uuidProduk: 'PRODUK-CHECKER')?.nama,
      'Bar',
      reason: 'aturan menu ke checker diabaikan, jatuh ke kategori',
    );
    expect(rute.memasak.map((s) => s.nama), ['Bar', 'Dapur']);
    expect(rute.salinan.map((s) => s.nama), ['Checker']);
  });

  test('D-310 rute: JSON simpan memuat checker dan menu, dan terbaca lagi dengan isi sama', () async {
    await u.SiapkanAktif();
    const rute = RuteDapur(
      stasiun: [StasiunDapurLokal(bar, 'Bar'), StasiunDapurLokal('CHK', 'Checker', salinan: true)],
      uuidBawaan: bar,
      kategori: {'K': bar},
      produk: {'P': bar},
    );
    await rute.Simpan(u.repositori);

    final baca = await RuteDapur.Muat(u.repositori);

    expect(baca.stasiun.map((s) => (s.nama, s.salinan)), [('Bar', false), ('Checker', true)]);
    expect(baca.kategori, {'K': bar});
    expect(baca.produk, {'P': bar});
    expect(baca.uuidBawaan, bar);
  });

  test('D-310 cetak: menu yang diatur ke stasiun lain dicetak di stasiun itu, bukan di stasiun kategorinya', () async {
    await Siapkan();
    await PrinterDapur.SimpanSemua(u.repositori, {
      bar: const PrinterDapur.Struk(),
      dapur: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.60')),
    });
    final rute = await RuteDapur.Muat(u.repositori);
    await rute.Salin(produk: {UuidUji.croissant: bar}).Simpan(u.repositori);
    final pesanan = await KirimPesanan();

    final hasil = await layanan.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam);

    expect(hasil.map((h) => h.stasiun.nama), ['Bar']);
    final tiket = u.printer.AmbilTeks(0);
    expect(tiket, contains('TIKET BAR'));
    expect(tiket, contains('Es Kopi Susu'));
    expect(tiket, contains('1 x Croissant'));
    expect(u.printer.kiriman, hasLength(1), reason: 'Dapur tidak lagi punya baris untuk dicetak');
  });

  test(
    'D-310 checker: mencetak satu tiket salinan berisi semua baris yang dikirim, dikelompokkan per stasiun',
    () async {
      await Siapkan();
      const checker = '01K5STAS1VN00000000CHECK01';
      final rute = await RuteDapur.Muat(u.repositori);
      await RuteDapur(
        stasiun: [...rute.stasiun, const StasiunDapurLokal(checker, 'Checker', salinan: true)],
        uuidBawaan: rute.uuidBawaan,
        kategori: rute.kategori,
        produk: rute.produk,
      ).Simpan(u.repositori);
      await PrinterDapur.SimpanSemua(u.repositori, {
        bar: const PrinterDapur.Struk(),
        dapur: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.60')),
        checker: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.70')),
      });
      final pesanan = await KirimPesanan();

      final hasil = await layanan.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam);

      expect(hasil.map((h) => (h.stasiun.nama, h.galat)), [('Bar', null), ('Dapur', null), ('Checker', null)]);
      expect(u.printer.kiriman, hasLength(3));
      final salinan = u.printer.AmbilTeks(2);
      expect(salinan, contains('SALINAN CHECKER'));
      expect(salinan, contains('[Bar]'));
      expect(salinan, contains('[Dapur]'));
      expect(salinan, contains('2 x Es Kopi Susu'));
      expect(salinan, contains('1 x Croissant'));
      expect(salinan, contains('2 item'));
      expect(salinan.indexOf('[Bar]'), lessThan(salinan.indexOf('[Dapur]')));
      // Tiket stasiun memasak tetap hanya berisi bagiannya, tanpa judul salinan.
      expect(u.printer.AmbilTeks(0), isNot(contains('SALINAN')));
      expect(u.printer.AmbilTeks(0), isNot(contains('Croissant')));
    },
  );

  test('D-310 checker: tanpa printer di perangkat ini, atau tanpa pesanan, tidak ada salinan', () async {
    await Siapkan();
    const checker = '01K5STAS1VN00000000CHECK01';
    final rute = await RuteDapur.Muat(u.repositori);
    await RuteDapur(
      stasiun: [...rute.stasiun, const StasiunDapurLokal(checker, 'Checker', salinan: true)],
      uuidBawaan: rute.uuidBawaan,
      kategori: rute.kategori,
    ).Simpan(u.repositori);
    await PrinterDapur.SimpanSemua(u.repositori, {bar: const PrinterDapur.Struk()});
    final pesanan = await KirimPesanan();

    final hasil = await layanan.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam);

    expect(hasil.map((h) => h.stasiun.nama), ['Bar']);
    expect(u.printer.kiriman, hasLength(1));
  });

  test(
    'D-377 checker perangkat: tanpa stasiun checker di back-office, printer berkegunaan Checker mencetak salinan',
    () async {
      await Siapkan();
      await PrinterDapur.SimpanSemua(u.repositori, {
        bar: const PrinterDapur.Struk(),
        PrinterDapur.kunciChecker: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.70')),
      });
      final pesanan = await KirimPesanan();

      final hasil = await layanan.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam);

      expect(hasil.map((h) => (h.stasiun.nama, h.galat)), [('Bar', null), ('Checker', null)]);
      final salinan = u.printer.AmbilTeks(1);
      expect(salinan, contains('SALINAN CHECKER'));
      expect(salinan, contains('[Bar]'));
      expect(salinan, contains('[Dapur]'), reason: 'stasiun tanpa printer tetap ikut di salinan');
      expect(salinan, contains('1 x Croissant'));
    },
  );

  test(
    'D-377 printer fisik sama tersimpan dua kali: tiket dapur memakai lebar kertas yang tampil (printer struk 58 mm)',
    () async {
      await Siapkan();
      // Data lama: stasiun Dapur memakai salinan profil printer struk yang sama tetapi 80 mm.
      await PrinterDapur.SimpanSemua(u.repositori, {
        dapur: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.50', lebar: LebarKertas.Mm80)),
      });
      final pesanan = await KirimPesanan();

      await layanan.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam);

      final tiket = u.printer.AmbilTeks(0);
      expect(tiket, contains('TIKET DAPUR'));
      expect(tiket, contains('-' * LebarKertas.Mm58.kolom));
      expect(tiket, isNot(contains('-' * (LebarKertas.Mm58.kolom + 1))));
    },
  );

  test('tanpa printer dapur di perangkat ini: tidak ada tiket yang dicetak', () async {
    await Siapkan();
    final pesanan = await KirimPesanan();
    expect(await layanan.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam), isEmpty);
    expect(u.printer.kiriman, isEmpty);
  });

  test('satu tiket per stasiun berprinter: isi tanpa harga, meja & jumlah, pilihan dan catatan', () async {
    await Siapkan();
    await PrinterDapur.SimpanSemua(u.repositori, {
      bar: const PrinterDapur.Struk(),
      dapur: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.60')),
    });
    expect((await PrinterDapur.MuatSemua(u.repositori))[dapur]?.profil?.alamat, '192.168.1.60');
    final pesanan = await KirimPesanan();

    final hasil = await layanan.Cetak(
      pesanan: pesanan,
      uuidBaris: Semua(pesanan),
      katalog: katalog,
      waktu: u.jam,
      namaKasir: rina.nama,
    );

    expect(hasil.map((h) => (h.stasiun.nama, h.galat)), [('Bar', null), ('Dapur', null)]);
    expect(u.printer.kiriman, hasLength(2));
    final tiketBar = u.printer.AmbilTeks(0);
    expect(tiketBar, contains('TIKET BAR'));
    expect(tiketBar, contains('D-01'));
    expect(tiketBar, contains('Ronde 1'));
    // Item dicetak besar (setengah jumlah kolom) sehingga nama panjang terlipat.
    expect(tiketBar, contains('2 x Es Kopi Susu'));
    expect(tiketBar, contains('OB/SLB/260924/POS-001-0001'));
    expect(tiketBar, contains('+ Kurang manis'));
    expect(tiketBar, contains('Catatan: Es dipisah'));
    expect(tiketBar, contains('Kasir: Rina Wulandari'));
    expect(tiketBar, isNot(contains('Croissant')));
    expect(tiketBar, isNot(contains('18.000')));
    final tiketDapur = u.printer.AmbilTeks(1);
    expect(tiketDapur, contains('TIKET DAPUR'));
    expect(tiketDapur, contains('1 x Croissant'));
    expect(tiketDapur, contains('1 item'));
    expect(tiketDapur, isNot(contains('Kopi')));
  });

  test('hanya baris yang dikirim. Stasiun tanpa printer dilewati. Printer gagal dilaporkan per stasiun', () async {
    await Siapkan();
    await PrinterDapur.SimpanSemua(u.repositori, {bar: const PrinterDapur.Struk()});
    final pesanan = await KirimPesanan();
    final kopi = pesanan.baris.first.uuid;

    var hasil = await layanan.Cetak(
      pesanan: pesanan,
      uuidBaris: [pesanan.baris.last.uuid],
      katalog: katalog,
      waktu: u.jam,
    );
    expect(hasil, isEmpty);
    expect(u.printer.kiriman, isEmpty);

    u.printer.galat = 'Printer di 192.168.1.50:9100 tidak tersambung.';
    hasil = await layanan.Cetak(pesanan: pesanan, uuidBaris: [kopi], katalog: katalog, waktu: u.jam);
    expect(hasil.single.stasiun.nama, 'Bar');
    expect(hasil.single.galat, contains('tidak tersambung'));
  });

  group('v1.89 printer dapur Bluetooth & penjualan langsung (mode cepat)', () {
    /// 1× Es Kopi Susu Aren + 1× Croissant dibayar QRIS sebagai penjualan langsung (bukan pesanan meja).
    Future<PenjualanTersimpan> JualLangsung() async {
      var keranjang = Keranjang.kosong;
      final gula = [PilihanTerpilih(uuid: UuidUji.gulaKurang, nama: 'Kurang manis', harga: Uang.Nol())];
      for (final (uuid, pilihan) in [(UuidUji.kopiSusu, gula), (UuidUji.croissant, <PilihanTerpilih>[])]) {
        keranjang = u.penjualan.TambahBaris(
          keranjang,
          u.penjualan.BuatBaris(katalog, k, katalog.CariProduk(uuid)!, pilihan: pilihan),
          katalog,
          k,
        );
      }
      final total = u.penjualan.Hitung(keranjang, k).hasil.totalAkhir;
      final metode = k.metodePembayaran.firstWhere((m) => m.Jenis == JenisMetodeBayar.qrisStatis);
      return u.penjualan.Bayar(
        keranjang: keranjang,
        pembayaran: [PembayaranMasukan(metode: metode, jumlah: total)],
        kasir: rina,
        k: k,
      );
    }

    Future<Map<String, Object?>> DataOutboxPenjualan(String uuid) async {
      final baris = (await u.db.select(u.db.outbox).get()).firstWhere((o) => o.Uuid == uuid);
      return jsonDecode(baris.Data) as Map<String, Object?>;
    }

    test(
      'outlet berstasiun: penjualan langsung dikirim ke dapur (KirimDapur) dan tiketnya dicetak per stasiun',
      () async {
        await Siapkan();
        await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
        expect(k.kirimDapurLangsung, isTrue);
        await PrinterDapur.SimpanSemua(u.repositori, {
          bar: const PrinterDapur.Struk(),
          dapur: const PrinterDapur.Struk(),
        });
        final jual = await JualLangsung();

        expect((await DataOutboxPenjualan(jual.uuid))['KirimDapur'], isTrue);
        final hasil = await layanan.CetakPenjualan(jual.uuid, katalog: katalog);
        expect(hasil.map((h) => (h.stasiun.nama, h.galat)), [('Bar', null), ('Dapur', null)]);
        expect(u.printer.AmbilTeks(0), contains('Bawa pulang'));
        expect(u.printer.AmbilTeks(0), contains(jual.nomor.substring(0, 10)));
        expect(u.printer.AmbilTeks(1), contains('1 x Croissant'));

        await layanan.CetakPenjualan(jual.uuid, katalog: katalog, namaPelanggan: 'Bu Ani', cetakUlang: true);
        expect(u.printer.AmbilTeks(), contains('CETAK ULANG'));
        expect(u.printer.AmbilTeks(), contains('Bu Ani'));
      },
    );

    test('penjualan bernomor antrian: tiket dapur tetap menulis jenis pesanannya', () async {
      await Siapkan();
      await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
      await PrinterDapur.SimpanSemua(u.repositori, {bar: const PrinterDapur.Struk()});
      final jual = await JualLangsung();
      await (u.db.update(
        u.db.penjualan,
      )..where((p) => p.Uuid.equals(jual.uuid))).write(const PenjualanCompanion(NomorAntrian: Value('007')));

      await layanan.CetakPenjualan(jual.uuid, katalog: katalog);
      expect(u.printer.AmbilTeks(0), contains('#007'));
      expect(u.printer.AmbilTeks(0), contains('BAWA PULANG'));
    });

    test('D-405 tujuan cetak ulang di Riwayat: dinamis menurut menu transaksi dan printer yang tersimpan', () async {
      await Siapkan();
      await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
      final jual = await JualLangsung();

      // Tanpa printer dapur tersimpan: tidak ada tombol sama sekali.
      expect(await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog), isEmpty);

      // Hanya printer Bar tersimpan: hanya Bar (Es Kopi Susu), Dapur (Croissant) tidak muncul.
      await PrinterDapur.SimpanSemua(u.repositori, {bar: const PrinterDapur.Struk()});
      var tujuan = await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog);
      expect(tujuan.map((t) => (t.stasiun.nama, t.jumlahBaris)), [('Bar', 1)]);

      // Bar + Dapur tersimpan: keduanya, tanpa checker karena belum ada printer checker.
      await PrinterDapur.SimpanSemua(u.repositori, {
        bar: const PrinterDapur.Struk(),
        dapur: const PrinterDapur.Struk(),
      });
      tujuan = await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog);
      expect(tujuan.map((t) => t.stasiun.nama), ['Bar', 'Dapur']);

      // Checker perangkat tersimpan: ikut muncul, memuat semua baris transaksi.
      await PrinterDapur.SimpanSemua(u.repositori, {
        bar: const PrinterDapur.Struk(),
        dapur: const PrinterDapur.Struk(),
        PrinterDapur.kunciChecker: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.70')),
      });
      tujuan = await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog);
      expect(tujuan.map((t) => (t.stasiun.nama, t.stasiun.salinan, t.jumlahBaris)), [
        ('Bar', false, 1),
        ('Dapur', false, 1),
        ('Checker', true, 2),
      ]);
    });

    test('D-405 checker tidak muncul bila tidak ada menu yang diarahkan ke stasiun mana pun', () async {
      await u.SiapkanAktif();
      await u.SiapkanKatalog();
      katalog = await u.MuatKatalog();
      k = await u.MuatKonteks();
      rina = await u.Staf('Rina Wulandari');
      layanan = LayananTiketDapur(repositori: u.repositori, struk: u.struk, penjualan: u.repositoriPenjualan);
      await const ProfilPrinter(alamat: '192.168.1.50').Simpan(u.repositori);
      await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
      await PrinterDapur.SimpanSemua(u.repositori, {
        PrinterDapur.kunciChecker: const PrinterDapur.Sendiri(ProfilPrinter(alamat: '192.168.1.70')),
      });
      final jual = await JualLangsung();

      // Outlet tanpa stasiun dapur: tidak ada rute, jadi checker pun tidak ditawarkan.
      expect(await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog), isEmpty);
    });

    test('D-405 transaksi yang dibatalkan tidak punya tujuan cetak ulang', () async {
      await Siapkan();
      await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
      await PrinterDapur.SimpanSemua(u.repositori, {
        bar: const PrinterDapur.Struk(),
        dapur: const PrinterDapur.Struk(),
      });
      final jual = await JualLangsung();
      expect(await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog), hasLength(2));

      await u.db.customStatement('UPDATE "Penjualan" SET "Status" = \'Void\' WHERE "Uuid" = ?', [jual.uuid]);

      expect(await layanan.HitungTujuanPenjualan(jual.uuid, katalog: katalog), isEmpty);
    });

    test('D-405 cetak ulang satu stasiun saja: hanya tiket itu yang keluar, bertanda CETAK ULANG', () async {
      await Siapkan();
      await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
      await PrinterDapur.SimpanSemua(u.repositori, {
        bar: const PrinterDapur.Struk(),
        dapur: const PrinterDapur.Struk(),
      });
      final jual = await JualLangsung();

      final hasil = await layanan.CetakPenjualan(jual.uuid, katalog: katalog, cetakUlang: true, hanya: {dapur});

      expect(hasil.map((h) => h.stasiun.nama), ['Dapur']);
      expect(u.printer.kiriman, hasLength(1));
      expect(u.printer.AmbilTeks(), contains('CETAK ULANG'));
      expect(u.printer.AmbilTeks(), contains('1 x Croissant'));
    });

    test('outlet tanpa stasiun dapur: penjualan tidak dikirim ke dapur', () async {
      await u.SiapkanAktif();
      await u.SiapkanKatalog();
      katalog = await u.MuatKatalog();
      k = await u.MuatKonteks();
      rina = await u.Staf('Rina Wulandari');
      await u.shift.BukaShift(kasir: rina, kasAwal: Uang.DariBulat(500000));
      expect(k.kirimDapurLangsung, isFalse);
      final jual = await JualLangsung();
      expect((await DataOutboxPenjualan(jual.uuid)).containsKey('KirimDapur'), isFalse);
    });

    test('printer dapur Bluetooth & Bluetooth LE tersimpan per stasiun dan dipakai saat mencetak', () async {
      await Siapkan();
      const bluetooth = ProfilPrinter(
        jenis: JenisTransport.BluetoothKlasik,
        alamat: '66:22:C4:10:AB:01',
        nama: 'RPP02N Dapur',
        lebar: LebarKertas.Mm80,
      );
      const ble = ProfilPrinter(jenis: JenisTransport.Ble, alamat: 'BLE-BAR-01', nama: 'Printer Bar');
      await PrinterDapur.SimpanSemua(u.repositori, {
        dapur: const PrinterDapur.Sendiri(bluetooth),
        bar: const PrinterDapur.Sendiri(ble),
      });
      final tersimpan = await PrinterDapur.MuatSemua(u.repositori);
      expect(tersimpan[dapur]?.profil?.jenis, JenisTransport.BluetoothKlasik);
      expect(tersimpan[dapur]?.profil?.nama, 'RPP02N Dapur');
      expect(tersimpan[bar]?.profil?.jenis, JenisTransport.Ble);

      final struk = LayananStruk(
        repositori: u.repositori,
        penjualan: u.repositoriPenjualan,
        pembuatTransport: u.pemindai.BuatTransport,
      );
      final layananBt = LayananTiketDapur(repositori: u.repositori, struk: struk, penjualan: u.repositoriPenjualan);
      final pesanan = await KirimPesanan();
      await layananBt.Cetak(pesanan: pesanan, uuidBaris: Semua(pesanan), katalog: katalog, waktu: u.jam);
      expect(u.pemindai.transportDibuat.map((p) => p.jenis), [JenisTransport.Ble, JenisTransport.BluetoothKlasik]);
    });
  });
}
